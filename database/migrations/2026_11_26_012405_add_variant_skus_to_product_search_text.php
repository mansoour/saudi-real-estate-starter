<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds every product's search text with its variants' SKUs, so a search for a variant's
 * code finds its product.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')->select(['id', 'name', 'summary', 'sku'])->orderBy('id')->each(function (object $product): void {
            DB::table('products')->where('id', $product->id)->update([
                'search_text' => Product::searchTextFrom(
                    (array) json_decode((string) $product->name, true),
                    (array) json_decode((string) $product->summary, true),
                    $product->sku,
                    DB::table('product_variants')->where('product_id', $product->id)->pluck('sku')->all(),
                ),
            ]);
        });
    }

    public function down(): void
    {
        // The text with variant SKUs still finds everything the old text did.
    }
};
