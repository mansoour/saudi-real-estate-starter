<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Localization\LocaleRegistry;
use App\Notifications\EmailTemplates;
use App\Notifications\EmailTemplateTest;
use App\Notifications\NotificationPresenter;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The wording of every email sent to members, per language: change any part, preview
 * it with example values, switch optional emails off, or go back to the built-in text.
 */
class EmailTemplateController extends Controller
{
    public function __construct(
        private readonly EmailTemplates $templates,
        private readonly AuditLogger $audit,
    ) {}

    public function index(): View
    {
        $overrides = $this->templates->overrides();

        return view('admin.email-templates.index', [
            'groups' => collect(EmailTemplates::TEMPLATES)->map(fn ($meta, $key) => [
                'key' => $key,
                'group' => $meta[0],
                'optional' => $meta[2],
                'customized' => collect($overrides[$key]['content'] ?? [])->flatten()->filter()->isNotEmpty(),
                'enabled' => $this->templates->enabled($key),
            ])->groupBy('group'),
        ]);
    }

    public function edit(string $template, LocaleRegistry $locales): View
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$template]), 404);
        $override = $this->templates->overrides()[$template] ?? ['content' => [], 'is_enabled' => true];
        $defaults = [];

        foreach ($locales->codes() as $code) {
            $defaults[$code] = $this->inLocale($code, fn () => $this->templates->defaults($template, array_map(fn ($name) => '{'.$name.'}', array_combine(EmailTemplates::TEMPLATES[$template][1], EmailTemplates::TEMPLATES[$template][1]))));
        }

        return view('admin.email-templates.edit', [
            'key' => $template,
            'meta' => EmailTemplates::TEMPLATES[$template],
            'content' => $override['content'],
            'enabled' => $override['is_enabled'],
            'defaults' => $defaults,
            'locales' => $locales->active(),
        ]);
    }

    public function update(Request $request, string $template, LocaleRegistry $locales): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$template]), 404);
        $rules = ['is_enabled' => ['boolean']];

        foreach ($locales->codes() as $code) {
            foreach (EmailTemplates::PARTS as $part) {
                $rules["content.{$code}.{$part}"] = ['nullable', 'string', $part === 'intro' || $part === 'outro' ? 'max:3000' : 'max:200'];
            }
        }

        $data = $request->validate($rules);
        $content = collect($data['content'] ?? [])->map(fn ($parts) => array_filter((array) $parts, fn ($value) => filled($value)))->filter()->all();

        DB::table('email_templates')->updateOrInsert(['key' => $template], [
            'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
            'is_enabled' => EmailTemplates::TEMPLATES[$template][2] ? $request->boolean('is_enabled', true) : true,
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        $this->templates->forget();
        $this->audit->record('email_templates.updated', metadata: ['template' => $template, 'languages' => array_keys($content)]);

        return redirect()->route('admin.email-templates.edit', $template)->with('status', 'saved');
    }

    public function reset(string $template): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$template]), 404);
        DB::table('email_templates')->where('key', $template)->delete();
        $this->templates->forget();
        $this->audit->record('email_templates.reset', metadata: ['template' => $template]);

        return redirect()->route('admin.email-templates.edit', $template)->with('status', 'reset');
    }

    /**
     * The email as members receive it, with example values, in the chosen language.
     */
    public function preview(Request $request, string $template, LocaleRegistry $locales): Response
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$template]), 404);
        $locale = $locales->isActive($request->query('locale')) ? (string) $request->query('locale') : App::getLocale();

        $html = $this->inLocale($locale, fn (): string => (string) $this->sample($template, $locale)->render());

        return response($html)->header('X-Frame-Options', 'SAMEORIGIN');
    }

    /**
     * The email sent to the staff member's own address, as members get it, in the chosen language.
     */
    public function test(Request $request, string $template, LocaleRegistry $locales): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$template]), 404);
        $locale = $locales->isActive($request->input('locale')) ? (string) $request->input('locale') : App::getLocale();

        try {
            $message = $this->inLocale($locale, fn (): MailMessage => $this->sample($template, $locale));
            // Sent in that language: the layout (direction, footer) follows it too.
            Notification::route('mail', $request->user()->email)->notifyNow((new EmailTemplateTest($message))->locale($locale));
            $this->audit->record('email_templates.test_sent', metadata: ['template' => $template, 'locale' => $locale]);

            return back()->with('status', 'test-sent');
        } catch (Throwable $e) {
            Log::warning('Email template test failed.', ['template' => $template, 'exception' => $e->getMessage()]);
            $this->audit->record('email_templates.test_sent', metadata: ['template' => $template, 'locale' => $locale], result: 'failure');

            return back()->with('status', 'test-failed');
        }
    }

    /**
     * The template with example values, in the current language; a member email with its own
     * title and text, as members get it.
     */
    private function sample(string $template, string $locale): MailMessage
    {
        $samples = EmailTemplates::samples($locale);
        if (str_starts_with($template, 'member.')) {
            $text = app(NotificationPresenter::class)->text(substr($template, 7), $samples);
            $samples = [...$samples, 'title' => $text['title'] ?: $samples['title'], 'body' => $text['body'] ?: $samples['body']];
        }

        return $this->templates->message($template, $samples, url('/'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function inLocale(string $locale, callable $callback): mixed
    {
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            return $callback();
        } finally {
            App::setLocale($previous);
        }
    }
}
