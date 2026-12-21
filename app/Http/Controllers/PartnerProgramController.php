<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerPayout;
use App\Models\User;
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
 * with their share link, earnings, payouts and bank details; and the share link itself, which
 * remembers the partner who sent the visitor.
 */
class PartnerProgramController extends Controller
{
    /** How long a share link remembers the partner who sent the visitor. */
    public const LINK_DAYS = 30;

    /** The cookie (and session key) holding that partner's code. */
    public const REFERRAL = 'partner_ref';

    public function __construct(private readonly SettingsService $settings) {}

    public function show(Request $request): View
    {
        $percent = (int) $this->settings->get('partners.default_percent');

        return view('partners.show', [
            'partner' => $request->user() ? $this->partnerOf($request->user()) : null,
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
        abort_if($this->partnerOf($request->user()) !== null, 409);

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
        $partner = $this->partnerOf($request->user());
        if (! $partner) {
            return redirect()->route('partners.show');
        }

        return view('partners.dashboard', [
            'partner' => $partner,
            'link' => $partner->code ? route('partners.link', $partner->code) : null,
            'balances' => $partner->balances(),
            'commissions' => $partner->commissions()->latest('id')->paginate(20),
            'payouts' => $partner->payouts()->latest('paid_at')->get(),
            'holdDays' => (int) $this->settings->get('partners.hold_days'),
            'minPayout' => (int) $this->settings->get('partners.min_payout'),
            'payoutDays' => (int) $this->settings->get('partners.payout_days'),
        ]);
    }

    public function bank(Request $request, AuditLogger $audit): RedirectResponse
    {
        $partner = $this->partnerOf($request->user());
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
        $partner = $this->partnerOf($request->user());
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

    /** A partner's share link: remembers the partner (in this visit and for 30 days), then shows the home page. */
    public function link(Request $request, string $code): RedirectResponse
    {
        $partner = Partner::query()->where('code', Partner::normalizeCode($code))->where('status', 'approved')->first();
        if ($partner) {
            $request->session()->put(self::REFERRAL, $partner->code);
            Cookie::queue(self::REFERRAL, $partner->code, self::LINK_DAYS * 24 * 60);
        }

        return redirect()->route('home');
    }

    private function partnerOf(User $user): ?Partner
    {
        return Partner::query()->where('user_id', $user->id)->first();
    }
}
