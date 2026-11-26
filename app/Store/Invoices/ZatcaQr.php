<?php

namespace App\Store\Invoices;

use App\Branding\Branding;
use App\Models\Order;
use App\Store\Store;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR code Saudi Arabia's tax authority (ZATCA) requires on a simplified tax invoice
 * (e-invoicing phase 1): the seller's name, VAT number, the invoice's date and time, its
 * total with VAT and the VAT, as TLV fields (tag, length in bytes, value) encoded in base64.
 * It is printed when the store's VAT number is a Saudi one (15 digits, starting and ending
 * with 3); other stores' invoices are left as they are.
 */
class ZatcaQr
{
    public function __construct(private readonly Store $store, private readonly Branding $branding) {}

    /** A Saudi VAT registration number: 15 digits, the first and last 3. */
    public static function isSaudiVatNumber(?string $number): bool
    {
        return is_string($number) && preg_match('/^3\d{13}3$/', trim($number)) === 1;
    }

    /** The registered seller name the invoice is issued under (Store → Settings), else the site's name. */
    public function sellerName(): string
    {
        $name = trim((string) $this->store->get('seller_name'));

        return $name !== '' ? $name : (string) $this->branding->name();
    }

    public function applies(): bool
    {
        return self::isSaudiVatNumber((string) $this->store->get('tax_number'));
    }

    /** The base64 TLV text the QR code holds, or null when the store has no Saudi VAT number. */
    public function payload(Order $order): ?string
    {
        if (! $this->applies()) {
            return null;
        }
        $fields = [
            1 => $this->sellerName(),
            2 => trim((string) $this->store->get('tax_number')),
            3 => ($order->paid_at ?? $order->created_at)->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            4 => number_format((float) $order->total, 2, '.', ''),
            5 => number_format((float) $order->tax_amount, 2, '.', ''),
        ];

        $tlv = '';
        foreach ($fields as $tag => $value) {
            // A field holds at most 255 bytes; a long name is cut on a whole character.
            $value = mb_strcut($value, 0, 255, 'UTF-8');
            $tlv .= chr($tag).chr(strlen($value)).$value;
        }

        return base64_encode($tlv);
    }

    /** The QR code as an SVG, or null when none is printed. */
    public function svg(Order $order, int $size = 150): ?string
    {
        $payload = $this->payload($order);
        if ($payload === null) {
            return null;
        }
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return $writer->writeString($payload);
    }
}
