<?php

namespace App\Store;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A member's saved addresses: the first one saved is the default, there is only ever one
 * default, deleting it hands it to the next, and checkout keeps a new address only once.
 */
class AddressBook
{
    /** The most addresses a member keeps. */
    public const LIMIT = 20;

    /** @return Collection<int, CustomerAddress> the default first, then the newest */
    public function for(User $user): Collection
    {
        return CustomerAddress::query()->where('user_id', $user->id)->orderByDesc('is_default')->latest('id')->get();
    }

    public function default(User $user): ?CustomerAddress
    {
        return CustomerAddress::query()->where('user_id', $user->id)->orderByDesc('is_default')->latest('id')->first();
    }

    public function full(User $user): bool
    {
        return CustomerAddress::query()->where('user_id', $user->id)->count() >= self::LIMIT;
    }

    /**
     * Saves a new address, or changes $address.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(User $user, array $data, ?CustomerAddress $address = null): CustomerAddress
    {
        return DB::transaction(function () use ($user, $data, $address): CustomerAddress {
            $address ??= new CustomerAddress(['user_id' => $user->id]);
            $address->user_id = $user->id;
            $first = ! CustomerAddress::query()->where('user_id', $user->id)->whereKeyNot($address->id ?? 0)->exists();
            $address->fill([...$data, 'is_default' => $first || (bool) ($data['is_default'] ?? $address->is_default)])->save();
            if ($address->is_default) {
                CustomerAddress::query()->where('user_id', $user->id)->whereKeyNot($address->id)->update(['is_default' => false]);
            }

            return $address;
        });
    }

    public function makeDefault(CustomerAddress $address): void
    {
        $this->save($address->user, ['is_default' => true], $address);
    }

    public function delete(CustomerAddress $address): void
    {
        DB::transaction(function () use ($address): void {
            $address->delete();
            if ($address->is_default) {
                CustomerAddress::query()->where('user_id', $address->user_id)->latest('id')->first()?->update(['is_default' => true]);
            }
        });
    }

    /**
     * An order's address kept for next time, unless it is saved already or the book is full.
     *
     * @param  array<string, string|null>  $shipping
     */
    public function remember(User $user, array $shipping): ?CustomerAddress
    {
        if (blank($shipping['country'] ?? null) || blank($shipping['city'] ?? null) || blank($shipping['street'] ?? null) || $this->full($user)
            || $this->for($user)->contains(fn (CustomerAddress $saved) => $saved->sameAs($shipping))) {
            return null;
        }

        return $this->save($user, array_intersect_key($shipping, array_flip(CustomerAddress::FIELDS)));
    }
}
