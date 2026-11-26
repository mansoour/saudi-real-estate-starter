<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_reads_the_catalog_and_drafts_stay_hidden(): void
    {
        $product = Product::factory()->create(['name' => ['en' => 'Fictional lamp', 'ar' => 'مصباح خيالي']]);
        Product::factory()->draft()->create();

        $this->getJson('/api/v1/store/products')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Fictional lamp');
        $this->getJson('/api/v1/store/products/'.$product->slug)->assertOk()->assertJsonPath('data.slug', $product->slug)->assertJsonStructure(['data' => ['options', 'variants', 'description']]);
        $this->getJson('/api/v1/store/products/no-such-product')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_a_member_reads_only_their_own_orders(): void
    {
        $member = User::factory()->create();
        $mine = Order::factory()->create(['user_id' => $member->id]);
        $other = Order::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($member)->getJson('/api/v1/store/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $mine->number);
        $this->actingAs($member)->getJson('/api/v1/store/orders/'.$mine->number)->assertOk()->assertJsonPath('data.total', 100);
        $this->actingAs($member)->getJson('/api/v1/store/orders/'.$other->number)->assertNotFound();
    }
}
