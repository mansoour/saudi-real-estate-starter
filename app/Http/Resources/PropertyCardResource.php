<?php

namespace App\Http\Resources;

use App\Models\Property;
use App\Support\RealEstateCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A property as a card in the member's area: what it is, where, its price and its page.
 *
 * @mixin Property
 */
class PropertyCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $catalog = app(RealEstateCatalog::class);
        $cover = $this->images->first();

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'title' => (string) $this->localized('title'),
            'url' => $this->isPublic() ? $this->url() : null,
            'image' => $cover?->url(480),
            'price' => $this->priceLabel(),
            'location' => $this->locationLabel(),
            'purpose' => $this->purpose,
            'purpose_label' => __('properties.purposes.'.$this->purpose),
            'type_label' => $catalog->typeName($this->type),
            'status' => $this->status,
            'status_label' => __('properties.statuses.'.$this->status),
            'listed' => $this->isListed(),
            'bedrooms' => $this->hasRooms() ? $this->bedrooms : null,
            'bathrooms' => $this->bathrooms,
            'area' => $this->area !== null ? __('properties.area_value', ['area' => number_format((float) $this->area)]) : null,
        ];
    }
}
