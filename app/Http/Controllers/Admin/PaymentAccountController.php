<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The bank accounts and wallets visitors pay into by transfer for a request or an owner's listing
 * (Admin > Payments > Payment accounts). A request's payment page offers the active ones, and
 * the visitor sends the receipt staff confirm on the request.
 */
class PaymentAccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.payment-accounts.index', [
            'accounts' => PaymentAccount::query()->withCount('propertyRequests')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = PaymentAccount::query()->create($this->validated($request));
        $this->audit->record('payment_accounts.created', $account, ['provider' => $account->provider]);

        return redirect()->route('admin.payment-accounts.index')->with('status', 'saved');
    }

    public function update(Request $request, PaymentAccount $paymentAccount): RedirectResponse
    {
        $paymentAccount->update($this->validated($request));
        $this->audit->record('payment_accounts.updated', $paymentAccount, ['active' => $paymentAccount->is_active]);

        return redirect()->route('admin.payment-accounts.index')->with('status', 'saved');
    }

    /** Requests paid into it keep their record (the account link is cleared). */
    public function destroy(PaymentAccount $paymentAccount): RedirectResponse
    {
        $paymentAccount->delete();
        $this->audit->record('payment_accounts.deleted', null, ['provider' => $paymentAccount->provider, 'account_name' => $paymentAccount->account_name]);

        return redirect()->route('admin.payment-accounts.index')->with('status', 'deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        // IBANs and numbers as people paste them: spaces and dashes out, upper case.
        $request->merge([
            'iban' => filled($request->input('iban')) ? strtoupper(preg_replace('/[\s-]+/', '', (string) $request->input('iban'))) : null,
            'phone' => filled($request->input('phone')) ? preg_replace('/[\s-]+/', '', (string) $request->input('phone')) : null,
        ]);
        $kind = $request->input('kind');
        $data = $request->validate([
            'kind' => ['required', Rule::in(PaymentAccount::KINDS)],
            'provider' => ['required', Rule::in(PaymentAccount::providers(is_string($kind) && in_array($kind, PaymentAccount::KINDS, true) ? $kind : 'bank'))],
            'label' => ['nullable', 'required_if:provider,'.PaymentAccount::OTHER, 'string', 'max:80'],
            'account_name' => ['required', 'string', 'max:120'],
            // An IBAN: country code, check digits and the account (spaces are taken out).
            'iban' => ['nullable', 'required_if:kind,bank', 'regex:/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/'],
            'account_number' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'required_if:kind,wallet', 'regex:/^\+?\d{7,15}$/'],
            ...PaymentAccount::localizedRules('note', required: false, max: 300),
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'iban.regex' => __('admin.payment_accounts.errors.iban'),
            'phone.regex' => __('admin.payment_accounts.errors.phone'),
        ]);

        return [
            ...$data,
            'label' => $data['provider'] === PaymentAccount::OTHER ? $data['label'] : null,
            'iban' => $data['kind'] === 'bank' ? $data['iban'] : null,
            'account_number' => $data['kind'] === 'bank' ? ($data['account_number'] ?? null) : null,
            'phone' => $data['kind'] === 'wallet' ? $data['phone'] : null,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
