<?php

namespace App\Billing\Instalments;

use App\Billing\Money;
use App\Branding\Branding;
use App\Models\InstalmentPayment;
use App\Models\PropertyRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Properties\PropertyRequests;
use App\Support\RealEstateCatalog;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Requests and owner listings paid with Tabby or Tamara: the session that sends the visitor to the
 * provider's page, the payment brought up to date from the provider's API (the only source
 * trusted: the return page, the webhook and the scheduled check all just ask for a refresh), and
 * refunds sent back through it.
 *
 * Paid means captured: only captured payments are paid out to the office. Work on one request is
 * done one at a time, so two sessions paid together never settle it twice: the second is released.
 */
class InstalmentPayments
{
    public function __construct(
        private readonly TabbyClient $tabby,
        private readonly TamaraClient $tamara,
        private readonly InstalmentTesting $testing,
        private readonly PropertyRequests $requests,
        private readonly AuditLogger $audit,
        private readonly Branding $branding,
    ) {}

    /** The provider takes payments now (with test keys on the live site: only through the testing link). */
    public function available(string $provider): bool
    {
        $currency = $this->currency();

        return match ($provider) {
            'tabby' => $this->tabby->enabled() && in_array($currency, ['SAR', 'AED'], true) && (! $this->tabby->testMode() || $this->testing->open()),
            'tamara' => $this->tamara->enabled() && in_array($currency, ['SAR', 'AED', 'BHD', 'KWD', 'OMR'], true) && (! $this->tamara->testMode() || $this->testing->open()),
            default => false,
        };
    }

    /** @return list<string> */
    public function providers(): array
    {
        return array_values(array_filter(InstalmentPayment::PROVIDERS, $this->available(...)));
    }

    /**
     * The providers to offer for a request, and the reasons of those that would turn it down
     * (asked once the visitor's email is known).
     *
     * @return array{offered: list<string>, declined: list<string>}
     */
    public function options(PropertyRequest $request): array
    {
        $options = ['offered' => [], 'declined' => []];
        if ($request->payment_status !== 'pending') {
            return $options;
        }
        foreach ($this->providers() as $provider) {
            $reason = $request->email ? $this->rejection($provider, (float) $request->payment_amount, $request->email, $request->phone) : null;
            if ($reason === null) {
                $options['offered'][] = $provider;
            } else {
                $options['declined'][] = self::declinedText($provider, $reason);
            }
        }

        return $options;
    }

    /** What the visitor reads when the provider turns the payment down: Tabby's approved words for its reason. */
    public static function declinedText(string $provider, ?string $reason): string
    {
        $reason = in_array($reason, ['order_amount_too_high', 'order_amount_too_low'], true) ? $reason : 'not_available';

        return $provider === 'tabby'
            ? __('requests.instalments.tabby.'.$reason)
            : __('requests.instalments.declined', ['provider' => __('requests.instalments.providers.'.$provider)]);
    }

