<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Payments\Checkout;
use App\Billing\Payments\PaymentMethods;
use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The bank accounts and wallets members can pay into by hand (Admin → Billing → Payment
 * accounts), with how long staff take to confirm a receipt and how long a member has to
 * upload it. Checkout offers the active ones beside online payment.
 */
class PaymentAccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    public function index(): View
    {
        return view('admin.payment-accounts.index', [
            'accounts' => PaymentAccount::query()->withCount('payments')->orderBy('sort_order')->orderBy('id')->get(),
            'reviewHours' => (int) $this->settings->get('payments.review_hours'),
            'transferDays' => (int) $this->settings->get('payments.transfer_days'),
            'methodsEnabled' => (array) $this->settings->get('payments.methods_enabled'),
            'onlineOn' => app(Checkout::class)->available(),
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

    /** Payments made to it keep their record (the account link is cleared). */
    public function destroy(PaymentAccount $paymentAccount): RedirectResponse
    {
        $paymentAccount->delete();
        $this->audit->record('payment_accounts.deleted', null, ['provider' => $paymentAccount->provider, 'account_name' => $paymentAccount->account_name]);

        return redirect()->route('admin.payment-accounts.index')->with('status', 'deleted');
    }

    /**
     * The ways to pay switched on at checkout. An online method also needs online payment
     * (Tuwaiq Pay) on under Integrations; until then it shows as coming soon.
     */
    public function methods(Request $request): RedirectResponse
    {
        $codes = $request->validate(['methods' => ['array'], 'methods.*' => [Rule::in(array_keys(PaymentMethods::METHODS))]])['methods'] ?? [];
        $this->settings->update(['payments.methods_enabled' => array_values(array_unique($codes))], $request->user());
        $this->audit->record('payments.methods_updated', null, ['methods' => $codes]);

        return redirect()->route('admin.payment-accounts.index')->with('status', 'methods-saved');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'review_hours' => ['required', 'integer', 'min:1', 'max:72'],
            'transfer_days' => ['required', 'integer', 'min:1', 'max:14'],
        ]);
        $this->settings->update(['payments.review_hours' => (int) $data['review_hours'], 'payments.transfer_days' => (int) $data['transfer_days']], $request->user());

        return redirect()->route('admin.payment-accounts.index')->with('status', 'settings-saved');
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
