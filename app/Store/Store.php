<?php

namespace App\Store;

use App\Billing\Payments\Checkout;
use App\Billing\PlanPresenter;
use App\Settings\SettingsService;
use App\Store\Orders\InstalmentPayments;

/**
 * The store's settings in one place (Store → Settings): whether it is open, its currency,
 * tax, and which ways of paying an order can be offered now.
 */
class Store
{
    public function __construct(private readonly SettingsService $settings, private readonly Checkout $checkout) {}

    /** The shop is open: its pages and the menu link show. */
    public function enabled(): bool
    {
        return (bool) $this->settings->get('store.enabled');
    }

    /** Products are shown with their prices but cannot be ordered (a catalog). */
    public function catalogOnly(): bool
    {
        return (bool) $this->settings->get('store.catalog_only');
    }

    public function currency(): string
    {
        return (string) config('saas.currency', 'SAR');
    }

    public function money(float|string|null $amount): string
    {
        return PlanPresenter::amount((float) $amount, $this->currency());
    }

    public function taxPercent(): float
    {
        return (float) $this->settings->get('store.tax_percent');
    }

    public function pricesIncludeTax(): bool
    {
        return (bool) $this->settings->get('store.prices_include_tax');
    }

    public function get(string $key): mixed
    {
        return $this->settings->get('store.'.$key);
    }

    /**
     * The ways to pay that are switched on and set up: online (the payment provider of
     * Integrations), bank transfer or wallet (an account listed under Billing → Payment
     * accounts) and cash on delivery (only for orders that are shipped, with a method that
     * allows it, under the store's limit).
     *
     * @return list<string>
     */
    public function paymentMethods(bool $shipped = true, bool $codAllowed = true, float $total = 0): array
    {
        $codMax = (int) $this->settings->get('store.cod_max');

        $instalments = app(InstalmentPayments::class);

        return array_values(array_filter([
            $this->settings->get('store.pay_online') && $this->checkout->available() ? 'online' : null,
            $this->settings->get('store.pay_tabby') && $instalments->available('tabby', $this->currency()) ? 'tabby' : null,
            $this->settings->get('store.pay_tamara') && $instalments->available('tamara', $this->currency()) ? 'tamara' : null,
            $this->settings->get('store.pay_transfer') && $this->checkout->transferAvailable() ? 'transfer' : null,
            $this->settings->get('store.pay_cod') && $shipped && $codAllowed && ($codMax === 0 || $total <= $codMax) ? 'cod' : null,
        ]));
    }
}
