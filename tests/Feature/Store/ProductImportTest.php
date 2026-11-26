<?php

namespace Tests\Feature\Store;

use App\Models\Product;
use App\Models\StoreCategory;
use App\Store\Catalog\ProductImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/** Products from a CSV file: checked row by row, applied once confirmed. All products are fictional. */
class ProductImportTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_a_file_is_checked_then_adds_and_changes_products_with_their_stock_counted(): void
    {
        $owner = $this->staff('owner');
        $category = StoreCategory::query()->create(['slug' => 'mugs', 'name' => ['en' => 'Mugs', 'ar' => 'أكواب']]);
        $existing = Product::factory()->create(['sku' => 'FX-OLD', 'price' => 50, 'stock' => 4, 'name' => ['en' => 'Old name', 'ar' => 'اسم قديم']]);
        $csv = $this->csv([
            ['sku', 'name_en', 'name_ar', 'category', 'price', 'stock', 'status', 'is_taxable', 'colour'],
            ['FX-NEW', 'Fictional mug', 'كوب تجريبي', 'أكواب', '45', '12', 'active', 'yes', 'blue'],
            ['FX-OLD', '', '', '', '55.50', '9', '', '', ''],
            ['FX-BAD', 'No price', '', 'Plates', '', '', '', 'maybe', ''],
            ['FX-NEW', 'Twice', '', '', '10', '', '', '', ''],
        ]);

        $preview = $this->actingAsStaff($owner)->post(route('admin.store.products.import.preview'), ['file' => $csv])->assertOk()
            ->assertSee('data-test="import-preview"', false)->assertSee('colour')
            ->assertSee('No category called &quot;Plates&quot;.', false)->assertSee('is_taxable should be yes or no.')->assertSee('The same SKU is on row 2 too.');
        $this->assertSame(1, Product::query()->count(), 'nothing changes before it is confirmed');

        $token = $this->token($preview);
        $this->post(route('admin.store.products.import.run'), ['token' => $token])->assertRedirect(route('admin.store.products.index'))->assertSessionHas('imported', ['created' => 1, 'updated' => 1]);

        $new = Product::query()->where('sku', 'FX-NEW')->sole();
        $this->assertSame(['Fictional mug', 'كوب تجريبي', $category->id, '45.00', 12, 'active'], [$new->name['en'], $new->name['ar'], $new->category_id, $new->price, $new->stock, $new->status]);
        $this->assertNotNull($new->published_at);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $new->id, 'change' => 12, 'reason' => 'restock', 'actor_id' => $owner->id]);
        // Only the cells it filled changed.
        $this->assertSame(['55.50', 9, 'Old name'], [$existing->refresh()->price, $existing->stock, $existing->name['en']]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $existing->id, 'change' => 5, 'reason' => 'correction']);
        $this->assertFalse(Product::query()->where('sku', 'FX-BAD')->exists());
        // A checked file is used once.
        $this->post(route('admin.store.products.import.run'), ['token' => $token])->assertSessionHasErrors('file');
    }

    public function test_a_file_saved_by_excel_with_semicolons_and_a_bom_is_read(): void
    {
        $file = UploadedFile::fake()->createWithContent('products.csv', "\xEF\xBB\xBFname_en;price;stock\nSemicolon mug;30;2\n");

        $preview = $this->actingAsStaff($this->staff('owner'))->post(route('admin.store.products.import.preview'), ['file' => $file])->assertOk()->assertSee('Semicolon mug');
        $this->post(route('admin.store.products.import.run'), ['token' => $this->token($preview)]);

        $product = Product::query()->sole();
        $this->assertSame(['30.00', 2, 'draft'], [$product->price, $product->stock, $product->status]);
    }

    public function test_a_file_without_its_header_row_is_refused(): void
    {
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.store.products.import.preview'), ['file' => $this->csv([['Fictional mug', '45']])])
            ->assertSessionHasErrors('file');
    }

    public function test_only_staff_who_edit_the_catalog_import_and_a_checked_file_is_theirs_alone(): void
    {
        $this->actingAsStaff($this->staff('fulfilment'))->get(route('admin.store.products.import'))->assertForbidden();

        $preview = $this->actingAsStaff($this->staff('owner'))->post(route('admin.store.products.import.preview'), ['file' => $this->csv([['name_en', 'price'], ['Fictional mug', '45']])])->assertOk();

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.store.products.import.run'), ['token' => $this->token($preview)])->assertSessionHasErrors('file');
        $this->assertSame(0, Product::query()->count());
    }

    public function test_the_template_has_every_column(): void
    {
        $response = $this->actingAsStaff($this->staff('owner'))->get(route('admin.store.products.import.template'))->assertOk();

        $this->assertStringContainsString(implode(',', ProductImport::COLUMNS), $response->getContent());
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);

        return UploadedFile::fake()->createWithContent('products.csv', (string) stream_get_contents($handle));
    }

    /** The checked file's token, from the preview's confirm form. */
    private function token(TestResponse $preview): string
    {
        $this->assertSame(1, preg_match('/name="token" value="([A-Za-z0-9]{32})"/', (string) $preview->getContent(), $match));

        return $match[1];
    }
}
