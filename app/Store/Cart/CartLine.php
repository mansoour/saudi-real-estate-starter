<?php

namespace App\Store\Cart;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * One line of a cart as it stands now: the current price, and what stops it being ordered
 * (problem: unavailable, out_of_stock, or limited when fewer are left than asked for).
 */
final readonly class CartLine
{
    public function __construct(
        public CartItem $item,
        public Product $product,
        public ?ProductVariant $variant,
        public float $unitPrice,
        public int $quantity,
        public ?string $problem = null,
        public ?int $available = null,
    ) {}

    public function total(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }

    public function weight(): int
    {
        return (int) ($this->variant?->weight_grams ?? $this->product->weight_grams ?? 0) * $this->quantity;
    }

    public function name(?string $locale = null): string
    {
        return (string) $this->product->localized('name', $locale);
    }

    public function variantName(?string $locale = null): ?string
    {
        return $this->variant?->name($locale) ?: null;
    }
}
