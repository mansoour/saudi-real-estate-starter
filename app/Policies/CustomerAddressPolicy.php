<?php

namespace App\Policies;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A saved address belongs to one member; anyone else gets 404, so ids do not reveal what exists.
 */
class CustomerAddressPolicy
{
    public function update(User $user, CustomerAddress $address): Response
    {
        return $this->owns($user, $address);
    }

    public function delete(User $user, CustomerAddress $address): Response
    {
        return $this->owns($user, $address);
    }

    private function owns(User $user, CustomerAddress $address): Response
    {
        return (int) $address->user_id === (int) $user->getKey() ? Response::allow() : Response::denyAsNotFound();
    }
}
