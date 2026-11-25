<?php

namespace App\Store\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * The order block of an order email, in the email's language: what was bought and the
 * amounts; how to pay a bank transfer; tracking links once shipped; and, once digital items
 * are delivered, their download links, license keys or instructions (the delivery itself).
 */
class OrderMail
{
    public function __construct(private readonly DigitalDelivery $digital) {}

    public function append(MailMessage $mail, int $orderId, string $type): MailMessage
    {
        $order = Order::query()->with(['items.licenseKeys', 'items.downloads.file', 'shipments', 'latestPayment.paymentAccount'])->find($orderId);
        if ($order === null) {
            return $mail;
        }
        $dir = in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr';
        $align = $dir === 'rtl' ? 'right' : 'left';
        $end = $dir === 'rtl' ? 'left' : 'right';

        if (in_array($type, ['order_paid', 'order_digital'], true) && ($delivery = $this->delivery($order, $align)) !== '') {
            $mail->line(new HtmlString('<div dir="'.$dir.'">'.$delivery.'</div>'));
        }
        if ($type === 'order_placed' && $order->payment_method === 'transfer' && ($account = $order->latestPayment?->paymentAccount)) {
            $mail->line(new HtmlString('<div dir="'.$dir.'" style="background:#f8fafc;border-radius:8px;padding:12px;text-align:'.$align.'">'
                .'<strong>'.e(__('store.mail.transfer_to')).'</strong><br>'.e($account->account_name)
                .($account->iban ? '<br><span dir="ltr">'.e($account->iban).'</span>' : '')
                .($account->account_number ? '<br><span dir="ltr">'.e($account->account_number).'</span>' : '')
                .($account->phone ? '<br><span dir="ltr">'.e($account->phone).'</span>' : '')
                .'<br><small>'.e(__('store.mail.transfer_hint', ['amount' => $order->money($order->total)])).'</small></div>'));
        }
        if (in_array($type, ['order_shipped', 'order_delivered'], true)) {
            $links = $order->shipments->filter(fn (Shipment $shipment) => filled($shipment->tracking_number))
                ->map(fn (Shipment $shipment) => e((string) $shipment->carrier_name).' · <span dir="ltr">'.e((string) $shipment->tracking_number).'</span>'
                    .($shipment->tracking_url ? ' · <a href="'.e($shipment->tracking_url).'">'.e(__('store.mail.track')).'</a>' : ''))->implode('<br>');
            if ($links !== '') {
                $mail->line(new HtmlString('<div dir="'.$dir.'" style="text-align:'.$align.'"><strong>'.e(__('store.mail.tracking')).'</strong><br>'.$links.'</div>'));
            }
        }

        $rows = $order->items->map(fn (OrderItem $item) => '<tr><td style="padding:4px 0;text-align:'.$align.'">'.e($item->displayName())
            .($item->variantLabel() ? '<br><small style="color:#64748b">'.e((string) $item->variantLabel()).'</small>' : '').'</td>'
            .'<td style="padding:4px 8px;text-align:center">'.$item->quantity.'</td><td style="padding:4px 0;text-align:'.$end.'" dir="ltr">'.e($order->money($item->total)).'</td></tr>')->implode('');
        $total = fn (string $label, $amount, bool $bold = false) => '<tr><td colspan="2" style="padding:2px 0;text-align:'.$align.'">'.($bold ? '<strong>' : '').e($label).($bold ? '</strong>' : '')
            .'</td><td style="padding:2px 0;text-align:'.$end.'" dir="ltr">'.($bold ? '<strong>' : '').e($order->money($amount)).($bold ? '</strong>' : '').'</td></tr>';
        $totals = $total(__('store.totals.subtotal'), $order->subtotal)
            .((float) $order->discount_amount > 0 ? $total(__('store.totals.discount'), -1 * (float) $order->discount_amount) : '')
            .($order->requires_shipping ? $total(__('store.totals.shipping'), $order->shipping_amount) : '')
            .((float) $order->cod_fee > 0 ? $total(__('store.totals.cod_fee'), $order->cod_fee) : '')
            .((float) $order->tax_amount > 0 ? $total($order->prices_include_tax ? __('store.totals.tax_included', ['percent' => (float) $order->tax_percent]) : __('store.totals.tax', ['percent' => (float) $order->tax_percent]), $order->tax_amount) : '')
            .$total(__('store.totals.total'), $order->total, true);

        $mail->line(new HtmlString('<table dir="'.$dir.'" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e2e8f0;margin-top:8px;font-size:14px">'
            .'<tr><td colspan="3" style="padding:8px 0;text-align:'.$align.'"><strong>'.e(__('store.mail.order', ['number' => $order->number])).'</strong></td></tr>'
            .$rows.'<tr><td colspan="3" style="border-top:1px solid #e2e8f0;height:6px"></td></tr>'.$totals.'</table>'));

        return $mail;
    }

    /** The digital items delivered so far: links, keys and instructions. */
    private function delivery(Order $order, string $align): string
    {
        $blocks = [];
        foreach ($order->items->filter(fn (OrderItem $item) => $item->isDigital() && $item->delivered_at !== null) as $item) {
            $parts = [];
            foreach ($item->downloads as $grant) {
                $parts[] = '<a href="'.e($grant->url()).'">'.e(__('store.mail.download', ['file' => (string) $grant->file?->name])).'</a>';
            }
            foreach ($item->licenseKeys as $key) {
                $parts[] = '<code dir="ltr" style="background:#f1f5f9;padding:2px 6px;border-radius:4px">'.e((string) $key->code).'</code>';
            }
            if (($text = $this->digital->text($item)) !== null) {
                $parts[] = nl2br(e($text));
            }
            if ($parts !== []) {
                $blocks[] = '<p style="margin:0 0 10px;text-align:'.$align.'"><strong>'.e($item->displayName()).'</strong><br>'.implode('<br>', $parts).'</p>';
            }
        }

        return $blocks === [] ? '' : '<div style="background:#f8fafc;border-radius:8px;padding:12px"><strong>'.e(__('store.mail.your_items')).'</strong><br><br>'.implode('', $blocks).'</div>';
    }
}
