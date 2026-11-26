<?php

namespace App\Models;

use Database\Factories\CustomerAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's saved delivery address (Account → Addresses): picked at checkout instead of typing
 * it again. One is the default, filled in first.
 */
#[Fillable(['label', 'name', 'phone', 'country', 'city', 'district', 'street', 'building', 'postal_code', 'notes', 'is_default'])]
class CustomerAddress extends Model
{
    /** @use HasFactory<CustomerAddressFactory> */
    use HasFactory;

    /** The fields an order's shipping address keeps, in the same names. */
    public const FIELDS = ['name', 'phone', 'country', 'city', 'district', 'street', 'building', 'postal_code', 'notes'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * As checkout and an order keep it.
     *
     * @return array<string, string|null>
     */
    public function toShipping(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => $this->{$field}])->all();
    }

    /**
     * The same place as an order's address (so it is not saved twice): country, city, street and
     * building, ignoring case and spaces.
     *
     * @param  array<string, string|null>  $address
     */
    public function sameAs(array $address): bool
    {
        $key = fn (array $values) => collect(['country', 'city', 'street', 'building'])->map(fn (string $field) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($values[$field] ?? '')))))->implode('|');

        return $key($this->toShipping()) === $key($address);
    }

    /** One line for lists: street, district and city. */
    public function summary(): string
    {
        return implode(', ', array_filter([trim($this->street.' '.$this->building), $this->district, $this->city]));
    }
}
