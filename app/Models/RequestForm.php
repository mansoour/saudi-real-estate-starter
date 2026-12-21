<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * How one request form works (Admin > Properties > Request forms): shown or not, sign-in
 * required, what it costs (a deposit or the full price) and staff's own questions. Keys:
 * wanted, listing, valuation, and property (the viewing / interest box on a property's page).
 */
#[Fillable(['key', 'is_enabled', 'requires_login', 'payment_mode', 'payment_amount', 'fields'])]
class RequestForm extends Model
{
    public const KEYS = ['wanted', 'listing', 'valuation', 'property'];

    public const PAYMENT_MODES = ['none', 'deposit', 'full'];

    /** The kinds of question staff can add. */
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    private const CACHE_KEY = 'request_forms.v1';

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'requires_login' => 'boolean', 'payment_amount' => 'decimal:2', 'fields' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Every form's settings as plain arrays, read once and kept until staff change them.
     *
     * @return array<string, array{enabled: bool, requires_login: bool, payment_mode: string, payment_amount: ?float, fields: list<array<string, mixed>>}>
     */
    public static function settings(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => self::query()->get()->mapWithKeys(fn (self $form) => [$form->key => [
            'enabled' => $form->is_enabled,
            'requires_login' => $form->requires_login,
            'payment_mode' => $form->payment_mode,
            'payment_amount' => $form->payment_amount !== null ? (float) $form->payment_amount : null,
            'fields' => array_values($form->fields ?? []),
        ]])->all());
    }

    /** @return array{enabled: bool, requires_login: bool, payment_mode: string, payment_amount: ?float, fields: list<array<string, mixed>>} */
    public static function for(string $key): array
    {
        return self::settings()[$key] ?? ['enabled' => true, 'requires_login' => false, 'payment_mode' => 'none', 'payment_amount' => null, 'fields' => []];
    }

    /** The form a request kind is sent from. */
    public static function keyFor(string $kind): string
    {
        return in_array($kind, ['viewing', 'interest'], true) ? 'property' : $kind;
    }

    /** Whether a request from this form costs something. */
    public static function charges(string $key): bool
    {
        $form = self::for($key);

        return $form['payment_mode'] !== 'none' && ($form['payment_amount'] ?? 0) > 0;
    }
}
