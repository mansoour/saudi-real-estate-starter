<?php

namespace App\Http\Controllers;

use App\Billing\Checkouts\CheckoutTracker;
use App\Billing\Entitlements;
use App\Billing\FeatureCatalog;
use App\Billing\FeatureUsage;
use App\Billing\Invoices\InvoicePdf;
use App\Billing\Payments\Checkout;
use App\Billing\Payments\CheckoutException;
use App\Billing\Payments\PaymentMethods;
use App\Billing\Payments\PaymentSync;
use App\Billing\Payments\PurchaseGuard;
use App\Billing\Payments\RefundPolicy;
use App\Billing\Payments\Renewals;
use App\Billing\PlanPresenter;
use App\Billing\Promos;
use App\Billing\Trials;
use App\Models\CancellationRequest;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\UsagePack;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member's billing: their plan and when it ends, auto-renewal (once recurring payments
 * are on), payments and receipts, asking to cancel the plan; and buying a plan period or an
 * extra-use pack with Tuwaiq Pay or by bank transfer or wallet (with a receipt staff
 * confirm). Tuwaiq Pay does not send members back to a return address, so after paying they
 * come back to the payment page, which checks the status itself.
 */
class BillingController extends Controller
{
    public function __construct(private readonly SettingsService $settings, private readonly AuditLogger $audit) {}

    public function index(Request $request, Entitlements $entitlements, Renewals $renewals, RefundPolicy $refunds, FeatureUsage $usage): View
    {
        $member = $request->user();
        $subscription = Subscription::query()->current()->where('user_id', $member->id)->with('plan', 'payment')->latest('starts_at')->first();
        $refundable = $refunds->latestPayment($member);

        return view('billing.index', [
            'plan' => $entitlements->planFor($member),
            'subscription' => $subscription,
            'upcoming' => Subscription::query()->where('user_id', $member->id)->where('status', Subscription::ACTIVE)->where('starts_at', '>', now())->with('plan')->orderBy('starts_at')->get(),
            'payments' => $member->payments()->with('plan', 'usagePack')->paginate(10),
            'recurring' => $renewals->recurringEnabled(),
            // A refund can be asked for only while the refund policy allows it; staff answer it.
            'trial' => $usage->trial($member),
            'refundRequest' => CancellationRequest::query()->where('user_id', $member->id)->latest('id')->first(),
            'refund' => $refundable && $refunds->problem($refundable) === null ? [
                'payment' => $refundable,
                'deadline' => $refunds->deadline($refundable),
                'used' => $refunds->usesSincePlanStarted($refundable),
                'max' => RefundPolicy::MAX_USES,
            ] : null,
        ]);
    }

    /**
     * The checkout, open to visitors: the period, how to pay and a promo code, with the order
     * summary. Paying needs an account, so a visitor's choices are kept (continueAsGuest)
     * while they sign up or sign in, and they come back here to finish.
     */
    public function checkout(Request $request, Checkout $checkout, Promos $promos, PaymentMethods $methods, PurchaseGuard $guard, CheckoutTracker $tracker, Plan $plan): View|RedirectResponse
    {
        abort_unless($plan->is_public, 404);
        $periods = collect(array_keys(Plan::PERIODS))->filter(fn (string $period) => $checkout->amount($plan, $period) !== null)->values();
        if ($periods->isEmpty()) {
            return redirect()->route('pricing');
        }
        // What a visitor chose before signing in, if this is the same plan.
        $draft = $request->session()->get('checkout_draft');
        $draft = is_array($draft) && ($draft['plan'] ?? null) === $plan->code ? $draft : [];
        $chosen = $request->query('period', $draft['period'] ?? null);
        $period = in_array($chosen, $periods->all(), true) ? $chosen : ($periods->contains('half_year') ? 'half_year' : $periods->first());

        // A code typed here, or kept from a partner's link (/p/CODE).
        $typed = $request->query('promo', $draft['promo'] ?? $request->session()->get('promo', $request->cookie('promo')));
        $promo = $promos->find($typed);
        $problem = $typed !== null && $typed !== '' ? ($promo ? $promos->problem($promo, $request->user(), $plan, $period) : 'unknown') : null;
        if ($problem !== null) {
            $promo = null;
        }

        $card = collect(PlanPresenter::cards(Plan::query()->where('is_public', true)->with('features')->orderBy('sort_order')->get()))
            ->first(fn (array $card) => $card['plan']->is($plan));

        // Noted for Admin → Billing → Abandoned checkouts: the plan and period it opens with are where it starts, not changes.
        $attempt = $tracker->opened($request, $plan, $period, $draft['method'] ?? null, isset($draft['account']) ? (string) $draft['account'] : null, $promo?->code);

        return view('billing.checkout', [
            'attempt' => $attempt,
            'plan' => $plan,
            'card' => $card,
            'periods' => $periods->mapWithKeys(fn (string $p) => [$p => $checkout->amount($plan, $p, $promo)])->all(),
            'before' => $periods->mapWithKeys(fn (string $p) => [$p => $checkout->saleAmount($plan, $p)])->all(),
            'monthly' => $checkout->saleAmount($plan, 'month'),
            'promo' => $promo,
            'promoTyped' => $promo ? $typed : null,
            'promoProblem' => $problem,
            'period' => $period,
            'available' => $methods->anyAvailable(),
            'methods' => $methods->forCheckout(),
            'accounts' => PaymentAccount::query()->active()->get()->groupBy('kind'),
            'reviewHours' => (int) $this->settings->get('payments.review_hours'),
            'cancelDays' => ['transfer' => (int) $this->settings->get('payments.transfer_days'), 'online' => (int) $this->settings->get('payments.bill_days')],
            'method' => $draft['method'] ?? null,
            'account' => $draft['account'] ?? null,
            'mobile' => $draft['mobile'] ?? $request->user()?->phone,
            'blocker' => $request->user() ? $guard->blocker($request->user(), $plan) : null,
            'change' => $request->user() ? $guard->change($request->user(), $plan) : null,
            // Renewing only for more uses: extra uses, where the current plan has them.
            'buysExtra' => $request->user() !== null && app(FeatureUsage::class)->buysExtra($request->user()),
        ]);
    }

