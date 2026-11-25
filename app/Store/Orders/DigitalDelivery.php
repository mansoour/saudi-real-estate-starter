<?php

namespace App\Store\Orders;

use App\Models\DownloadGrant;
use App\Models\LicenseKey;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductFile;
use App\Models\User;
use App\Store\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Delivers the digital items of a paid order, straight away when it can:
 * - download: a personal link to each of the product's files (limited in downloads and days);
 * - keys: one code per unit from the product's pool, never given twice;
 * - text: the product's fixed text (an access link, instructions), kept with the order;
 * - manual: staff write what the customer gets (an account, a booking) from the order's page.
 * A key product whose pool has run out waits for staff like a manual one. The customer gets
 * one email with everything delivered.
 */
class DigitalDelivery
{
    public function __construct(
        private readonly Store $store,
        private readonly OrderHistory $history,
        private readonly OrderNotifier $notifier,
    ) {}

    /** Delivers what can be delivered now; returns how many items were delivered. */
    public function deliver(Order $order, bool $notify = true): int
    {
        $delivered = 0;
        $waiting = [];
        foreach ($order->items()->with('product.files')->get() as $item) {
            if (! $item->isDigital() || $item->delivered_at !== null || $item->refunded_quantity >= $item->quantity) {
                continue;
            }
            $done = match ($item->delivery_mode) {
                'download' => $this->grantDownloads($item),
                'keys' => $this->assignKeys($item),
                'text' => true,
                default => false,
            };
            if ($done) {
                $item->forceFill(['delivered_at' => now()])->save();
                $delivered++;
            } else {
                $waiting[] = $item->displayName();
            }
        }

        if ($delivered > 0) {
            $this->history->record($order, 'digital_delivered', ['count' => $delivered]);
            if ($notify) {
                $this->notifier->customer($order, 'order_digital');
            }
        }
        if ($waiting !== []) {
            $this->notifier->staff('staff_manual_delivery', $order, ['items' => implode(', ', $waiting)]);
        }
        $this->closeIfDone($order->refresh());

        return $delivered;
    }

    /** Staff deliver an item by hand: what they write goes to the customer (encrypted with the order). */
    public function deliverManually(OrderItem $item, string $content, User $staff): void
    {
        $item->forceFill(['delivery_content' => $content, 'delivered_at' => now()])->save();
        $order = $item->order;
        $this->history->record($order, 'digital_delivered', ['count' => 1, 'item' => $item->displayName()], $staff);
        $this->notifier->customer($order, 'order_digital');
        $this->closeIfDone($order->refresh());
    }

    /** The text that came with an item: staff's own words, or the product's text at the time of the order. */
    public function text(OrderItem $item): ?string
    {
        if ($item->delivered_at === null || blank($item->delivery_content)) {
            return null;
        }
        $content = (string) $item->delivery_content;
        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            $decoded = array_filter($decoded, fn ($value) => is_string($value) && trim($value) !== '');

            return $decoded[app()->getLocale()] ?? $decoded['en'] ?? (reset($decoded) ?: null);
        }

        return $content;
    }

    /** Links and downloads start again (a customer who lost theirs). */
    public function resetDownloads(OrderItem $item): void
    {
        $days = $item->product?->download_days ?? (int) $this->store->get('download_days');
        $item->downloads()->update(['downloads' => 0, 'is_revoked' => false, 'expires_at' => $days > 0 ? now()->addDays($days) : null]);
    }

    /** Cancelled or refunded: links stop working and keys are not given again. */
    public function revoke(OrderItem $item): void
    {
        $item->downloads()->update(['is_revoked' => true]);
    }

    /** A paid order whose items are all delivered, with nothing to ship, is complete. */
    public function closeIfDone(Order $order): void
    {
        if ($order->status !== Order::PROCESSING || $order->requires_shipping || ! $order->isPaid()) {
            return;
        }
        $open = $order->items->contains(fn (OrderItem $item) => $item->isDigital() && $item->delivered_at === null && $item->refunded_quantity < $item->quantity);
        if (! $open) {
            $order->update(['status' => Order::COMPLETED, 'fulfillment_status' => 'fulfilled', 'completed_at' => now()]);
            $this->history->record($order, 'completed');
        }
    }

    private function grantDownloads(OrderItem $item): bool
    {
        $files = ProductFile::query()->where('product_id', $item->product_id)
            ->where(fn ($q) => $q->whereNull('product_variant_id')->orWhere('product_variant_id', $item->product_variant_id))->get();
        if ($files->isEmpty()) {
            return false;
        }
        $product = $item->product;
        $limit = $product?->download_limit ?? (int) $this->store->get('download_limit');
        $days = $product?->download_days ?? (int) $this->store->get('download_days');
        foreach ($files as $file) {
            DownloadGrant::query()->firstOrCreate(['order_item_id' => $item->id, 'product_file_id' => $file->id], [
                'token' => Str::random(48),
                'max_downloads' => $limit > 0 ? $limit * $item->quantity : null,
                'expires_at' => $days > 0 ? now()->addDays($days) : null,
            ]);
        }

        return true;
    }

    /** One key per unit, taken under a lock; all or nothing. */
    private function assignKeys(OrderItem $item): bool
    {
        return DB::transaction(function () use ($item): bool {
            $needed = $item->quantity - $item->licenseKeys()->count();
            if ($needed <= 0) {
                return true;
            }
            $keys = LicenseKey::query()->lockForUpdate()->where('product_id', $item->product_id)->whereNull('order_item_id')
                ->where(fn ($q) => $q->whereNull('product_variant_id')->orWhere('product_variant_id', $item->product_variant_id))
                ->orderBy('id')->limit($needed)->get();
            if ($keys->count() < $needed) {
                return false;
            }
            LicenseKey::query()->whereKey($keys->modelKeys())->update(['order_item_id' => $item->id, 'assigned_at' => now()]);

            return true;
        });
    }
}
