<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\PromoCode;
use App\Notifications\MemberNotification;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The partner program for staff: applications, approving (with a first promo code), pausing,
 * each partner's codes, earnings and bank details, and recording the payouts sent to them.
 */
class PartnerController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    public function index(Request $request, SettingsRegistry $registry): View
    {
        $status = in_array($request->query('status'), Partner::STATUSES, true) ? (string) $request->query('status') : null;
        $available = PartnerCommission::query()->where('status', 'earned')->where('available_at', '<=', now());

        return view('admin.partners.index', [
            'partners' => Partner::query()->with(['user:id,name,email', 'promoCodes:id,partner_id,code'])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->orderByRaw('payout_requested_at is null')->orderByRaw("status = 'pending' desc")->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'counts' => [
                'pending' => Partner::query()->where('status', 'pending')->count(),
                'approved' => Partner::query()->where('status', 'approved')->count(),
                'available' => round((float) (clone $available)->sum('amount'), 2),
                'paid' => round((float) PartnerPayout::query()->sum('amount'), 2),
            ],
            'definitions' => $registry->grouped()['partners'],
            'icons' => ['partners' => 'handshake'],
            'values' => $this->settings->values(),
        ]);
    }

    public function show(Partner $partner): View
    {
        return view('admin.partners.show', [
            'partner' => $partner->load(['user', 'promoCodes', 'payouts' => fn ($q) => $q->latest('paid_at')]),
            'commissions' => $partner->commissions()->with(['payment:id,user_id,plan_id,amount,currency,paid_at', 'promoCode:id,code'])->latest('id')->paginate(25),
            'balances' => $partner->balances(),
            'iban' => session('reveal-iban') === $partner->id ? ($partner->usesWallet() ? $partner->payout_phone : $partner->iban) : null,
        ]);
    }

    public function decide(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])], 'staff_note' => ['nullable', 'string', 'max:1000']]);
        $first = $data['status'] === 'approved' && ! $partner->promoCodes()->exists();

        DB::transaction(function () use ($partner, $data, $request, $first) {
            $partner->update(['status' => $data['status'], 'staff_note' => $data['staff_note'] ?? $partner->staff_note, 'decided_at' => now(), 'decided_by' => $request->user()->id]);
            // Their first code on approval: the default percentage, as discount and commission.
            if ($first) {
                $percent = (int) $this->settings->get('partners.default_percent');
                PromoCode::query()->create(['code' => $this->suggestCode($partner), 'description' => $partner->full_name, 'discount_percent' => $percent, 'partner_id' => $partner->id, 'commission_percent' => $percent, 'max_uses_per_member' => 1, 'is_active' => true, 'created_by' => $request->user()->id]);
            }
        });
        $this->audit->record('partners.'.$data['status'], $partner);

        $partner->user?->notify(new MemberNotification('partner_status', [
            'status' => __('partners.statuses.'.$data['status'], [], $partner->user->preferredLocale()),
            'message' => __('partners.status_messages.'.$data['status'], [], $partner->user->preferredLocale()),
        ], route('partners.dashboard')));

        return redirect()->route('admin.partners.show', $partner)->with('status', 'decided');
    }

    public function payout(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:1000'], 'currency' => ['required', 'string', 'size:3'], 'receipt' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,pdf', 'max:5120']]);

        $payout = DB::transaction(function () use ($partner, $data, $request) {
            $rows = $partner->commissions()->where('status', 'earned')->where('available_at', '<=', now())->where('currency', $data['currency'])->lockForUpdate()->get();
            $amount = round((float) $rows->sum('amount'), 2);
            if ($rows->isEmpty() || $amount <= 0) {
                return null;
            }
            $receipt = $request->file('receipt');
            $path = $receipt ? 'partner-receipts/'.$partner->id.'/'.Str::random(24).'.'.($receipt->guessExtension() === 'jpeg' ? 'jpg' : $receipt->guessExtension()) : null;
            if ($receipt) {
                UploadStorage::disk()->put($path, $receipt->getContent());
            }
            $payout = $partner->payouts()->create(['amount' => $amount, 'currency' => $data['currency'], 'reference' => $data['reference'], 'note' => $data['note'] ?? null, 'receipt_path' => $path, 'receipt_type' => $receipt?->getMimeType(), 'paid_at' => now(), 'paid_by' => $request->user()->id]);
            PartnerCommission::query()->whereKey($rows->modelKeys())->update(['status' => 'paid', 'payout_id' => $payout->id]);
            $partner->update(['payout_requested_at' => null]);

            return $payout;
        });

        if (! $payout) {
            return back()->with('status', 'nothing-to-pay');
        }
        $this->audit->record('partners.payout', $partner, ['payout' => $payout->id, 'amount' => (string) $payout->amount, 'currency' => $payout->currency]);
        $partner->user?->notify(new MemberNotification('partner_payout', ['amount' => number_format((float) $payout->amount, 2).' '.$payout->currency, 'reference' => $payout->reference], route('partners.dashboard')));

        return redirect()->route('admin.partners.show', $partner)->with('status', 'paid');
    }

    /** A transfer's receipt. */
    public function receipt(PartnerPayout $payout): Response
    {
        abort_unless($payout->receipt_path, 404);

        return app(UploadStorage::class)->response($payout->receipt_path, $payout->receipt_type ?? 'image/jpeg');
    }

    /** Shows the full IBAN once, on the next page; every reveal is recorded. */
    public function revealIban(Partner $partner): RedirectResponse
    {
        $this->audit->record('partners.iban_revealed', $partner);

        return redirect()->route('admin.partners.show', $partner)->with('reveal-iban', $partner->id);
    }

    private function suggestCode(Partner $partner): string
    {
        $base = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii(strtok($partner->full_name, ' ') ?: 'PARTNER')) ?: 'PARTNER', 10, ''));
        $code = $base.(int) $this->settings->get('partners.default_percent');
        while (PromoCode::query()->where('code', $code)->exists()) {
            $code = $base.random_int(10, 99);
        }

        return $code;
    }
}
