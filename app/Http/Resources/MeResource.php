<?php

namespace App\Http\Resources;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

/** @mixin User */
class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            // The profile photo, shown in the app's menu (null: the initial).
            'avatar_url' => $this->resource->avatarUrl(),
            'locale' => App::getLocale(),
            'preferred_locale' => $this->locale,
            'capabilities' => [
                'access_admin' => $this->can(Permission::AdminAccess->value),
            ],
            'features' => app(Entitlements::class)->summary($this->resource),
            // Metered features: what is used and the limit (null: no limit).
            'allowances' => app(FeatureUsage::class)->summary($this->resource),
        ];
    }
}
