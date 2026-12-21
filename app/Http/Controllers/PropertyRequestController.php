<?php

namespace App\Http\Controllers;

use App\Http\Requests\PropertyRequestForm;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Services\Properties\PropertyRequests;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Visitors' requests: "Request a property", "List your property" and "Valuation request" pages,
 * and the viewing / interest form on a property's page. Each goes to Admin > Requests. Each form
 * follows its settings (Admin > Properties > Request forms): a switched-off form is not found
 * (Support\SitePages hides its page), one that needs an account sends visitors to sign in, and
 * one that costs something leads to its payment page.
 */
class PropertyRequestController extends Controller
{
    public function __construct(private readonly PropertyRequests $requests) {}

    public function create(Request $request, string $kind): View
    {
        return view('requests.form', [
            'kind' => $kind,
            'page' => $kind,
            'form' => RequestForm::for($kind),
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }

    public function store(PropertyRequestForm $form, string $kind): RedirectResponse
    {
        if ($signIn = $this->signInFirst($form, $kind, route(PropertyRequests::PAGES[$kind]))) {
            return $signIn;
        }
        $data = $form->validated();
        $photos = $kind === 'listing' ? array_values(array_filter((array) $form->file('photos', []))) : [];
        $saved = $this->requests->submit($kind, $data, $form->user(), null, $photos);

        return $this->sent($saved, route(PropertyRequests::PAGES[$kind]));
    }

    /** A viewing of, or interest in, a property on its page. */
    public function storeForProperty(PropertyRequestForm $form, Property $property): RedirectResponse
    {
        abort_unless($property->isListed() && RequestForm::for('property')['enabled'], 404);
        if ($signIn = $this->signInFirst($form, 'property', $property->url().'#request')) {
            return $signIn;
        }
        $saved = $this->requests->submit($form->kind(), $form->validated(), $form->user(), $property);

        return $this->sent($saved, $property->url().'#request');
    }

    /** What a request costs and whether it is paid; online payment opens once a gateway is connected. */
    public function payment(PropertyRequest $request): View
    {
        abort_unless($request->payment_status !== null, 404);

        return view('requests.payment', ['item' => $request->load('property')]);
    }

    /** A form that needs an account: visitors sign in first and come back to it. */
    private function signInFirst(Request $request, string $formKey, string $back): ?RedirectResponse
    {
        if ($request->user() || ! RequestForm::for($formKey)['requires_login']) {
            return null;
        }
        redirect()->setIntendedUrl($back);

        return redirect()->route('login')->with('status', __('requests.sign_in_first'));
    }

    private function sent(PropertyRequest $saved, string $back): RedirectResponse
    {
        if ($saved->payment_status === 'pending') {
            return redirect()->to($saved->paymentUrl());
        }

        return redirect()->to($back)->with('status', 'request-sent')->with('request_reference', $saved->reference());
    }
}
