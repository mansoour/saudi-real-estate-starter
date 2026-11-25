<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Newsletter\NewsletterList;
use App\Security\Recaptcha;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The public newsletter pages: subscribe with an email (no account needed), confirm it from
 * the email, and unsubscribe from the link at the foot of every newsletter email.
 */
class NewsletterController extends Controller
{
    public function __construct(private readonly NewsletterList $list) {}

    public function show(Request $request): View
    {
        return view('public.newsletter', ['user' => $request->user()]);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'recaptcha_token' => [Rule::requiredIf(fn () => app(Recaptcha::class)->enabledFor('newsletter')), function (string $attribute, mixed $value, Closure $fail) use ($request) {
                if (! app(Recaptcha::class)->passes('newsletter', is_string($value) ? $value : null, $request->ip())) {
                    $fail(__('ui.recaptcha.failed'));
                }
            }],
        ], ['recaptcha_token.required' => __('ui.recaptcha.failed')]);

        $result = $this->list->subscribe($data['email'], app()->getLocale(), $request->user());

        return redirect()->route('newsletter.show')->with('newsletter', $result);
    }

    public function confirm(string $token): View
    {
        $subscriber = NewsletterSubscriber::query()->where('token', $token)->firstOrFail();
        $this->list->confirm($subscriber);

        return view('public.newsletter-done', ['state' => 'confirmed']);
    }

    /** One page for anyone (member or visitor) arriving from an email: a button cancels the subscription. */
    public function unsubscribeForm(string $token): View
    {
        $subscriber = NewsletterSubscriber::query()->where('token', $token)->firstOrFail();

        return view('public.newsletter-unsubscribe', ['subscriber' => $subscriber]);
    }

    public function unsubscribe(string $token): View
    {
        $subscriber = NewsletterSubscriber::query()->where('token', $token)->firstOrFail();
        $this->list->unsubscribe($subscriber);

        return view('public.newsletter-done', ['state' => 'unsubscribed', 'subscriber' => $subscriber]);
    }
}
