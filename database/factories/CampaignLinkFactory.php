<?php

namespace Database\Factories;

use App\Models\CampaignLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CampaignLink>
 */
class CampaignLinkFactory extends Factory
{
    /**
     * A link for a fixture campaign on TikTok.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => 'fixture-'.fake()->unique()->numberBetween(1, 99999),
            'name' => 'Fixture link',
            'source' => 'tiktok',
            'medium' => 'video',
            'campaign' => 'fixture_campaign',
            'destination' => '/app/start',
            'is_active' => true,
        ];
    }
}