    /**
     * A new session for the request: the provider's page to send the visitor to. A session lives
     * only minutes, so every try gets its own; earlier ones are checked first, then put aside.
     *
     * @throws InstalmentException when the provider turns it down or can't be reached, or it needs no payment
     */
    public function start(PropertyRequest $request, string $provider): string
    {
        $this->refreshOpen($request);
        if ($request->refresh()->payment_status !== 'pending') {
            throw new InstalmentException($provider, 'already_paid');
        }
        $this->tries($request)->where('status', InstalmentPayment::PENDING)->update(['status' => InstalmentPayment::CANCELLED]);

        $payment = InstalmentPayment::query()->create([
            'property_request_id' => $request->id,
            'provider' => $provider,
            'status' => InstalmentPayment::PENDING,
            'amount' => $request->payment_amount,
            'currency' => $this->currency(),
            'reference' => $request->reference().'-'.Str::lower(Str::random(8)),
            'token' => Str::random(40),
            'is_test' => ($provider === 'tabby' ? $this->tabby : $this->tamara)->testMode(),
        ]);

        try {
            $url = $provider === 'tabby' ? $this->startTabby($request, $payment) : $this->startTamara($request, $payment);
        } catch (InstalmentException $exception) {
            $payment->update(['status' => InstalmentPayment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $request, ['reason' => $exception->reason, 'provider' => $provider, 'reference' => $payment->reference], result: 'failure');

            throw $exception;
        }
        $this->audit->record('payments.bill_created', $request, ['provider' => $provider, 'reference' => $payment->reference, 'amount' => (string) $payment->amount]);

        return $url;
    }

    /** Asks the provider about every try that could still be paid. */
    public function refreshOpen(PropertyRequest $request): void
    {
        $this->tries($request)->get()->filter->isOpen()->each(fn (InstalmentPayment $payment) => $this->refresh($payment));
    }

    /** Asks the provider about the payment and applies what it says (paid only once captured). */
    public function refresh(InstalmentPayment $payment): InstalmentPayment
    {
        try {
            // The return page and the webhook often come together: one at a time, so nothing is captured twice.
            return $this->oneAtATime($payment->property_request_id, fn (): InstalmentPayment => $this->apply($payment->refresh()));
        } catch (LockTimeoutException) {
            return $payment->refresh();
        }
    }

    /**
     * Sends money back through the provider and records it on the request.
     *
     * @throws InstalmentException when the provider refuses, or less is left to refund
     */
    public function refund(PropertyRequest $request, InstalmentPayment $payment, float $amount, string $note): void
    {
        try {
            $this->oneAtATime($request->id, function () use ($request, $payment, $amount, $note): void {
                $request->refresh();
                if ($amount > $request->refundable() + 0.001) {
                    throw new InstalmentException($payment->provider, 'refund_declined');
                }
                // The same refund asked twice (a retry) is made once: the key is what was refunded before it.
                $reference = 'refund-'.$payment->reference.'-'.(int) round((float) $request->refunded_amount * 100);
                $note = $note !== '' ? $note : 'Refund '.$request->reference();
                $payment->provider === 'tabby'
                    ? $this->tabby->refund((string) $payment->transaction_id, $this->money($amount), $reference, $note)
                    : $this->tamara->refund((string) $payment->transaction_id, $this->total($amount, $payment->currency), $note, $reference);
                $request->forceFill(['refunded_amount' => round((float) $request->refunded_amount + $amount, 2), 'refunded_at' => now()])->save();
            });
        } catch (LockTimeoutException) {
            throw new InstalmentException($payment->provider, 'conflict');
        }
        $this->audit->record('payments.refund_sent', $request, ['provider' => $payment->provider, 'amount' => $this->money($amount), 'reference' => $payment->reference]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function oneAtATime(?int $requestId, Closure $work): mixed
    {
        return Cache::lock('instalments:request:'.($requestId ?? 'none'), 90)->block(8, $work);
    }

    /** Null when the provider would take the payment, else its reason; kept a few minutes. */
    private function rejection(string $provider, float $amount, string $email, string $phone): ?string
    {
        $mode = $provider === 'tabby' ? $this->tabby->merchantCode().($this->tabby->testMode() ? ':test' : ':live') : $this->tamara->environment();
        $key = 'instalments:eligible:'.hash('sha256', implode('|', [$provider, $mode, $this->money($amount), $this->currency(), mb_strtolower($email), $phone]));

        return Cache::remember($key, now()->addMinutes(5), fn (): array => [
            'reason' => $provider === 'tabby'
                ? $this->tabby->rejection($this->money($amount), $this->currency(), $email, $phone)
                : ($this->tamara->eligible($amount, $this->currency(), $email, $phone) ? null : 'not_available'),
        ])['reason'];
    }

    private function apply(InstalmentPayment $payment): InstalmentPayment
    {
        if (! $payment->isOpen()) {
            return $payment;
        }
        try {
            $outcome = $payment->provider === 'tabby' ? $this->readTabby($payment) : $this->readTamara($payment);
        } catch (InstalmentException) {
            // Asked again at the next check; the webhook or the return page may come first.
            $payment->update(['last_checked_at' => now()]);

            return $payment;
        }
        $payment->last_checked_at = now();
        if ($outcome === InstalmentPayment::PAID) {
            $this->settle($payment);

            return $payment;
        }
        // One put aside for a newer try stays so, unless it was paid after all.
        if ($payment->status === InstalmentPayment::PENDING) {
            $payment->status = $outcome;
        }
        $payment->save();

        return $payment;
    }

    /** The money is taken: the request is paid, or, when it needed no payment any more, staff are told to give it back. */
    private function settle(InstalmentPayment $payment): void
    {
        $settled = DB::transaction(function () use ($payment): bool {
            $request = PropertyRequest::query()->lockForUpdate()->find($payment->property_request_id);
            $needed = $request?->payment_status === 'pending';
            $payment->fill(['status' => $needed ? InstalmentPayment::PAID : InstalmentPayment::DUPLICATE])->save();
            if ($needed) {
                $request->update(['payment_status' => 'paid', 'paid_amount' => $payment->amount, 'payment_reference' => $payment->transaction_id, 'paid_at' => now()]);
            }

            return $needed;
        });

        $request = PropertyRequest::query()->find($payment->property_request_id);
        if ($settled) {
            $this->requests->paidByInstalments($request, $payment);

            return;
        }
        Log::error('payments.instalment_duplicate', ['payment' => $payment->id, 'provider' => $payment->provider]);
        $this->note($payment, 'instalment_duplicate');
        if ($request) {
            $this->requests->alertPaid($request, $payment);
        }
    }

    private function startTabby(PropertyRequest $request, InstalmentPayment $payment): string
    {
        $amount = $this->money((float) $payment->amount);
        $earlier = $this->paidRequests($request)->latest('paid_at')->limit(10)->get();
        $session = $this->tabby->createSession([
            'amount' => $amount,
            'currency' => $payment->currency,
            'description' => $this->description($request),
            'buyer' => ['name' => $request->name, 'email' => $request->email, 'phone' => $request->phone],
            'shipping_address' => ['city' => $this->city($request), 'address' => 'N/A', 'zip' => '00000'],
            'order' => [
                'reference_id' => $payment->reference,
                'items' => [[
                    'reference_id' => $request->reference(), 'title' => mb_substr($request->kindLabel(), 0, 255), 'quantity' => 1,
                    'unit_price' => $amount, 'discount_amount' => '0.00', 'category' => 'Real estate services',
                ]],
                'tax_amount' => '0.00', 'shipping_amount' => '0.00', 'discount_amount' => '0.00',
            ],
            'buyer_history' => [
                'registered_since' => ($request->user?->created_at ?? $request->created_at)->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'loyalty_level' => $this->paidRequests($request)->count(),
            ],
            'order_history' => $earlier->map(fn (PropertyRequest $paid) => [
                'purchased_at' => $paid->paid_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'amount' => $this->money((float) $paid->paid_amount),
                'status' => $paid->payment_status === 'refunded' ? 'refunded' : 'complete',
                'buyer' => ['name' => $paid->name, 'email' => $paid->email, 'phone' => $paid->phone],
            ])->values()->all(),
            'meta' => ['order_id' => $payment->reference, 'customer' => $request->user_id !== null ? (string) $request->user_id : null],
        ], app()->getLocale(), $this->returnUrls($payment));

        if ($session['status'] !== 'created' || blank($session['web_url']) || blank($session['payment_id'])) {
            throw new InstalmentException('tabby', 'rejected', null, $session['rejection_reason']);
        }
        $payment->update(['transaction_id' => $session['payment_id'], 'provider_status' => 'CREATED']);

        return (string) $session['web_url'];
    }

    private function startTamara(PropertyRequest $request, InstalmentPayment $payment): string
    {
        $names = preg_split('/\s+/u', trim($request->name)) ?: [];
        $first = ($names[0] ?? '') ?: 'NA';
        $last = trim(implode(' ', array_slice($names, 1))) ?: $first;
        $total = $this->total((float) $payment->amount, $payment->currency);
        $none = $this->total(0, $payment->currency);
        $paid = $this->paidRequests($request)->orderBy('paid_at')->get(['paid_at']);
        $country = ['SAR' => 'SA', 'AED' => 'AE', 'BHD' => 'BH', 'KWD' => 'KW', 'OMR' => 'OM'][$payment->currency] ?? 'SA';

        $created = $this->tamara->createCheckout([
            'order_reference_id' => $payment->reference,
            'order_number' => $request->reference(),
            'total_amount' => $total,
            'description' => $this->description($request),
            'country_code' => $country,
            'locale' => app()->getLocale() === 'ar' ? 'ar_SA' : 'en_US',
            'items' => [[
                'reference_id' => $request->reference(), 'type' => 'Digital', 'name' => mb_substr($request->kindLabel(), 0, 255), 'sku' => mb_substr($request->kind, 0, 128),
                'quantity' => 1, 'unit_price' => $total, 'total_amount' => $total,
            ]],
            'consumer' => ['first_name' => $first, 'last_name' => $last, 'phone_number' => $request->phone, 'email' => $request->email],
            'shipping_address' => ['first_name' => $first, 'last_name' => $last, 'line1' => 'N/A', 'city' => $this->city($request), 'country_code' => $country, 'phone_number' => $request->phone],
            'tax_amount' => $none,
            'shipping_amount' => $none,
            'merchant_url' => $this->returnUrls($payment),
            'platform' => mb_substr((string) $this->branding->name(), 0, 100),
            'is_mobile' => preg_match('/Mobi|Android|iPhone|iPad/i', (string) request()->userAgent()) === 1,
            'risk_assessment' => [
                'is_premium_customer' => false,
                'account_creation_date' => ($request->user?->created_at ?? $request->created_at)->format('d-m-Y'),
                'total_order_count' => $paid->count(),
                'date_first_paid' => $paid->first()?->paid_at?->format('d-m-Y'),
                'date_last_paid' => $paid->last()?->paid_at?->format('d-m-Y'),
            ],
        ]);
        $payment->update(['transaction_id' => $created['order_id'], 'provider_status' => 'new']);

        return $created['checkout_url'];
    }

    /** Tabby's payment as it stands now, captured when authorized; returns our status. */
    private function readTabby(InstalmentPayment $payment): string
    {
        $id = (string) $payment->transaction_id;
        $data = $this->tabby->payment($id);
        $payment->provider_status = strtoupper((string) $data['status']);
        if (! in_array($payment->provider_status, ['AUTHORIZED', 'CLOSED'], true)) {
            return match ($payment->provider_status) {
                'REJECTED' => InstalmentPayment::FAILED,
                'EXPIRED' => InstalmentPayment::EXPIRED,
                default => InstalmentPayment::PENDING,
            };
        }
        if ($this->mismatched($payment, (string) data_get($data, 'order.reference_id'), (float) ($data['amount'] ?? -1), (string) ($data['currency'] ?? ''))) {
            return InstalmentPayment::FAILED;
        }
        if ((array) ($data['captures'] ?? []) !== []) {
            return InstalmentPayment::PAID;
        }
        if ($payment->provider_status === 'CLOSED') {
            // Closed without a capture: cancelled on Tabby's side.
            return InstalmentPayment::CANCELLED;
        }
        if (! $this->stillNeeded($payment)) {
            $this->tabby->close($id);

            return $this->released($payment, 'CLOSED');
        }
        $this->tabby->capture($id, $this->money((float) $payment->amount), 'capture-'.$payment->reference);
        $payment->provider_status = 'CLOSED';

        return InstalmentPayment::PAID;
    }

    /** Tamara's order as it stands now: an approved one is authorised, an authorised one captured; returns our status. */
    private function readTamara(InstalmentPayment $payment): string
    {
        $id = (string) $payment->transaction_id;
        $data = $this->tamara->order($id);
        $status = strtolower((string) $data['status']);
        $total = $this->total((float) $payment->amount, $payment->currency);
        $payment->provider_status = $status;
        if (in_array($status, ['approved', 'authorised', 'fully_captured'], true)
            && $this->mismatched($payment, (string) ($data['order_reference_id'] ?? ''), (float) data_get($data, 'total_amount.amount', -1), (string) data_get($data, 'total_amount.currency', ''))) {
            return InstalmentPayment::FAILED;
        }
        if ($status === 'approved') {
            $status = strtolower((string) $this->tamara->authorise($id)['status']);
        }
        if ($status === 'authorised') {
            if (! $this->stillNeeded($payment)) {
                $this->tamara->cancel($id, $total);

                return $this->released($payment, 'canceled');
            }
            $status = strtolower((string) $this->tamara->capture($id, $total, 'N/A')['status']);
        }
        $payment->provider_status = $status;

        return match ($status) {
            'fully_captured' => InstalmentPayment::PAID,
            'declined' => InstalmentPayment::FAILED,
            'expired' => InstalmentPayment::EXPIRED,
            'canceled' => InstalmentPayment::CANCELLED,
            default => InstalmentPayment::PENDING,
        };
    }

    /** The request still waits for a payment: not paid another way, waived or deleted meanwhile. */
    private function stillNeeded(InstalmentPayment $payment): bool
    {
        return PropertyRequest::query()->whereKey($payment->property_request_id)->where('payment_status', 'pending')->exists();
    }

    /** An approved payment nobody needs is let go, not taken. */
    private function released(InstalmentPayment $payment, string $providerStatus): string
    {
        $payment->provider_status = $providerStatus;
        $this->audit->record('payments.duplicate_released', $payment->propertyRequest, ['provider' => $payment->provider, 'reference' => $payment->reference]);
        $this->note($payment, 'instalment_released');

        return InstalmentPayment::CANCELLED;
    }

    /** The provider's reference, amount or currency differs from ours: not accepted, and recorded. */
    private function mismatched(InstalmentPayment $payment, string $reference, float $amount, string $currency): bool
    {
        $field = match (true) {
            $reference !== $payment->reference => 'reference',
            abs($amount - (float) $payment->amount) > 0.009 => 'amount',
            strtoupper($currency) !== strtoupper($payment->currency) => 'currency',
            default => null,
        };
        if ($field === null) {
            return false;
        }
        Log::error('payments.mismatch', ['instalment_payment' => $payment->id, 'field' => $field, 'provider' => $payment->provider]);
        $payment->fill(['status' => InstalmentPayment::FAILED, 'failure_reason' => 'mismatch_'.$field]);
        $this->audit->record('payments.mismatch', $payment->propertyRequest, ['field' => $field, 'provider' => $payment->provider, 'reference' => $payment->reference], result: 'failure');

        return true;
    }

    /** A line in the request's history that only staff see. */
    private function note(InstalmentPayment $payment, string $action): void
    {
        $payment->propertyRequest?->record('instalment_note', [
            'action' => $action, 'provider' => $payment->provider, 'reference' => $payment->transaction_id,
            'amount' => Money::text((float) $payment->amount, $payment->currency),
        ]);
    }

    /** @return array{success: string, cancel: string, failure: string} */
    private function returnUrls(InstalmentPayment $payment): array
    {
        $url = fn (string $result): string => route('requests.instalments.back', ['token' => $payment->token, 'result' => $result]);

        return ['success' => $url('success'), 'cancel' => $url('cancel'), 'failure' => $url('failure')];
    }

    /** @return Builder<InstalmentPayment> */
    private function tries(PropertyRequest $request): Builder
    {
        return InstalmentPayment::query()->where('property_request_id', $request->id);
    }

    /**
     * The visitor's earlier paid requests (by email), for the provider's risk check.
     *
     * @return Builder<PropertyRequest>
     */
    private function paidRequests(PropertyRequest $request): Builder
    {
        return PropertyRequest::query()->whereKeyNot($request->id)->where('email', $request->email)->whereNotNull('paid_at')->whereIn('payment_status', ['paid', 'partly_refunded', 'refunded']);
    }

    private function description(PropertyRequest $request): string
    {
        return mb_substr($request->reference().' '.$request->kindLabel(), 0, 255);
    }

    private function city(PropertyRequest $request): string
    {
        $city = $request->detail('city') ?? $request->property?->city;

        return $city ? app(RealEstateCatalog::class)->cityName($city) : 'N/A';
    }

    private function currency(): string
    {
        return (string) config('saas.currency', 'SAR');
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /** @return array{amount: float, currency: string} */
    private function total(float $amount, string $currency): array
    {
        return ['amount' => round($amount, 2), 'currency' => $currency];
    }
}