    /**
     * A visitor's choices (period, how to pay, code, mobile) kept while they create an
     * account or sign in; both bring them back to this checkout to pay.
     */
    public function continueAsGuest(Request $request, CheckoutTracker $tracker, Plan $plan): RedirectResponse
    {
        abort_unless($plan->is_public, 404);
        $data = $request->validate([
            'period' => ['required', Rule::in(array_keys(Plan::PERIODS))],
            'method' => ['nullable', Rule::in(array_keys(PaymentMethods::METHODS))],
            'account' => ['nullable', 'integer'],
            'promo' => ['nullable', 'string', 'max:40'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'next' => ['required', Rule::in(['register', 'login'])],
        ]);

        $request->session()->put('checkout_draft', ['plan' => $plan->code] + collect($data)->only(['period', 'method', 'account', 'promo', 'mobile'])->filter()->all());
        $tracker->continued($request, $plan, $data['period'], $data['mobile'] ?? null);
        $request->session()->put('url.intended', route('billing.checkout', [$plan, 'period' => $data['period']]));

        return redirect()->route($data['next'])->with('checkout_notice', $plan->localized('name'));
    }

    /**
     * Starts the payment: online (Tuwaiq Pay, with the method chosen) or by transfer into the
     * account chosen. Refused while the member has an unpaid order or a plan bought for later
     * (PurchaseGuard), and only one at a time per member, so a double click or a second tab
     * never opens two orders. The price is always worked out here, never taken from the form.
     */
    /** Starts a paid plan's free trial from its card, when the member may (App\Billing\Trials). */
    public function startTrial(Request $request, Trials $trials, Plan $plan): RedirectResponse
    {
        if (! $trials->canStart($request->user(), $plan)) {
            return redirect()->route('pricing')->with('trial-status', 'unavailable');
        }

        $trials->start($request->user(), $plan);

        return redirect()->route('billing.index')->with('billing-status', 'trial-started');
    }

    public function pay(Request $request, Checkout $checkout, Promos $promos, PaymentMethods $methods, PurchaseGuard $guard, CheckoutTracker $tracker, Plan $plan): RedirectResponse
    {
        abort_unless($plan->is_public, 404);
        $data = $request->validate([
            'period' => ['required', Rule::in(array_keys(Plan::PERIODS))],
            ...$this->paymentRules(),
            'promo' => ['nullable', 'string', 'max:40'],
        ], ['accept.accepted' => __('billing.errors.accept')]);

        $mobile = Checkout::normalizeMobile($data['mobile']);
        if ($mobile === null) {
            return back()->withInput()->withErrors(['mobile' => __('billing.errors.mobile')]);
        }

        $user = $request->user();
        // Kept for the next checkout (Account settings shows it too).
        if (blank($user->phone)) {
            $user->forceFill(['phone' => $mobile])->save();
        }
        $lock = Cache::lock('checkout:'.$user->id, 15);
        if (! $lock->get()) {
            return back()->withInput()->with('billing-error', 'busy');
        }

        try {
            if ($blocker = $guard->blocker($user, $plan)) {
                return $this->blocked($blocker);
            }

            $promo = filled($data['promo'] ?? null) ? ($promos->find($data['promo']) ?? throw new CheckoutException('promo_unknown')) : null;
            [$only, $account] = $this->payWith($data, $methods, $checkout);
            $payment = $account
                ? $checkout->startTransfer($user, $plan, $data['period'], $account, $mobile, $promo)
                : $checkout->start($user, $plan, $data['period'], $mobile, promo: $promo, only: $only);
        } catch (CheckoutException $exception) {
            return back()->withInput()->with('billing-error', $exception->reason);
        } finally {
            $lock->release();
        }

        $request->session()->forget('checkout_draft');
        $tracker->paymentStarted($request, $plan, $payment);
        $this->paymentStarted($payment);

        return redirect()->route('billing.payment', $payment);
    }

    /**
     * Extra uses, priced like plans: for each feature the member's plan limits, what they
     * have used, when it starts again, and the packs on sale with the price per use and the
     * saving on buying uses one by one.
     */
    public function packs(Request $request, FeatureUsage $usage): View
    {
        $member = $request->user();
        $packs = $usage->packsFor($member)->groupBy('feature_code');
        // Every feature a paid plan limits, with or without packs on sale yet (none on the free plan).
        $limited = ! $usage->buysExtra($member) ? collect() : collect(FeatureCatalog::packable())->filter(fn (string $code) => $usage->limit($member, $code) !== null && app(Entitlements::class)->allows($member, $code))->values();

        return view('billing.packs', [
            'packs' => $packs,
            'unlimited' => $usage->unlimited($member),
            'usage' => $limited->mapWithKeys(fn (string $code) => [$code => [
                'used' => $usage->used($member, $code),
                'limit' => $usage->limit($member, $code),
                // Extra uses are kept until the paid plan ends.
                'resets' => UsageCredit::planEnd($member->id) ?: null,
            ]])->all(),
        ]);
    }

    /** One pack's link (from a usage item or a receipt): its checkout with it chosen. */
    public function pack(UsagePack $pack): RedirectResponse
    {
        return redirect()->route('billing.packs.checkout', ['packs' => [$pack->id]]);
    }

    /**
     * Buying the extra-use packs chosen on the Extra uses page (one or several, mixed across
     * features) in one payment: the checkout's design, with each pack, the totals, and what the
     * member has used of each feature.
     */
    public function packsCheckout(Request $request, PaymentMethods $methods, PurchaseGuard $guard, FeatureUsage $usage): View|RedirectResponse
    {
        $member = $request->user();
        $packs = $this->chosenPacks($request, $usage);
        if ($packs->isEmpty()) {
            return redirect()->route('packs.index')->with('billing-error', 'choose_pack');
        }

        return view('billing.pack', [
            'packs' => $packs,
            'available' => $methods->anyAvailable(),
            'methods' => $methods->forCheckout(),
            'accounts' => PaymentAccount::query()->active()->get()->groupBy('kind'),
            'reviewHours' => (int) $this->settings->get('payments.review_hours'),
            'cancelDays' => ['transfer' => (int) $this->settings->get('payments.transfer_days'), 'online' => (int) $this->settings->get('payments.bill_days')],
            'mobile' => $member->phone,
            'blocker' => $guard->blocker($member),
            'usage' => $packs->pluck('feature_code')->unique()->mapWithKeys(fn (string $code) => [$code => ['used' => $usage->used($member, $code), 'limit' => $usage->limit($member, $code)]])->all(),
            'resetsAt' => UsageCredit::planEnd($member->id) ?: null,
        ]);
    }

    /** Starts paying for the packs chosen, like pay() for a plan: one order at a time, the prices from the packs. */
    public function payPack(Request $request, Checkout $checkout, PaymentMethods $methods, PurchaseGuard $guard, FeatureUsage $usage): RedirectResponse
    {
        $user = $request->user();
        $packs = $this->chosenPacks($request, $usage);
        abort_if($packs->isEmpty(), 404);
        $data = $request->validate($this->paymentRules(), ['accept.accepted' => __('billing.errors.accept')]);

        $mobile = Checkout::normalizeMobile($data['mobile']);
        if ($mobile === null) {
            return back()->withInput()->withErrors(['mobile' => __('billing.errors.mobile')]);
        }

        $lock = Cache::lock('checkout:'.$user->id, 15);
        if (! $lock->get()) {
            return back()->withInput()->with('billing-error', 'busy');
        }

        try {
            if ($blocker = $guard->blocker($user)) {
                return $this->blocked($blocker);
            }

            [$only, $account] = $this->payWith($data, $methods, $checkout);
            $payment = $account
                ? $checkout->startPackTransfer($user, $packs, $account, $mobile)
                : $checkout->startPack($user, $packs, $mobile, $only);
        } catch (CheckoutException $exception) {
            return back()->withInput()->with('billing-error', $exception->reason);
        } finally {
            $lock->release();
        }

        $this->paymentStarted($payment);

        return redirect()->route('billing.payment', $payment);
    }

    /**
     * The packs chosen (`packs[]`), each once, all on sale to this member; none when any is not.
     *
     * @return Collection<int, UsagePack>
     */
    private function chosenPacks(Request $request, FeatureUsage $usage): Collection
    {
        $ids = collect((array) $request->input('packs', []))->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique()->take(20);
        $offered = $usage->packsFor($request->user())->keyBy('id');

        return $ids->isEmpty() || $ids->contains(fn (int $id) => ! $offered->has($id))
            ? collect()
            : $ids->map(fn (int $id) => $offered->get($id))->values();
    }

    /**
     * What a payment form sends besides what is bought.
     *
     * @return array<string, list<mixed>>
     */
    private function paymentRules(): array
    {
        return [
            // A method's code (bank_transfer, mada…); "online" offers every online method switched on.
            'method' => ['nullable', Rule::in(['online', ...array_keys(PaymentMethods::METHODS)])],
            'account' => ['nullable', 'integer'],
            'mobile' => ['required', 'string', 'max:20'],
            'accept' => ['accepted'],
        ];
    }

    /**
     * How the member chose to pay: online (every method switched on, or only the one chosen)
     * or by transfer into an active account of the right kind.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string|null, 1: PaymentAccount|null} the Tuwaiq Pay method code, or the account for a transfer
     *
     * @throws CheckoutException when that way to pay is off or no account was chosen
     */
    private function payWith(array $data, PaymentMethods $methods, Checkout $checkout): array
    {
        $method = (string) ($data['method'] ?? 'online');

        if ($method === 'online') {
            $anyOnline = collect($methods->enabledCodes())->contains(fn (string $code) => ! PaymentMethods::isTransfer($code));
            if (! $anyOnline || ! $checkout->available()) {
                throw new CheckoutException('unavailable');
            }

            return [null, null];
        }
        if (! $methods->available($method)) {
            throw new CheckoutException('unavailable');
        }
        if (PaymentMethods::isTransfer($method)) {
            return [null, PaymentAccount::query()->where('is_active', true)->where('kind', PaymentMethods::accountKind($method))
                ->findOr((int) ($data['account'] ?? 0), fn () => throw new CheckoutException('choose_account'))];
        }

        return [PaymentMethods::tuwaiqCode($method), null];
    }

    /**
     * The member cancels an order they have not paid. A transfer whose receipt is with staff
     * cannot be cancelled here (the money has left their account): the contact form handles it.
     */
    public function cancel(Request $request, Payment $payment): RedirectResponse
    {
        $this->own($request, $payment);
        abort_unless($payment->status === Payment::PENDING, 404);

        $payment->update(['status' => Payment::CANCELLED, 'failure_reason' => 'cancelled_by_member']);
        $this->audit->record('payments.cancelled', $payment, ['by' => 'member'], actor: $request->user());

        return redirect()->route('billing.index')->with('billing-status', 'cancelled');
    }

    /** Back to the order in the way (with how to cancel it), or to the plan bought for later. */
    private function blocked(array $blocker): RedirectResponse
    {
        return isset($blocker['payment'])
            ? redirect()->route('billing.payment', $blocker['payment'])->with('billing-error', 'pending_exists')
            : redirect()->route('billing.index')->with('billing-error', 'queued_plan');
    }

    public function payment(Request $request, PaymentSync $sync, Payment $payment): View
    {
        $this->own($request, $payment);
        if ($payment->isPending() && $this->due($payment)) {
            $sync->refresh($payment);
        }

        return view('billing.payment', [
            'payment' => $payment->load('plan', 'usagePack', 'subscription', 'paymentAccount'),
            'reviewHours' => (int) $this->settings->get('payments.review_hours'),
        ]);
    }

    /** For the payment page's check every few seconds; asks Tuwaiq Pay at most every 10 seconds. */
    public function status(Request $request, PaymentSync $sync, Payment $payment): JsonResponse
    {
        $this->own($request, $payment);
        if ($payment->isPending() && $this->due($payment)) {
            $payment = $sync->refresh($payment);
        }

        return response()->json(['status' => $payment->status]);
    }

    public function receipt(Request $request, Payment $payment): View
    {
        $this->own($request, $payment);
        abort_unless(in_array($payment->status, [Payment::PAID, Payment::REFUNDED], true), 404);

        return view('billing.receipt', ['payment' => $payment->load('plan', 'usagePack', 'subscription')]);
    }

    /** A change made on the checkout page, for Admin → Billing → Abandoned checkouts (sent in the background). */
    public function checkoutActivity(Request $request, CheckoutTracker $tracker): Response
    {
        $data = $request->validate([
            'attempt' => ['required', 'string', 'size:32'],
            'type' => ['required', Rule::in(CheckoutAttempt::EVENTS)],
            'value' => ['nullable', 'string', 'max:40'],
        ]);
        $tracker->changed($request, $data['attempt'], $data['type'], (string) ($data['value'] ?? ''));

        return response()->noContent();
    }

    /** A paid payment's invoice as a PDF, in Arabic or English (?in=), shown or saved (?download=1). */
    public function invoice(Request $request, Payment $payment, InvoicePdf $invoices): Response
    {
        $this->own($request, $payment);
        abort_unless($payment->hasInvoice(), 404);

        return $invoices->response($payment, InvoicePdf::locale($request), $request->boolean('download'));
    }

    public function autoRenew(Request $request, Renewals $renewals): RedirectResponse
    {
        $data = $request->validate(['auto_renew' => ['required', 'boolean']]);
        if (! $renewals->recurringEnabled()) {
            return back()->with('billing-error', 'recurring_unavailable');
        }
        Subscription::query()->current()->where('user_id', $request->user()->id)->whereIn('source', Payment::ONLINE)
            ->update(['auto_renew' => (bool) $data['auto_renew']]);

        return back()->with('status', 'auto-renew-saved');
    }

    /**
     * The receipt of a bank transfer or wallet payment: kept privately for staff, who confirm
     * it within the hours set (Admin → Billing → Payment accounts); the plan starts then.
     */
    public function transferReceipt(Request $request, Payment $payment): RedirectResponse
    {
        $this->own($request, $payment);
        abort_unless($payment->isTransfer() && in_array($payment->status, [Payment::PENDING, Payment::REVIEW], true), 404);
        $file = $request->validate(['receipt' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,pdf', 'max:5120']])['receipt'];

        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $path = 'payment-receipts/'.$payment->user_id.'/'.Str::random(24).'.'.$extension;
        UploadStorage::disk()->put($path, $file->getContent());
        if ($payment->receipt_path) {
            UploadStorage::disk()->delete($payment->receipt_path);
        }
        $payment->update(['receipt_path' => $path, 'receipt_type' => $file->getMimeType(), 'receipt_uploaded_at' => now(), 'status' => Payment::REVIEW]);

        $this->audit->record('payments.receipt_uploaded', $payment, actor: $request->user());
        StaffAlerts::send('staff_payment_receipt', ['name' => $request->user()->name, 'amount' => $payment->formattedAmount(), 'reference' => $payment->reference()], route('admin.payments.show', $payment));

        return redirect()->route('billing.payment', $payment)->with('billing-status', 'receipt-received');
    }

    /** Staff hear of a payment started: who, what, how much and how. */
    private function paymentStarted(Payment $payment): void
    {
        StaffAlerts::send('staff_payment_started', [
            'name' => (string) $payment->customer_name,
            'item' => $payment->itemLabel(),
            'amount' => $payment->formattedAmount(),
            'method' => $payment->isTransfer() ? (string) $payment->paymentAccount?->name() : (string) $payment->payment_method,
        ], route('admin.payments.show', $payment), except: $payment->user);
    }

    private function own(Request $request, Payment $payment): void
    {
        abort_unless($payment->user_id === $request->user()->id, 404);
    }

    private function due(Payment $payment): bool
    {
        return $payment->last_checked_at === null || $payment->last_checked_at->lte(now()->subSeconds(10));
    }
}
