<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\SaveAddressRequest;
use App\Models\CustomerAddress;
use App\Store\AddressBook;
use App\Store\Shipping\ShippingRates;
use App\Support\Countries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The member's saved addresses (Account → Addresses): add, change, delete and choose the
 * default, which checkout fills in first.
 */
class AddressController extends Controller
{
    public function __construct(private readonly AddressBook $book) {}

    public function index(Request $request, ShippingRates $rates): View
    {
        $countries = $rates->countries();

        return view('store.addresses', [
            'addresses' => $this->book->for($request->user()),
            'full' => $this->book->full($request->user()),
            'countries' => collect($countries)->mapWithKeys(fn (string $code) => [$code => Countries::name($code)])->sort()->all(),
        ]);
    }

    public function store(SaveAddressRequest $request): RedirectResponse
    {
        if ($this->book->full($request->user())) {
            return back()->withErrors(['address' => __('store.addresses.full', ['count' => AddressBook::LIMIT])]);
        }
        $this->book->save($request->user(), $request->validated());

        return redirect()->route('addresses.index')->with('status', 'address-saved');
    }

    public function update(SaveAddressRequest $request, CustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $address);
        $this->book->save($request->user(), $request->validated(), $address);

        return redirect()->route('addresses.index')->with('status', 'address-saved');
    }

    public function makeDefault(Request $request, CustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $address);
        $this->book->makeDefault($address);

        return redirect()->route('addresses.index')->with('status', 'address-default');
    }

    public function destroy(Request $request, CustomerAddress $address): RedirectResponse
    {
        $this->authorize('delete', $address);
        $this->book->delete($address);

        return redirect()->route('addresses.index')->with('status', 'address-deleted');
    }
}
