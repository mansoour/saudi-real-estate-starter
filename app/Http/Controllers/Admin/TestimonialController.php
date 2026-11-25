<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use App\Notifications\MemberNotification;
use App\Services\Audit\AuditLogger;
use App\Support\OptimizedImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reviews for the home page: entered from real customers' words, with their consent
 * confirmed before publishing. Photos are system media on the server.
 */
class TestimonialController extends Controller
{
    private const DISK = 'media';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), Testimonial::STATUSES, true) ? (string) $request->query('status') : null;

        return view('admin.testimonials.index', [
            'testimonials' => Testimonial::query()->with('user')->when($status, fn ($q, string $s) => $q->where('status', $s))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderBy('sort_order')->latest('id')->get(),
            'status' => $status,
            'counts' => Testimonial::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
        ]);
    }

    /** Approve a member's review: it shows on the reviews page, and the member is told. */
    public function approve(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $wasApproved = $testimonial->status === 'approved';
        $testimonial->forceFill(['status' => 'approved', 'is_published' => true, 'reviewed_at' => now(), 'reviewed_by' => $request->user()->id])->save();
        $this->audit->record('testimonials.approved', $testimonial);

        if (! $wasApproved && $testimonial->user) {
            $testimonial->user->notify(new MemberNotification('review_approved', [], route('reviews.index')));
        }

        return back()->with('status', 'approved');
    }

    public function reject(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $testimonial->forceFill(['status' => 'rejected', 'is_published' => false, 'on_home' => false, 'reviewed_at' => now(), 'reviewed_by' => $request->user()->id])->save();
        $this->audit->record('testimonials.rejected', $testimonial);

        return back()->with('status', 'rejected');
    }

    /** Show or hide an approved review, and pick it for the home page. */
    public function visibility(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $data = $request->validate(['is_published' => ['sometimes', 'boolean'], 'on_home' => ['sometimes', 'boolean']]);
        abort_if($testimonial->status !== 'approved' && ($request->boolean('is_published') || $request->boolean('on_home')), 422);

        $testimonial->forceFill(collect($data)->map(fn ($v) => (bool) $v)->all())->save();
        if ($testimonial->on_home && ! $testimonial->is_published) {
            $testimonial->forceFill(['on_home' => false])->save();
        }
        $this->audit->record('testimonials.visibility', $testimonial, ['published' => $testimonial->is_published, 'home' => $testimonial->on_home]);

        return back()->with('status', 'saved');
    }

    public function create(): View
    {
        return view('admin.testimonials.form', ['testimonial' => new Testimonial(['sort_order' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $testimonial = new Testimonial;
        $this->save($request, $testimonial);
        $this->audit->record('testimonials.created', $testimonial, ['published' => $testimonial->is_published]);

        return redirect()->route('admin.testimonials.index')->with('status', 'saved');
    }

    public function edit(Testimonial $testimonial): View
    {
        return view('admin.testimonials.form', ['testimonial' => $testimonial]);
    }

    public function update(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $this->save($request, $testimonial);
        $this->audit->record('testimonials.updated', $testimonial, ['published' => $testimonial->is_published]);

        return redirect()->route('admin.testimonials.index')->with('status', 'saved');
    }

    public function destroy(Testimonial $testimonial): RedirectResponse
    {
        if ($testimonial->photo_path) {
            Storage::disk(self::DISK)->delete($testimonial->photo_path);
        }

        $testimonial->delete();
        $this->audit->record('testimonials.deleted', $testimonial);

        return redirect()->route('admin.testimonials.index')->with('status', 'deleted');
    }

    public function photo(Testimonial $testimonial): Response
    {
        $path = $testimonial->photo_path;
        abort_unless($path && $testimonial->is_published && Storage::disk(self::DISK)->exists($path), 404);

        return app(OptimizedImage::class)->response(Storage::disk(self::DISK), $path, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function save(Request $request, Testimonial $testimonial): void
    {
        $data = $request->validate([
            'author_name' => ['required', 'string', 'max:80'],
            ...Testimonial::localizedRules('author_title', required: false, max: 120),
            ...Testimonial::localizedRules('quote', max: 600),
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'locale' => ['nullable', 'in:ar,en'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'consent_confirmed' => ['boolean'],
            // Nothing is published without the person's consent.
            'is_published' => ['boolean', 'prohibited_unless:consent_confirmed,1'],
            'photo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=96,max_width=2000,max_height=2000'],
            'remove_photo' => ['boolean'],
        ]);

        $testimonial->fill([
            ...collect($data)->except(['photo', 'remove_photo'])->all(),
            'locale' => $data['locale'] ?? null,
            'consent_confirmed' => $request->boolean('consent_confirmed'),
            'is_published' => $request->boolean('is_published') && $request->boolean('consent_confirmed'),
            'on_home' => $request->has('on_home') ? $request->boolean('on_home') && $request->boolean('is_published') : ($testimonial->exists ? $testimonial->on_home : $request->boolean('is_published')),
            'status' => $testimonial->status ?? 'approved',
            'updated_by' => $request->user()->id,
        ]);

        if (($request->boolean('remove_photo') || $request->file('photo')) && $testimonial->photo_path) {
            Storage::disk(self::DISK)->delete($testimonial->photo_path);
            $testimonial->photo_path = null;
        }

        if ($request->file('photo') instanceof UploadedFile) {
            $file = $request->file('photo');
            $testimonial->photo_path = 'testimonials/'.Str::random(16).'.'.($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
            Storage::disk(self::DISK)->put($testimonial->photo_path, $file->getContent());
        }

        $testimonial->save();
    }
}
