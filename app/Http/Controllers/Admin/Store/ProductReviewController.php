<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Notifications\MemberNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Product reviews: approve or reject them, and reply in the store's name. A product's rating
 * counts approved reviews only.
 */
class ProductReviewController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ProductReview::STATUSES, true) ? $request->query('status') : 'pending';

        return view('admin.store.reviews.index', [
            'reviews' => ProductReview::query()->where('status', $status)->with(['product', 'user:id,name,email'])->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'pending' => ProductReview::query()->where('status', 'pending')->count(),
        ]);
    }

    public function update(Request $request, ProductReview $review): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(ProductReview::STATUSES)], 'reply' => ['nullable', 'string', 'max:2000']]);
        $replied = filled($data['reply'] ?? null) && $data['reply'] !== $review->reply;
        $review->update(['status' => $data['status'], 'reply' => $data['reply'] ?? null]);
        self::recount($review->product);
        $this->audit->record('store.review_'.$data['status'], $review, ['product' => $review->product_id]);
        if ($replied && $review->status === 'approved') {
            $review->user?->notify(new MemberNotification('review_reply', ['product' => (string) $review->product?->localized('name')], $review->product?->url().'#reviews'));
        }

        return back()->with('status', 'saved');
    }

    public function destroy(ProductReview $review): RedirectResponse
    {
        $product = $review->product;
        $review->delete();
        self::recount($product);

        return back()->with('status', 'deleted');
    }

    /** The product's average and count of approved reviews. */
    public static function recount(?Product $product): void
    {
        if ($product === null) {
            return;
        }
        $approved = ProductReview::query()->where('product_id', $product->id)->where('status', 'approved');
        $count = (clone $approved)->count();
        $product->forceFill(['rating_count' => $count, 'rating_average' => $count > 0 ? round((float) (clone $approved)->avg('rating'), 2) : null])->saveQuietly();
    }
}
