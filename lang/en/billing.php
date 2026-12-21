<?php

return [
    'statuses' => [
        'pending' => 'Awaiting payment',
        'review' => 'Receipt being checked',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'expired' => 'Cancelled automatically',
        'refunded' => 'Refunded',
    ],
    'methods' => [
        'mada' => 'mada',
        'visa' => 'Visa',
        'master' => 'Mastercard',
        'amex' => 'American Express',
        'apple_pay' => 'Apple Pay',
        'stc_pay' => 'STC Pay',
        'bank_transfer' => 'Bank transfer',
        'wallet' => 'Wallet transfer',
    ],
    'pay_methods' => [
        'bank_transfer' => 'Bank transfer',
        'wallet_transfer' => 'E-wallet transfer',
        'mada' => 'mada',
        'visa' => 'Visa',
        'mastercard' => 'Mastercard',
        'apple_pay' => 'Apple Pay',
        'samsung_pay' => 'Samsung Pay',
        'google_pay' => 'Google Pay',
        'amex' => 'American Express',
        'maestro' => 'Maestro',
        'tabby' => 'Tabby',
        'tamara' => 'Tamara',
    ],
    'providers' => [
        'tuwaiqpay' => 'Tuwaiq Pay',
        'paymob' => 'Paymob',
        'tabby' => 'Tabby',
        'tamara' => 'Tamara',
    ],
    'errors' => [
        'unavailable' => 'Online payment is not available right now. Please contact us.',
        'currency' => 'This currency cannot be paid online. Please contact us.',
        'provider' => 'The payment provider could not create your bill. Please try again in a few minutes.',
        'mobile' => 'Enter a valid mobile number, such as 05XXXXXXXX, or an international number starting with +.',
    ],
];
