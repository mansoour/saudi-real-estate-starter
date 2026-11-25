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
 * An account members can pay into by hand (Admin → Billing → Payment accounts): a bank
 * account for a transfer, or a mobile wallet (STC Pay, urpay, Barq…). A member who pays this
 * way uploads the receipt, and staff confirm it before the plan starts.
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

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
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

    /** A wallet's logo (its official app icon), when there is one; banks show an icon instead. */
    public function logoUrl(): ?string
    {
        return $this->kind === 'wallet' && is_file(public_path('images/wallets/'.$this->provider.'.webp'))
            ? asset('images/wallets/'.$this->provider.'.webp')
            : null;
    }

    /** The bank's or wallet's name, e.g. "Al Rajhi Bank" or "STC Pay". */
    public function name(): string
    {
        return $this->provider === self::OTHER ? (string) $this->label : __('partners.methods.'.$this->provider);
    }
}
