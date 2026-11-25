<?php

namespace Database\Factories;

use App\Models\PaymentAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional payment accounts (test data): a bank account by default, a wallet with ->wallet().
 *
 * @extends Factory<PaymentAccount>
 */
class PaymentAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'bank',
            'provider' => 'bank',
            'account_name' => 'Fixture Company LLC',
            'iban' => 'GB82WEST12345698765432',
            'account_number' => null,
            'phone' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function wallet(string $provider = 'wallet'): static
    {
        return $this->state(['kind' => 'wallet', 'provider' => $provider, 'iban' => null, 'phone' => '+15550000000']);
    }
}
