<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * How one request form works (Admin > Properties > Request forms): shown or not, sign-in
 * required, what it costs (a deposit or the full price) and staff's own questions. Keys:
 * wanted, listing, valuation, and property (the viewing / interest box on a property's page).
 */
#[Fillable(['key', 'is_custom', 'name', 'intro', 'is_enabled', 'requires_login', 'auto_publish', 'payment_mode', 'payment_amount', 'payment_total', 'fields', 'sort_order'])]
class RequestForm extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'intro'];

    public const KEYS = ['wanted', 'listing', 'valuation', 'property'];

    public const PAYMENT_MODES = ['none', 'deposit', 'full'];

    /** The kinds of question staff can add. */
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    private const CACHE_KEY = 'request_forms.v3';

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_custom' => 'boolean', 'name' => 'array', 'intro' => 'array', 'requires_login' => 'boolean', 'auto_publish' => 'boolean', 'payment_amount' => 'decimal:2', 'payment_total' => 'decimal:2', 'fields' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Every form's settings as plain arrays, read once and kept until staff change them.
     *
     * @return array<string, array{enabled: bool, requires_login: bool, auto_publish: bool, payment_mode: string, payment_amount: ?float, payment_total: ?float, fields: list<array<string, mixed>>, custom: bool, name: array<string, string>, intro: array<string, string>}>
     */
    public static function settings(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => self::query()->orderBy('sort_order')->orderBy('id')->get()->mapWithKeys(fn (self $form) => [$form->key => [
            'custom' => $form->is_custom,
            'name' => (array) ($form->name ?? []),
            'intro' => (array) ($form->intro ?? []),
            'enabled' => $form->is_enabled,
            'requires_login' => $form->requires_login,
            'auto_publish' => $form->auto_publish,
            'payment_mode' => $form->payment_mode,
            'payment_amount' => $form->payment_amount !== null ? (float) $form->payment_amount : null,
            'payment_total' => $form->payment_total !== null ? (float) $form->payment_total : null,
            'fields' => array_values($form->fields ?? []),
        ]])->all());
    }

    /** @return array{enabled: bool, requires_login: bool, auto_publish: bool, payment_mode: string, payment_amount: ?float, payment_total: ?float, fields: list<array<string, mixed>>} */
    public static function for(string $key): array
    {
        return self::settings()[$key] ?? ['enabled' => true, 'requires_login' => false, 'auto_publish' => false, 'payment_mode' => 'none', 'payment_amount' => null, 'payment_total' => null, 'fields' => [], 'custom' => false, 'name' => [], 'intro' => []];
    }

    /** @return array<string, array<string, mixed>> The forms staff added, key => settings. */
    public static function custom(): array
    {
        return array_filter(self::settings(), fn (array $form) => $form['custom']);
    }

    /** A form staff added, by name in the current language (null for the built-in ones). */
    public static function nameOf(string $key): ?string
    {
        $form = self::settings()[$key] ?? null;
        if (! $form || ! $form['custom']) {
            return null;
        }
        $names = array_filter($form['name'], 'filled');

        return $names[app()->getLocale()] ?? $names[config('app.fallback_locale', 'en')] ?? (reset($names) ?: $key);
    }

    /** Its name here (a built-in form's from the translations). */
    public function label(): string
    {
        return $this->is_custom ? (self::nameOf($this->key) ?? $this->key) : __('requests.forms.names.'.$this->key);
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
