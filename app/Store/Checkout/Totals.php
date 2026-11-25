<?php

namespace App\Store\Checkout;

use App\Models\Coupon;
use App\Models\ShippingMethod;
use App\Store\Cart\CartLine;
use App\Store\Coupons;
use App\Store\Store;
use Illuminate\Support\Collection;

/**
 * Works out an order's amounts from its lines: the subtotal, the coupon's discount (shared
 * across the lines it applies to), shipping (free with a free-shipping coupon), the cash on
 * delivery fee and tax. With prices that include tax, the tax is the part of the total that
 * is tax; otherwise it is added on top. Digital items, shipping and the fee are taxed like
 * the rest when the store's settings say so.
 */
class Totals
{
    public function __construct(private readonly Store $store, private readonly Coupons $coupons) {}

    /**
     * @param  Collection<int, CartLine>  $lines
     * @return array{subtotal: float, discount: float, shipping: float, cod_fee: float, tax: float, tax_percent: float, prices_include_tax: bool,
     *               total: float, weight: int, requires_shipping: bool, has_digital: bool, free_shipping: bool, line_discounts: array<int, float>}
     */
    public function calculate(Collection $lines, ?Coupon $coupon = null, ?ShippingMethod $method = null, bool $cashOnDelivery = false): array
    {
        $subtotal = round((float) $lines->sum(fn (CartLine $line) => $line->total()), 2);
        $discount = $coupon ? $this->coupons->discount($coupon, $lines) : 0.0;
        $lineDiscounts = $this->share($lines, $coupon, $discount);
        $requiresShipping = $lines->contains(fn (CartLine $line) => $line->product->isPhysical());
        $weight = (int) $lines->filter(fn (CartLine $line) => $line->product->isPhysical())->sum(fn (CartLine $line) => $line->weight());
        $freeShipping = $coupon?->type === 'free_shipping';

        $shipping = $requiresShipping && $method !== null && ! $freeShipping ? $method->cost($weight, $subtotal - $discount) : 0.0;
        $codFee = $cashOnDelivery && $method !== null ? round((float) $method->cod_fee, 2) : 0.0;

        $percent = $this->store->taxPercent();
        $included = $this->store->pricesIncludeTax();
        $taxable = (float) $lines->filter(fn (CartLine $line) => $line->product->is_taxable)
            ->sum(fn (CartLine $line) => $line->total() - ($lineDiscounts[$line->item->id] ?? 0));
        if ($this->store->get('tax_shipping')) {
            $taxable += $shipping + $codFee;
        }
        $tax = $percent <= 0 ? 0.0 : round($included ? $taxable * $percent / (100 + $percent) : $taxable * $percent / 100, 2);
        $total = round($subtotal - $discount + $shipping + $codFee + ($included ? 0 : $tax), 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping' => $shipping,
            'cod_fee' => $codFee,
            'tax' => $tax,
            'tax_percent' => $percent,
            'prices_include_tax' => $included,
            'total' => max(0, $total),
            'weight' => $weight,
            'requires_shipping' => $requiresShipping,
            'has_digital' => $lines->contains(fn (CartLine $line) => $line->product->isDigital()),
            'free_shipping' => $freeShipping,
            'line_discounts' => $lineDiscounts,
        ];
    }

    /**
     * The discount shared across the lines it applies to, in proportion to their totals; the
     * last line takes the rounding difference so the parts add up exactly.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array<int, float> cart item id => its part
     */
    private function share(Collection $lines, ?Coupon $coupon, float $discount): array
    {
        if ($coupon === null || $discount <= 0) {
            return [];
        }
        $eligible = $lines->filter(fn (CartLine $line) => $coupon->appliesTo($line->product))->values();
        $base = (float) $eligible->sum(fn (CartLine $line) => $line->total());
        if ($base <= 0) {
            return [];
        }
        $parts = [];
        $given = 0.0;
        foreach ($eligible as $index => $line) {
            $part = $index === $eligible->count() - 1 ? round($discount - $given, 2) : round($discount * $line->total() / $base, 2);
            $parts[$line->item->id] = $part;
            $given += $part;
        }

        return $parts;
    }
}
