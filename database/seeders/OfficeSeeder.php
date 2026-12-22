<?php

namespace Database\Seeders;

use App\Models\PaymentAccount;
use Illuminate\Database\Seeder;

/**
 * Teezaar's own payment accounts, for paying requests by transfer: the Al Rajhi bank account and
 * the e-wallets on the office's mobile number. Run once at deployment
 * (`php artisan db:seed --class=OfficeSeeder --force`); it adds nothing while any payment account
 * exists. Staff change them later in Admin, Billing, Payment accounts.
 */
class OfficeSeeder extends Seeder
{
    private const ACCOUNT_NAME = 'منصور مبارك الشهراني';

    private const WALLET_PHONE = '0509492070';

    /** Wallets the office receives on, in the order shown. */
    private const WALLETS = ['stcpay', 'urpay', 'alinmapay', 'barq', 'mobilypay', 'tiqmo', 'friendipay'];

    public function run(): void
    {
        if (PaymentAccount::query()->exists()) {
            $this->command?->info('Payment accounts already exist; none added.');

            return;
        }

        PaymentAccount::query()->create([
            'kind' => 'bank', 'provider' => 'alrajhi', 'account_name' => self::ACCOUNT_NAME,
            'iban' => 'SA3180000490608010070347', 'account_number' => '490608010070347', 'is_active' => true, 'sort_order' => 1,
        ]);
        foreach (self::WALLETS as $index => $wallet) {
            PaymentAccount::query()->create([
                'kind' => 'wallet', 'provider' => $wallet, 'account_name' => self::ACCOUNT_NAME,
                'phone' => self::WALLET_PHONE, 'is_active' => true, 'sort_order' => $index + 2,
            ]);
        }
        $this->command?->info('Added the office bank account and '.count(self::WALLETS).' e-wallets.');
    }
}
