<?php

namespace App\Store;

use RuntimeException;

/**
 * An expected refusal in the shop (out of stock, a coupon that doesn't apply, no shipping to
 * an address…), with a stable code shown as `store.errors.{code}` and its values.
 */
class StoreException extends RuntimeException
{
    /** @param  array<string, scalar>  $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }

    /** The message in the current language. */
    public function text(): string
    {
        return (string) __('store.errors.'.$this->reason, $this->params);
    }
}
