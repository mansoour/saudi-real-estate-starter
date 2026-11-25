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
            // The community profile photo, shown in the app's menu (null: the initial).
            'avatar_url' => $this->resource->avatarUrl(),
            // The plan's name, under the name in the user menu.
            'plan' => app(Entitlements::class)->planFor($this->resource)?->localized('name'),
            'locale' => App::getLocale(),
            'preferred_locale' => $this->locale,
            'capabilities' => [
                'access_admin' => $this->can(Permission::AdminAccess->value),
            ],
            'features' => app(Entitlements::class)->summary($this->resource),
            // Metered features: what is used and the plan's limit (null: no limit).
            'allowances' => app(FeatureUsage::class)->summary($this->resource),
            // The member's trial (the free plan's, or a paid plan's with its name): the day it ends and whether it has.
            'trial' => app(FeatureUsage::class)->trialSummary($this->resource),
        ];
    }
}
