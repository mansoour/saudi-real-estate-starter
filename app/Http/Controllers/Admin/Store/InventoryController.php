<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Stock at a glance: what is out or running low (products and variants), and every recent
 * change with its reason. Stock is changed from each product's page.
 */
class InventoryController extends Controller
{
    public function index(Request $request, SettingsService $settings): View
    {
        $threshold = (int) $settings->get('store.low_stock');
        $products = Product::query()->where('track_stock', true)->where('type', Product::PHYSICAL)->whereIn('status', ['active', 'draft'])
            ->whereDoesntHave('variants')->whereRaw('stock <= COALESCE(low_stock_threshold, ?)', [$threshold])->orderBy('stock')->limit(100)->get();
        $variants = ProductVariant::query()->where('is_active', true)->where('stock', '<=', $threshold)
            ->whereHas('product', fn ($q) => $q->where('track_stock', true)->whereIn('status', ['active', 'draft']))->with('product')->orderBy('stock')->limit(100)->get();

        return view('admin.store.inventory', [
            'products' => $products,
            'variants' => $variants,
            'threshold' => $threshold,
            'movements' => StockMovement::query()->with(['product', 'variant', 'order', 'actor:id,name'])->latest('id')->paginate(40),
            'value' => (float) Product::query()->where('track_stock', true)->where('stock', '>', 0)->whereNotNull('cost_price')->selectRaw('SUM(stock * cost_price) as value')->value('value'),
        ]);
    }
}
