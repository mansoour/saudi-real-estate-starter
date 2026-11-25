<?php

namespace App\Models;

use App\Billing\FeatureCatalog;
use App\Billing\PlanPresenter;
use Database\Factories\UsagePackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Extra uses of one limited feature (Admin → Billing → Extra uses), e.g. 100 more AI
 * applications. Its price is worked out like a plan's: the uses times the feature's price per
 * use (Feature::extra_use_price), less the pack's discount; it is kept on the pack and worked
 * out again whenever either changes. Members buy one whenever they like, paid like a plan; the
 * uses add to their allowance for the current period (the plan period, or the plan month for
 * monthly features) and end with it. Its name comes from the feature and the amount.
 */
#[Fillable(['feature_code', 'amount', 'discount_percent', 'price', 'currency', 'is_active', 'sort_order'])]
class UsagePack extends Model
{
    /** @use HasFactory<UsagePackFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'discount_percent' => 'integer', 'price' => 'decimal:2', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** The price for $amount uses at $perUse each, less $discount percent. */
    public static function priceFor(int $amount, float $perUse, int $discount): float
    {
        return round($amount * $perUse * (100 - $discount) / 100, 2);
    }

    /** What the uses cost one by one, before the pack's discount. */
    public function fullPrice(): float
    {
        return round((float) $this->price * 100 / max(1, 100 - $this->discount_percent), 2);
    }

    /** "SAR 2.90" per use, in the current locale. */
    public function formattedPerUse(): string
    {
        return PlanPresenter::amount(round((float) $this->price / max(1, $this->amount), 2), $this->currency);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * On sale, in their order.
     *
     * @param  Builder<UsagePack>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->whereIn('feature_code', FeatureCatalog::packable())->orderBy('sort_order')->orderBy('price');
    }

    /** "100 extra AI questions". */
    public function label(?string $locale = null): string
    {
        return trans_choice('billing.packs.items.'.$this->feature_code, $this->amount, ['count' => number_format($this->amount)], $locale);
    }

    /** The price in the current locale, e.g. "SAR 29". */
    public function formattedPrice(): string
    {
        return PlanPresenter::amount((float) $this->price, $this->currency);
    }
}
