<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\PropertyRequest;
use App\Support\RealEstateCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the member's requests (a viewing, interest, a property wanted or to list, a valuation)
 * and where it stands. Staff notes are never included.
 *
 * @mixin PropertyRequest
 */
class MemberRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $catalog = app(RealEstateCatalog::class);
        $summary = array_filter([
            $this->detail('type') ? $catalog->typeName($this->detail('type')) : null,
            $this->detail('district') ? $catalog->districtName($this->detail('city'), $this->detail('district')) : null,
            $this->detail('city') ? $catalog->cityName($this->detail('city')) : null,
        ]);

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'kind' => $this->kind,
            'kind_label' => __('requests.kinds.'.$this->kind),
            'status' => $this->status,
            'status_label' => __('requests.member.statuses.'.$this->status),
            'summary' => implode(__('properties.location_separator'), $summary) ?: null,
            'preferred_date' => $this->preferred_date?->toDateString(),
            'property' => $this->property ? ['title' => (string) $this->property->localized('title'), 'url' => $this->property->isPublic() ? $this->property->url() : null] : null,
            'payment' => $this->payment_status ? [
                'status' => $this->payment_status,
                'label' => __('requests.payment.statuses.'.$this->payment_status),
                'amount' => Money::amount((float) $this->payment_amount, (string) config('saas.currency', 'SAR')),
                'url' => $this->paymentUrl(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
