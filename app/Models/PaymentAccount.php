<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Database\Factories\PaymentAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An account visitors pay into by hand (Admin > Payments > Payment accounts): a bank account for
 * a transfer, or a mobile wallet (STC Pay, urpay, Barq…). A visitor paying for a request this way
 * uploads the receipt, and staff confirm it on the request.
 */
#[Fillable(['kind', 'provider', 'label', 'account_name', 'iban', 'account_number', 'phone', 'note', 'is_active', 'sort_order'])]
class PaymentAccount extends Model
{
    /** @use HasFactory<PaymentAccountFactory> */
    use HasFactory, HasLocalizedFields;

    public const KINDS = ['bank', 'wallet'];

    /** A provider not in the lists below: its name is the account's own label. */
    public const OTHER = 'other';

    public const LOCALIZED = ['note'];

    protected function casts(): array
    {
        return ['note' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** The requests visitors paid into this account. @return HasMany<PropertyRequest, $this> */
    public function propertyRequests(): HasMany
    {
        return $this->hasMany(PropertyRequest::class);
    }

    /**
     * Shown at checkout, in their order.
     *
     * @param  Builder<PaymentAccount>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** The bank or wallet codes a kind offers (shared with the partner program's payout methods). */
    public static function providers(string $kind): array
    {
        return [...($kind === 'bank' ? Partner::BANKS : Partner::WALLETS), self::OTHER];
    }

    /** The wallet's (its app icon, images/wallets) or the bank's (images/banks) logo, when there is one; others show an icon. */
    public function logoUrl(): ?string
    {
        $file = $this->kind === 'wallet' ? 'images/wallets/'.$this->provider.'.webp' : 'images/banks/'.$this->provider.'.svg';

        return is_file(public_path($file)) ? asset($file) : null;
    }

    /** The bank's or wallet's name, e.g. "Al Rajhi Bank" or "STC Pay". */
    public function name(): string
    {
        return $this->provider === self::OTHER ? (string) $this->label : __('partners.methods.'.$this->provider);
    }
}
