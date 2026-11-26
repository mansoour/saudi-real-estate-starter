<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds every product's search text with Arabic spellings made one (alef forms, taa
 * marbuta, alef maqsura, diacritics), so existing products are found like new ones.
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
                ),
            ]);
        });
    }

    public function down(): void
    {
        // The normalized text still finds everything the old text did.
    }
};
