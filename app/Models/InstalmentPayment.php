<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One try at paying a request with Tabby or Tamara (App\Billing\Instalments\InstalmentPayments).
 * "paid" is the one that settled the request; "duplicate" was taken by the provider although the
 * request needed no payment any more, so staff must give it back.
 */
#[Fillable(['property_request_id', 'provider', 'status', 'amount', 'currency', 'reference', 'token', 'transaction_id', 'provider_status', 'failure_reason', 'is_test', 'last_checked_at'])]
class InstalmentPayment extends Model
{
    public const PROVIDERS = ['tabby', 'tamara'];

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    /** Put aside for a newer try, or released at the provider. */
    public const CANCELLED = 'cancelled';

    public const DUPLICATE = 'duplicate';

    /** The provider's own statuses after which nothing more happens. */
    public const FINAL_AT_PROVIDER = ['CLOSED', 'REJECTED', 'EXPIRED', 'declined', 'expired', 'canceled', 'fully_captured'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_test' => 'boolean', 'last_checked_at' => 'datetime'];
    }

    /** @return BelongsTo<PropertyRequest, $this> */
    public function propertyRequest(): BelongsTo
    {
        return $this->belongsTo(PropertyRequest::class);
    }

    /** Worth asking the provider about: waiting, or put aside while its page could still be paid. */
    public function isOpen(): bool
    {
        return filled($this->transaction_id) && ($this->status === self::PENDING
            || ($this->status === self::CANCELLED && ! in_array($this->provider_status, self::FINAL_AT_PROVIDER, true)));
    }

    /** "Tabby" or "Tamara" in the current language, marked when no money was taken. */
    public function providerName(): string
    {
        $name = __('requests.instalments.providers.'.$this->provider);

        return $this->is_test ? __('requests.instalments.test_name', ['provider' => $name]) : $name;
    }
}
