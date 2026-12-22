<?php

namespace App\Http\Controllers;

use App\Models\RequestForm;
use App\Services\Properties\PropertyRequests;
use App\Support\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A form staff added (Admin > Properties > Request forms), at /forms/{key}: its introduction, the
 * visitor's details and the form's questions. What is sent goes to Admin > Requests under the
 * form's name, with the same sign-in and payment settings as the built-in forms.
 */
class CustomRequestFormController extends Controller
{
    public function __construct(private readonly PropertyRequests $requests) {}

    public function show(string $key): View
    {
        return view('requests.custom', ['key' => $key, 'form' => $this->form($key)]);
    }

    public function store(Request $request, string $key): RedirectResponse
    {
        $form = $this->form($key);
        if ($form['requires_login'] && ! $request->user()) {
            redirect()->setIntendedUrl(route('forms.show', $key));

            return redirect()->route('login')->with('status', __('requests.sign_in_first'));
        }
        $data = $request->validate(
            $this->requests->rules($key, $request->ip()),
            ['recaptcha_token.required' => __('ui.recaptcha.failed')],
            array_filter((array) __('requests.fields'), 'is_string'),
        );
        $saved = $this->requests->submit($key, $data, $request->user());
        app(Tracking::class)->lead($saved);

        return $saved->payment_status === 'pending'
            ? redirect()->to($saved->paymentUrl())
            : redirect()->route('forms.show', $key)->with('status', 'request-sent')->with('request_reference', $saved->reference());
    }

    /** @return array<string, mixed> */
    private function form(string $key): array
    {
        $form = RequestForm::custom()[$key] ?? null;
        abort_unless($form && $form['enabled'], 404);

        return $form;
    }
}
