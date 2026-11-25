<?php

namespace App\Http\Controllers;

use App\Billing\Payments\Checkout;
use App\Billing\Promos;
use App\Models\Partner;
use App\Models\PartnerPayout;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The partner program for members: an unlisted page (shared by link only, never in menus or
 * search results) with the program and its terms and the application; the partner's own page
 * with their codes, earnings, payouts and bank details; and short share links that carry a code
 * to checkout.
 */
class PartnerProgramController extends Controller
{
    /** How long a code from a share link waits for the visitor to buy. */
    private const LINK_DAYS = 30;

    public function __construct(private readonly SettingsService $settings, private readonly Promos $promos) {}

    public function show(Request $request, Checkout $checkout): View
    {
        $percent = (int) $this->settings->get('partners.default_percent');

        return view('partners.show', [
            'calculator' => $this->calculator($checkout, $percent),
            'partner' => $request->user() ? $this->promos->partnerOf($request->user()) : null,
            'open' => (bool) $this->settings->get('partners.open'),
            'percent' => $percent,
            'holdDays' => (int) $this->settings->get('partners.hold_days'),
            'minPayout' => (int) $this->settings->get('partners.min_payout'),
            'payoutDays' => (int) $this->settings->get('partners.payout_days'),
        ]);
    }

    public function apply(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($this->settings->get('partners.open'), 403);
        abort_if($this->promos->partnerOf($request->user()) !== null, 409);

        $request->merge(['phone' => preg_replace('/\s+/', '', (string) $request->input('phone'))]);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{7,15}$/'],
            'channels' => ['required', 'string', 'max:2000'],
            'plan' => ['required', 'string', 'max:2000'],
            'terms' => ['accepted'],
        ], ['phone.regex' => __('partners.dashboard.phone_invalid')]);
        $partner = Partner::query()->create([...collect($data)->except('terms')->all(), 'user_id' => $request->user()->id, 'status' => 'pending', 'terms_accepted_at' => now()]);
        $audit->record('partners.applied', $partner, actor: $request->user());
        StaffAlerts::send('staff_partner_application', ['name' => $partner->full_name], route('admin.partners.show', $partner));

        return redirect()->route('partners.show')->with('status', 'applied');
    }

    public function dashboard(Request $request): View|RedirectResponse
    {
        $partner = $this->promos->partnerOf($request->user());
        if (! $partner) {
            return redirect()->route('partners.show');
        }

        return view('partners.dashboard', [
            'partner' => $partner,
            'codes' => $partner->promoCodes()->latest('id')->get()->map(fn (PromoCode $code) => ['code' => $code, 'stats' => $this->promos->stats($code)]),
            'balances' => $partner->balances(),
            'commissions' => $partner->commissions()->with(['promoCode:id,code', 'payment:id,plan_id,period,amount,currency,paid_at', 'payment.plan:id,name'])->latest('id')->paginate(20),
            'payouts' => $partner->payouts()->latest('paid_at')->get(),
            'holdDays' => (int) $this->settings->get('partners.hold_days'),
            'minPayout' => (int) $this->settings->get('partners.min_payout'),
            'payoutDays' => (int) $this->settings->get('partners.payout_days'),
        ]);
    }

    public function bank(Request $request, AuditLogger $audit): RedirectResponse
    {
        $partner = $this->promos->partnerOf($request->user());
        abort_unless($partner !== null, 404);
        $request->merge([
            'iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')) ?? ''),
            'payout_phone' => preg_replace('/\s+/', '', (string) $request->input('payout_phone')) ?? '',
        ]);
        $wallet = in_array($request->input('payout_method'), Partner::WALLETS, true);
        $data = $request->validate([
            'payout_method' => ['required', Rule::in([...Partner::WALLETS, ...Partner::BANKS])],
            'account_holder' => ['required', 'string', 'max:120'],
            'iban' => [Rule::requiredIf(! $wallet), 'nullable', 'string', 'regex:/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/'],
            'payout_phone' => [Rule::requiredIf($wallet), 'nullable', 'string', 'regex:/^\+?\d{7,15}$/'],
        ], ['iban.regex' => __('partners.dashboard.iban_invalid'), 'payout_phone.regex' => __('partners.dashboard.phone_invalid')]);
        $partner->update([
            'payout_method' => $data['payout_method'],
            'bank_name' => __('partners.methods.'.$data['payout_method'], [], 'en'),
            'account_holder' => $data['account_holder'],
            'iban' => $wallet ? null : $data['iban'],
            'iban_last4' => $wallet ? null : substr($data['iban'], -4),
            'payout_phone' => $wallet ? $data['payout_phone'] : null,
        ]);
        $audit->record('partners.bank_updated', $partner, actor: $request->user());

        return redirect()->route('partners.dashboard')->with('status', 'bank-saved');
    }

    /** The partner asks for their ready balance; staff transfer it within the promised days. */
    public function requestPayout(Request $request, AuditLogger $audit): RedirectResponse
    {
        $partner = $this->promos->partnerOf($request->user());
        abort_unless($partner?->isApproved(), 404);
        $ready = (float) ($partner->balances()['available']['SAR'] ?? 0);
        if (! $partner->hasBankDetails() || $ready < (int) $this->settings->get('partners.min_payout') || $partner->payout_requested_at) {
            return redirect()->route('partners.dashboard')->with('status', 'request-refused');
        }
        $partner->update(['payout_requested_at' => now()]);
        $audit->record('partners.payout_requested', $partner, ['amount' => $ready], actor: $request->user());
        StaffAlerts::send('staff_partner_payout_request', ['name' => $partner->full_name, 'amount' => number_format($ready, 2).' SAR'], route('admin.partners.show', $partner));

        return redirect()->route('partners.dashboard')->with('status', 'requested');
    }

    /** The receipt of a transfer sent to this partner. */
    public function receipt(Request $request, PartnerPayout $payout): Response
    {
        abort_unless($payout->partner?->user_id === $request->user()->id && $payout->receipt_path, 404);

        return app(UploadStorage::class)->response($payout->receipt_path, $payout->receipt_type ?? 'image/jpeg');
    }

    /** A partner's share link: keeps the code for checkout (in this visit and for 30 days), then shows the plans. */
    public function link(Request $request, string $code): RedirectResponse
    {
        $promo = $this->promos->find($code);
        if (! $promo || ! $promo->is_active) {
            return redirect()->route('pricing');
        }
        $request->session()->put('promo', $promo->code);
        Cookie::queue('promo', $promo->code, self::LINK_DAYS * 24 * 60);

        return redirect()->route('pricing', ['promo' => $promo->code]);
    }

    /**
     * What a customer pays with a partner's code and what the partner earns, for each public
     * paid plan and period on sale: the plan's own sale first, then the code's discount (never
     * more than the most a promo may take off together), the commission on what is paid.
     *
     * @return list<array{code: string, name: string, periods: array<string, array{pays: float, earns: float}>}>
     */
    private function calculator(Checkout $checkout, int $percent): array
    {
        return Plan::query()->where('is_public', true)->where('is_free', false)->ordered()->get()
            ->map(function (Plan $plan) use ($checkout, $percent) {
                $sale = (int) ($plan->activeDiscount()['percent'] ?? 0);
                $off = min($percent, max(0, PromoCode::MAX_PERCENT - $sale));
                $periods = [];
                foreach (array_keys(Plan::PERIODS) as $period) {
                    $price = $checkout->saleAmount($plan, $period);
                    if ($price !== null) {
                        $pays = round($price * (100 - $off) / 100, 2);
                        $periods[$period] = ['pays' => $pays, 'earns' => round($pays * $percent / 100, 2)];
                    }
                }

                return ['code' => $plan->code, 'name' => (string) $plan->localized('name'), 'periods' => $periods];
            })
            ->filter(fn (array $plan) => $plan['periods'] !== [])->values()->all();
    }
}
