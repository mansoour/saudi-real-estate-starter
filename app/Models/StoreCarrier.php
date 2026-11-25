<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A shipping company. Its tracking address holds {number}, replaced by a shipment's
 * tracking number to give the customer a link to follow the parcel.
 */
#[Fillable(['name', 'tracking_url', 'is_active', 'sort_order'])]
class StoreCarrier extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function trackingLink(?string $number): ?string
    {
        if (blank($number) || blank($this->tracking_url)) {
            return null;
        }

        return str_replace('{number}', rawurlencode((string) $number), (string) $this->tracking_url);
    }
}
