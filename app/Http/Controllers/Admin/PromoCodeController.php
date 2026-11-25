<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Promos;
use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Promo codes: created and edited by staff, each with its own figures (paid uses, money taken,
 * discount given, partner commission). A code that was used is switched off, never deleted.
 */
class PromoCodeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly Promos $promos) {}

    public function index(Request $request): View
    {
        $codes = PromoCode::query()->with('partner.user:id,name')->latest('id')->paginate(30);

        return view('admin.promo-codes.index', [
            'codes' => $codes,
            'stats' => $codes->getCollection()->mapWithKeys(fn (PromoCode $code) => [$code->id => $this->promos->stats($code)]),
            'totals' => [
                'codes' => PromoCode::query()->where('is_active', true)->count(),
                'uses' => Payment::query()->whereNotNull('promo_code_id')->where('status', Payment::PAID)->count(),
                'discount' => round((float) Payment::query()->whereNotNull('promo_code_id')->where('status', Payment::PAID)->sum('promo_discount'), 2),
                'revenue' => round((float) Payment::query()->whereNotNull('promo_code_id')->where('status', Payment::PAID)->sum('amount'), 2),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $partner = $request->integer('partner') ? Partner::query()->find($request->integer('partner')) : null;

        return view('admin.promo-codes.form', $this->formData(new PromoCode([
            'discount_percent' => (int) app(SettingsService::class)->get('partners.default_percent'),
            'partner_id' => $partner?->id,
            'max_uses_per_member' => 1,
            'is_active' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $code = new PromoCode(['created_by' => $request->user()->id]);
        $this->save($request, $code);
        $this->audit->record('promo_codes.created', $code, ['code' => $code->code]);

        return redirect()->route('admin.promo-codes.index')->with('status', 'saved');
    }

    public function edit(PromoCode $promoCode): View
    {
        return view('admin.promo-codes.form', $this->formData($promoCode));
    }

    public function update(Request $request, PromoCode $promoCode): RedirectResponse
    {
        $this->save($request, $promoCode);
        $this->audit->record('promo_codes.updated', $promoCode, ['code' => $promoCode->code]);

        return redirect()->route('admin.promo-codes.index')->with('status', 'saved');
    }

    public function destroy(PromoCode $promoCode): RedirectResponse
    {
        if ($promoCode->payments()->exists()) {
            $promoCode->update(['is_active' => false]);

            return redirect()->route('admin.promo-codes.index')->with('status', 'deactivated');
        }
        $promoCode->delete();
        $this->audit->record('promo_codes.deleted', $promoCode, ['code' => $promoCode->code]);

        return redirect()->route('admin.promo-codes.index')->with('status', 'deleted');
    }

    private function save(Request $request, PromoCode $code): void
    {
        $request->merge(['code' => PromoCode::normalize($request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/u', Rule::unique('promo_codes', 'code')->ignore($code->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_percent' => ['required', 'integer', 'min:1', 'max:'.PromoCode::MAX_PERCENT],
            'partner_id' => ['nullable', 'integer', Rule::exists('partners', 'id')],
            'commission_percent' => ['nullable', 'integer', 'min:0', 'max:90'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', Rule::exists('plans', 'id')],
            'periods' => ['nullable', 'array'],
            'periods.*' => [Rule::in(array_keys(Plan::PERIODS))],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_member' => ['required', 'integer', 'min:1', 'max:100'],
            'first_payment_only' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $tz = config('saas.business_timezone');
        $code->fill([
            ...$data,
            'starts_at' => filled($data['starts_at'] ?? null) ? Carbon::parse($data['starts_at'], $tz)->utc() : null,
            'ends_at' => filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at'], $tz)->utc() : null,
            'plan_ids' => array_values(array_map('intval', $data['plan_ids'] ?? [])) ?: null,
            'periods' => array_values($data['periods'] ?? []) ?: null,
            'first_payment_only' => $request->boolean('first_payment_only'),
            'is_active' => $request->boolean('is_active'),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function formData(PromoCode $code): array
    {
        return [
            'code' => $code,
            'plans' => Plan::query()->ordered()->where('is_free', false)->get(),
            'partners' => Partner::query()->where('status', 'approved')->orderBy('full_name')->get(['id', 'full_name']),
        ];
    }
}
