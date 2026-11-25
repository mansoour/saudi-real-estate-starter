<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Models\Testimonial;
use App\Notifications\StaffAlerts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The public reviews page, and members' own review: stars, their words, their plan, shown
 * with their name or anonymously. Every new or changed review waits for staff approval.
 */
class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $shown = Testimonial::query()->shown()->with('user.memberProfile');

        return view('public.reviews', [
            'reviews' => (clone $shown)->paginate(18),
            'average' => round((float) (clone $shown)->whereNotNull('rating')->avg('rating'), 1),
            'count' => (clone $shown)->count(),
            'mine' => $request->user() ? Testimonial::query()->where('user_id', $request->user()->id)->first() : null,
        ]);
    }

    public function store(Request $request, Entitlements $entitlements): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'quote' => ['required', 'string', 'min:20', 'max:600'],
            'show_name' => ['boolean'],
            // Nothing is shown without the member's agreement.
            'consent' => ['accepted'],
        ], attributes: [
            'rating' => __('public.reviews.your_rating'),
            'quote' => __('public.reviews.your_words'),
            'consent' => __('public.reviews.consent_field'),
        ]);

        $review = Testimonial::query()->firstOrNew(['user_id' => $user->id]);
        $isNew = ! $review->exists;
        $review->fill([
            'plan_code' => $entitlements->planFor($user)?->code,
            'author_name' => $user->name,
            'show_name' => $request->boolean('show_name'),
            'quote' => [app()->getLocale() => trim($data['quote'])],
            'rating' => (int) $data['rating'],
            'locale' => app()->getLocale(),
            'consent_confirmed' => true,
            // A new or changed review is checked again before it shows.
            'status' => 'pending',
            'is_published' => false,
            'on_home' => $isNew ? false : $review->on_home,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'sort_order' => $review->sort_order ?? 0,
        ])->save();

        StaffAlerts::send('staff_new_review', ['name' => $user->publicName(), 'rating' => (int) $data['rating']], route('admin.testimonials.index', ['status' => 'pending']));

        return redirect()->route('reviews.index')->with('review', $isNew ? 'submitted' : 'updated');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Testimonial::query()->where('user_id', $request->user()->id)->delete();

        return redirect()->route('reviews.index')->with('review', 'deleted');
    }
}
