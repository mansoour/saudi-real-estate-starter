<?php

namespace Tests\Feature\Store;

use App\Models\Order;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\Invoices\ZatcaQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The ZATCA (phase 1) QR code on simplified tax invoices. All names and numbers are fictional. */
class ZatcaInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private const VAT_NUMBER = '310122393500003';

    public function test_the_qr_code_holds_the_seller_vat_number_time_total_and_vat_as_tlv(): void
    {
        $this->settings(['store.tax_number' => self::VAT_NUMBER, 'store.seller_name' => 'متجر خيالي للتجارة']);
        $order = Order::factory()->create(['total' => 1150, 'tax_amount' => 150, 'paid_at' => '2026-11-26 09:30:00']);

        $fields = $this->decode((string) app(ZatcaQr::class)->payload($order));

        $this->assertSame([
            1 => 'متجر خيالي للتجارة',
            2 => self::VAT_NUMBER,
            3 => '2026-11-26T09:30:00Z',
            4 => '1150.00',
            5 => '150.00',
        ], $fields);
    }

    public function test_a_long_seller_name_is_cut_to_255_bytes_on_a_whole_character(): void
    {
        $this->settings(['store.tax_number' => self::VAT_NUMBER, 'store.seller_name' => str_repeat('م', 140)]);

        $name = $this->decode((string) app(ZatcaQr::class)->payload(Order::factory()->create()))[1];

        $this->assertSame(254, strlen($name));
        $this->assertTrue(mb_check_encoding($name, 'UTF-8'));
    }

    public function test_the_invoice_is_a_simplified_tax_invoice_with_the_qr_code_only_for_a_saudi_vat_number(): void
    {
        $order = Order::factory()->create();
        $url = route('orders.invoice', ['order' => $order->number, 'key' => $order->access_token]);

        $this->settings(['store.tax_number' => self::VAT_NUMBER]);
        $this->get($url)->assertOk()->assertSee('Simplified tax invoice')->assertSee('data-test="zatca-qr"', false);

        $this->settings(['store.tax_number' => 'GB123456789']);
        $this->get($url)->assertOk()->assertSee('Tax invoice')->assertDontSee('Simplified tax invoice')->assertDontSee('data-test="zatca-qr"', false);
        $this->assertNull(app(ZatcaQr::class)->payload($order));
    }

    /** @param  array<string, mixed>  $values */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    /**
     * The TLV fields of a QR payload: tag => value.
     *
     * @return array<int, string>
     */
    private function decode(string $payload): array
    {
        $bytes = (string) base64_decode($payload, true);
        $fields = [];
        for ($at = 0; $at < strlen($bytes);) {
            $tag = ord($bytes[$at]);
            $length = ord($bytes[$at + 1]);
            $fields[$tag] = substr($bytes, $at + 2, $length);
            $at += 2 + $length;
        }

        return $fields;
    }
}
