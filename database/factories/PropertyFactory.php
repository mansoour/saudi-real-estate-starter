<?php

namespace Database\Factories;

use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => 'fixture-property-'.Str::lower(Str::random(8)),
            'purpose' => 'sale',
            'type' => 'villa',
            'status' => 'available',
            'title' => ['en' => 'Fixture villa', 'ar' => 'فيلا تجريبية'],
            'description' => ['en' => 'A fictional property for tests.', 'ar' => 'عقار وهمي للاختبار.'],
            'city' => 'riyadh',
            'district' => 'al_malqa',
            'latitude' => 24.8100000,
            'longitude' => 46.6200000,
            'price' => 1500000,
            'area' => 400,
            'bedrooms' => 5,
            'bathrooms' => 4,
            'living_rooms' => 2,
            'amenities' => ['parking', 'maid_room'],
            'ad_license' => '7100000000',
            'published_at' => now()->subDay(),
        ];
    }

    public function forRent(string $period = 'yearly'): static
    {
        return $this->state(fn () => ['purpose' => 'rent', 'type' => 'apartment', 'price' => 60000, 'rent_period' => $period, 'title' => ['en' => 'Fixture apartment', 'ar' => 'شقة تجريبية']]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }
}
