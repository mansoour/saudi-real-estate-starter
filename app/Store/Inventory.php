<?php

namespace App\Store;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\StaffAlerts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stock: taken when an order is placed (so two customers can't buy the last one), given back
 * when an unpaid order is cancelled or lapses, or when returned items are refunded, and set
 * by staff. Every change is written to stock_movements. Products that don't count stock, and
 * license keys (counted from their pool), are left alone.
 */
class Inventory
{
    public function __construct(private readonly Store $store) {}

    /**
     * Takes the order's quantities from stock. Call inside the order's transaction.
     *
     * @throws StoreException when fewer are left than ordered
     */
    public function reserve(Order $order): void
    {
        foreach ($this->inLockOrder($order) as $item) {
            $product = Product::query()->lockForUpdate()->find($item->product_id);
            if ($product === null || ! $this->counts($product)) {
                continue;
            }
            $variant = $item->product_variant_id ? ProductVariant::query()->lockForUpdate()->find($item->product_variant_id) : null;
            $left = $variant ? $variant->stock : $product->stock;
            if (! $product->allow_backorder && $left < $item->quantity) {
                throw new StoreException($left > 0 ? 'only_left' : 'out_of_stock', ['product' => $item->displayName(), 'count' => max(0, $left)]);
            }
            $this->change($product, $variant, -$item->quantity, 'order', $order);
        }
        $order->forceFill(['stock_reserved' => true])->save();
    }

    /** Gives back what an order took and has not shipped (cancelled or lapsed before shipping). */
    public function release(Order $order, ?User $actor = null): void
    {
        if (! $order->stock_reserved) {
            return;
        }
        DB::transaction(function () use ($order, $actor): void {
            foreach ($this->inLockOrder($order) as $item) {
                $back = $item->quantity - $item->shipped_quantity - $item->refunded_quantity;
                $this->giveBack($item, $back, 'released', $order, $actor);
            }
            $order->forceFill(['stock_reserved' => false])->save();
        });
    }

    /** Puts returned items back on the shelf. */
    public function restock(OrderItem $item, int $quantity, ?User $actor = null): void
    {
        $this->giveBack($item, $quantity, 'returned', $item->order, $actor);
    }

    /** Staff set a new stock level (a count) or add a delivery from a supplier. */
    public function adjust(Product $product, ?ProductVariant $variant, int $change, string $reason, ?User $actor, ?string $note = null): void
    {
        if ($change === 0) {
            return;
        }
        DB::transaction(function () use ($product, $variant, $change, $reason, $actor, $note): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $variant = $variant ? ProductVariant::query()->lockForUpdate()->findOrFail($variant->id) : null;
            $this->change($product, $variant, $change, $reason, null, $actor, $note);
        });
    }

    private function giveBack(OrderItem $item, int $quantity, string $reason, ?Order $order, ?User $actor): void
    {
        if ($quantity < 1) {
            return;
        }
        $product = Product::query()->lockForUpdate()->find($item->product_id);
        if ($product === null || ! $this->counts($product)) {
            return;
        }
        $variant = $item->product_variant_id ? ProductVariant::query()->lockForUpdate()->find($item->product_variant_id) : null;
        if ($item->product_variant_id && $variant === null) {
            return;
        }
        $this->change($product, $variant, $quantity, $reason, $order, $actor);
    }

    /**
     * The order's items by product and variant, so every order locks stock rows in the same
     * order and two orders for the same products can't wait on each other (a deadlock).
     *
     * @return Collection<int, OrderItem>
     */
    private function inLockOrder(Order $order): Collection
    {
        return $order->items->sortBy([['product_id', 'asc'], ['product_variant_id', 'asc']])->values();
    }

    private function counts(Product $product): bool
    {
        return $product->track_stock && ! ($product->isDigital() && $product->delivery_mode === 'keys');
    }

    private function change(Product $product, ?ProductVariant $variant, int $change, string $reason, ?Order $order = null, ?User $actor = null, ?string $note = null): void
    {
        $target = $variant ?? $product;
        $before = (int) $target->stock;
        $target->forceFill(['stock' => $before + $change])->save();
        StockMovement::query()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'change' => $change,
            'stock_after' => $target->stock,
            'reason' => $reason,
            'order_id' => $order?->id,
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);

        // Crossing the warning level (or running out) tells the staff who look after products, once.
        $threshold = (int) ($product->low_stock_threshold ?? $this->store->get('low_stock'));
        if ($change < 0 && $before > $threshold && $target->stock <= $threshold) {
            DB::afterCommit(fn () => StaffAlerts::send('staff_low_stock', [
                'product' => trim($product->localized('name').($variant ? ' · '.$variant->name() : '')),
                'count' => max(0, (int) $target->stock),
            ], route('admin.store.products.edit', $product)));
        }
    }
}
