<?php

namespace App\Support;

/** Which properties the signed-in member keeps, read once per request for the hearts on cards. */
final class MemberFavorites
{
    /** @var array<int, true>|null */
    private ?array $ids = null;

    public function has(int $propertyId): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        $this->ids ??= array_fill_keys($user->favoriteProperties()->pluck('properties.id')->all(), true);

        return isset($this->ids[$propertyId]);
    }
}
