<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Notifications\StaffAlerts;
use App\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A member's review of a product they bought (once paid); it shows after staff approve it.
 * Writing again changes their review, which then waits for approval again.
 */
class ProductReviewController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless((bool) app(SettingsService::class)->get('store.reviews') && $product->isVisible(), 404);
        $user = $request->user();
        $order = $product->orderItems()->whereHas('order', fn ($q) => $q->where('user_id', $user->id)->whereIn('payment_status', ['paid', 'partially_refunded']))->latest('id')->first()?->order;
        if ($order === null) {
            return back()->withErrors(['review' => __('store.errors.review_not_bought')]);
        }
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        ProductReview::query()->updateOrCreate(['product_id' => $product->id, 'user_id' => $user->id], [...$data, 'order_id' => $order->id, 'status' => 'pending']);
        StaffAlerts::send('staff_product_review', ['product' => (string) $product->localized('name'), 'name' => $user->name, 'rating' => $data['rating']], route('admin.store.reviews.index'));

        return redirect()->to($product->url().'#reviews')->with('review-status', 'sent');
    }
}
