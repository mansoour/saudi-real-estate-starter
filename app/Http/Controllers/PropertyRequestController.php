<?php

namespace App\Http\Controllers;

use App\Http\Requests\PropertyRequestForm;
use App\Models\Property;
use App\Services\Properties\PropertyRequests;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Visitors' requests: "Request a property", "List your property" and "Valuation request" pages,
 * and the viewing / interest form on a property's page. Each goes to Admin > Requests.
 */
class PropertyRequestController extends Controller
{
    public function __construct(private readonly PropertyRequests $requests) {}

    public function create(Request $request, string $kind): View
    {
        return view('requests.form', [
            'kind' => $kind,
            'page' => $kind,
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }

    public function store(PropertyRequestForm $form, string $kind): RedirectResponse
    {
        $data = $form->validated();
        $photos = $kind === 'listing' ? array_values(array_filter((array) $form->file('photos', []))) : [];
        $saved = $this->requests->submit($kind, $data, $form->user(), null, $photos);

        return redirect()->route(PropertyRequests::PAGES[$kind])->with('status', 'request-sent')->with('request_reference', $saved->reference());
    }

    /** A viewing of, or interest in, a property on its page. */
    public function storeForProperty(PropertyRequestForm $form, Property $property): RedirectResponse
    {
        abort_unless($property->isListed(), 404);
        $saved = $this->requests->submit($form->kind(), $form->validated(), $form->user(), $property);

        return redirect()->to($property->url().'#request')->with('status', 'request-sent')->with('request_reference', $saved->reference());
    }
}
