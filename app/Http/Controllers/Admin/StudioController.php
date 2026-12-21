<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\SocialPost;
use App\Models\TelegramChat;
use App\Services\Audit\AuditLogger;
use App\Services\Chats\ChatChannels;
use App\Services\Studio\IdeaFinder;
use App\Services\Studio\PostWriter;
use App\Services\Studio\Templates;
use App\Services\Studio\XClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Studio: ideas for social media posts (found in the site's content or added by staff),
 * written in Arabic and English with AI, edited, approved, and shared by hand with a link that
 * shows its visits in Admin → Visits.
 */
class StudioController extends Controller
{
    /** The statuses shown together unless one is chosen: everything still to do. */
    private const OPEN = ['idea', 'draft', 'ready', 'scheduled'];

    /** The largest picture kept with an idea, in KB. */
    public const IMAGE_MAX_KB = 8192;

    /** The largest picture this server takes, in bytes: the designer sends a JPEG when the PNG is larger. */
    public static function uploadLimit(): int
    {
        return (int) min(self::IMAGE_MAX_KB * 1024, UploadedFile::getMaxFilesize());
    }

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, PostWriter $writer, Templates $templates): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(SocialPost::STATUSES)],
            'kind' => ['nullable', Rule::in(SocialPost::KINDS)],
        ]);

        return view('admin.studio.index', [
            'ideas' => SocialPost::query()->with('source')
                ->whereIn('status', isset($filters['status']) ? [$filters['status']] : self::OPEN)
                ->when($filters['kind'] ?? null, fn ($q, string $kind) => $q->where('kind', $kind))
                ->orderByRaw("case status when 'scheduled' then 0 when 'ready' then 1 when 'draft' then 2 when 'idea' then 3 else 4 end")
                ->latest('updated_at')->paginate(20)->withQueryString(),
            'counts' => SocialPost::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total)->all(),
            'filters' => ['status' => $filters['status'] ?? null, 'kind' => $filters['kind'] ?? null],
            'writer' => $writer,
            'aiAvailable' => $writer->available(),
            'templateNames' => $templates->ordered(),
            'defaultTemplate' => $templates->options()['default'],
            'channels' => ['x' => app(XClient::class)->configured(), 'telegram' => app(ChatChannels::class)->on('telegram', 'posts') && TelegramChat::query()->deliverable()->get()->contains(fn (TelegramChat $chat) => $chat->wants('studio'))],
        ]);
    }

    /** An idea of staff's own. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:250'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $idea = SocialPost::query()->create([...$data, 'kind' => 'custom', 'status' => 'idea', 'created_by' => $request->user()->id]);
        $this->audit->record('studio.idea_added', $idea);

        return redirect()->route('admin.studio.index')->with('status', 'studio-added');
    }

    /** Any blog post (its Arabic article) as a Studio idea: the same idea when it is already there. */
    public function fromPost(Request $request, Post $post): RedirectResponse
    {
        $article = $post->original ?? $post;
        $idea = SocialPost::query()->firstOrCreate(
            ['kind' => 'blog_post', 'source_type' => $article->getMorphClass(), 'source_id' => $article->id],
            ['label' => mb_substr($article->title, 0, 250), 'status' => 'idea', 'created_by' => $request->user()->id],
        );
        if ($idea->wasRecentlyCreated) {
            $this->audit->record('studio.idea_added', $idea);
        }
        if (in_array($idea->status, ['dismissed', 'archived'], true)) {
            $idea->update(['status' => $idea->text_ar ? 'draft' : 'idea']);
        }

        return redirect()->route('admin.studio.index', ['kind' => 'blog_post'])->with('status', 'studio-from-post');
    }

    /**
     * Several ideas at once: a new status (scheduled only by scheduling one), or deleted with their
     * pictures. A deleted idea can be found again while its source qualifies; an archived one is not.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['status', 'delete'])],
            'status' => ['required_if:action,status', 'nullable', Rule::in(array_diff(SocialPost::STATUSES, ['scheduled']))],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);
        $ideas = SocialPost::query()->whereKey($data['ids'])->get();
        foreach ($ideas as $idea) {
            if ($data['action'] === 'delete') {
                Storage::disk('media')->delete(array_column($idea->images ?? [], 'file'));
                $idea->delete();

                continue;
            }
            $changes = ['status' => $data['status']];
            // Out of the queue: it no longer goes out at its time.
            if ($idea->status === 'scheduled') {
                $changes['scheduled_at'] = null;
            }
            if ($data['status'] === 'posted' && $idea->posted_at === null) {
                $changes['posted_at'] = now();
            }
            $idea->update($changes);
        }
        $this->audit->record('studio.bulk', null, ['action' => $data['action'], 'status' => $data['status'] ?? null, 'count' => $ideas->count()]);

        return back()->with('status', $data['action'] === 'delete' ? 'studio-bulk-deleted' : 'studio-bulk-updated');
    }

    /** Looks for new ideas now (it also runs every hour). */
    public function find(IdeaFinder $finder): RedirectResponse
    {
        return redirect()->route('admin.studio.index')->with('status', 'studio-found')->with('found', $finder->find());
    }

    public function update(Request $request, SocialPost $socialPost): RedirectResponse
    {
        $data = $request->validate([
            'text_ar' => ['nullable', 'string', 'max:2000'],
            'text_en' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // "Scheduled" is set by scheduling it (it needs a time and channels), and kept while editing the words.
            'status' => ['required', Rule::in($socialPost->status === 'scheduled' ? SocialPost::STATUSES : array_diff(SocialPost::STATUSES, ['scheduled']))],
            'posted_url' => ['nullable', 'url:https', 'max:500'],
            // Empty: the default template.
            'template' => ['nullable', Rule::in(Templates::names())],
        ]);
        if ($data['status'] === 'posted' && $socialPost->posted_at === null) {
            $data['posted_at'] = now();
        }
        $socialPost->update($data);
        $this->audit->record('studio.updated', $socialPost, ['status' => $socialPost->status]);

        return back()->with('status', 'studio-saved');
    }

    /**
     * Designing a picture for the idea, drawn in the browser (resources/js/studio-designer.ts), with
     * the template chosen in its form (?template=, not saved yet), else its own or the default.
     */
    public function design(Request $request, SocialPost $socialPost, PostWriter $writer, Templates $templates): View
    {
        $chosen = $request->query('template');

        return view('admin.studio.design', [
            'idea' => $socialPost,
            'defaults' => ['ar' => $writer->design($socialPost, 'ar'), 'en' => $writer->design($socialPost, 'en')],
            'brand' => $templates->brand(),
            'templates' => $templates->all(),
            'template' => in_array($chosen, Templates::names(), true) ? $chosen : $templates->for($socialPost),
        ]);
    }

    /** The picture templates, each with a preview and opened in the designer to change its defaults. */
    public function templates(Templates $templates): View
    {
        return view('admin.studio.templates', ['templates' => $templates->all(), 'defaults' => $templates->sample(), 'brand' => $templates->brand(), 'options' => $templates->options(), 'ordered' => $templates->ordered()]);
    }

    /** The default template and the order they are listed in when choosing one. */
    public function saveTemplateOptions(Request $request, Templates $templates): RedirectResponse
    {
        $data = $request->validate([
            'default' => ['nullable', Rule::in(Templates::names())],
            'order' => ['required', 'array'],
            'order.*' => [Rule::in(Templates::names())],
        ]);
        $templates->saveOptions($data['default'] ?? null, $data['order'], $request->user());

        return redirect()->route('admin.studio.templates')->with('status', 'studio-template-options');
    }

    /** One template in the designer, with sample words (the latest idea's, or a sample), to set its defaults. */
    public function template(string $template, PostWriter $writer, Templates $templates): View
    {
        abort_unless(in_array($template, Templates::names(), true), 404);
        $sample = SocialPost::query()->whereIn('kind', ['announcement', 'blog_post'])->latest('id')->first();
        $defaults = $sample ? ['ar' => $writer->design($sample, 'ar'), 'en' => $writer->design($sample, 'en')] : $templates->sample();

        return view('admin.studio.design', ['idea' => null, 'defaults' => $defaults, 'brand' => $templates->brand(), 'templates' => $templates->all(), 'template' => $template]);
    }

    /** Saves a template's settings (from the designer), used for every picture made with it from now on. */
    public function saveTemplate(Request $request, string $template, Templates $templates): JsonResponse
    {
        abort_unless(in_array($template, Templates::names(), true), 404);
        $templates->save($template, (array) $request->input('settings', []), $request->user());

        return response()->json(['saved' => true, 'settings' => $templates->all()[$template]]);
    }

    public function resetTemplate(Request $request, string $template, Templates $templates): RedirectResponse
    {
        abort_unless(in_array($template, Templates::names(), true), 404);
        $templates->reset($template, $request->user());

        return redirect()->route('admin.studio.templates')->with('status', 'studio-template-reset');
    }

    /**
     * Keeps a designed picture with the idea: one per language and size, the newest replacing the
     * last. Its design (template, words, settings, photo placing) is kept too, to edit it later. A
     * PNG, or a JPEG when the PNG is larger than the server takes (the designer chooses).
     */
    public function saveImage(Request $request, SocialPost $socialPost, Templates $templates): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'file', 'mimes:png,jpg', 'max:'.self::IMAGE_MAX_KB],
            'locale' => ['required', Rule::in(['ar', 'en'])],
            'size' => ['required', Rule::in(array_keys(SocialPost::SIZES))],
            'slide' => ['nullable', 'integer', 'min:1', 'max:5'],
            'design' => ['nullable', 'json', 'max:20000'],
        ]);
        $slide = (int) ($data['slide'] ?? 1);
        $same = fn (array $image) => $image['locale'] === $data['locale'] && $image['size'] === $data['size'] && ($image['slide'] ?? 1) === $slide;
        $disk = Storage::disk('media');
        $images = collect($socialPost->images ?? []);
        foreach ($images->filter($same) as $old) {
            $disk->delete($old['file']);
        }
        $extension = $request->file('image')->extension() === 'png' ? 'png' : 'jpg';
        $file = $request->file('image')->storeAs('studio/'.$socialPost->id, $data['locale'].'-'.$data['size'].'-'.$slide.'-'.now()->timestamp.'.'.$extension, 'media');
        $socialPost->update(['images' => $images->reject($same)
            ->push(array_filter(['file' => $file, 'locale' => $data['locale'], 'size' => $data['size'], 'slide' => $slide, 'design' => $this->savedDesign($data['design'] ?? null, $templates)], fn ($value) => $value !== null))->sortBy(fn (array $image) => [$image['locale'], $image['size'], $image['slide'] ?? 1])->values()->all()]);
        $this->audit->record('studio.image_saved', $socialPost, ['locale' => $data['locale'], 'size' => $data['size']]);

        // The design page saves in the background, then reloads: the message waits for that reload.
        session()->flash('status', 'studio-image-saved');

        return $request->expectsJson() ? response()->json(['saved' => true]) : redirect()->route('admin.studio.design', $socialPost);
    }

    /**
     * A saved picture's design as the designer sent it, kept to known fields and allowed values.
     *
     * @return array<string, mixed>|null
     */
    private function savedDesign(?string $json, Templates $templates): ?array
    {
        $design = $json ? json_decode($json, true) : null;
        if (! is_array($design) || ! in_array($design['template'] ?? null, Templates::names(), true)) {
            return null;
        }
        $text = fn (string $key, int $max) => mb_substr(is_string($design[$key] ?? null) ? $design[$key] : '', 0, $max);
        $between = fn (string $key, int $min, int $max, int $default) => is_numeric($design[$key] ?? null) ? max($min, min($max, (int) $design[$key])) : $default;

        return [
            'template' => $design['template'],
            'badge' => $text('badge', 60),
            'headline' => $text('headline', 200),
            'number' => $text('number', 24),
            'lines' => $text('lines', 600),
            'tagline' => $text('tagline', 80),
            'use_photo' => (bool) ($design['use_photo'] ?? true),
            'own_photo' => (bool) ($design['own_photo'] ?? false),
            'zoom' => $between('zoom', 100, 250, 100),
            'x' => $between('x', 0, 100, 50),
            'y' => $between('y', 0, 100, 50),
            'settings' => $templates->clean(is_array($design['settings'] ?? null) ? $design['settings'] : []),
        ];
    }

    /** A saved picture (staff only), to view or download. */
    public function image(SocialPost $socialPost, int $index): StreamedResponse
    {
        $image = ($socialPost->images ?? [])[$index] ?? null;
        abort_unless($image && Storage::disk('media')->exists($image['file']), 404);

        $extension = pathinfo($image['file'], PATHINFO_EXTENSION) === 'jpg' ? 'jpg' : 'png';

        return Storage::disk('media')->download($image['file'], 'saas-'.$socialPost->id.'-'.$image['locale'].'-'.$image['size'].'.'.$extension, ['Content-Type' => $extension === 'jpg' ? 'image/jpeg' : 'image/png']);
    }

    /**
     * Queues an approved post for X and/or Telegram at a time (Riyadh), or as soon as possible:
     * it goes out within a minute of that time (saas:studio-publish).
     */
    public function schedule(Request $request, SocialPost $socialPost): RedirectResponse
    {
        abort_unless(in_array($socialPost->status, ['ready', 'scheduled'], true), 422);
        $data = $request->validate([
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(SocialPost::CHANNELS)],
            'post_locale' => ['required', Rule::in(['ar', 'en'])],
            'scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        if (in_array('x', $data['channels'], true) && blank($data['post_locale'] === 'en' ? $socialPost->text_en : $socialPost->text_ar)) {
            return back()->withErrors(['channels' => __('studio.publish.no_text')]);
        }
        $at = isset($data['scheduled_at']) ? Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], config('saas.business_timezone'))->utc() : now();
        $socialPost->update([
            'status' => 'scheduled', 'channels' => array_values(array_unique($data['channels'])), 'post_locale' => $data['post_locale'],
            'scheduled_at' => $at->isPast() ? now() : $at, 'results' => null,
        ]);
        $this->audit->record('studio.scheduled', $socialPost, ['channels' => $socialPost->channels, 'at' => $socialPost->scheduled_at->toIso8601String()]);

        return back()->with('status', 'studio-scheduled');
    }

    /** Takes a post back from the queue before it goes out. */
    public function unschedule(SocialPost $socialPost): RedirectResponse
    {
        if ($socialPost->status === 'scheduled') {
            $socialPost->update(['status' => 'ready', 'scheduled_at' => null]);
            $this->audit->record('studio.unscheduled', $socialPost);
        }

        return back()->with('status', 'studio-unscheduled');
    }

    /** Writes (or rewrites) the idea's two texts with AI. */
    public function write(SocialPost $socialPost, PostWriter $writer): RedirectResponse
    {
        if (! $writer->available()) {
            return back()->with('status', 'studio-ai-off');
        }

        return back()->with('status', $writer->write($socialPost) ? 'studio-written' : 'studio-write-failed');
    }
}
