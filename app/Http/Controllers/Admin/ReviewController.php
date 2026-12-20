<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Reports from owners: keep the review or remove it. */
class ReviewController extends Controller
{
    private const CHANGED = 'Someone already decided about this review. Please check it again.';

    public function index(Request $request): View
    {
        $tabs = [
            'reported' => fn () => Review::reported(),
            'visible' => fn () => Review::visible(),
            'removed' => fn () => Review::where('status', ReviewStatus::Removed),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'reported';

        return view('admin.reviews.index', [
            'tab' => $tab,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'reviews' => $tabs[$tab]()->with(['venue.owner.ownerProfile', 'customer', 'booking', 'moderatedBy'])
                ->when($tab === 'reported', fn ($q) => $q->orderBy('reported_at'), fn ($q) => $q->latest('id')) // oldest report first
                ->paginate(10)->withQueryString(),
        ]);
    }

    public function keep(Request $request, Review $review): RedirectResponse
    {
        return $review->keep($request->user())
            ? back()->with('status', 'The review stays. The owner was told.')
            : back()->with('error', self::CHANGED);
    }

    public function remove(Request $request, Review $review): RedirectResponse
    {
        $field = 'reason_'.$review->id;
        $reason = $request->validate(
            [$field => ['required', 'string', 'min:5', 'max:255']],
            [$field.'.required' => 'Write a reason for the customer.', $field.'.min' => 'Write a reason for the customer.'],
        )[$field];

        return $review->remove($request->user(), $reason)
            ? back()->with('status', 'The review is hidden and no longer counts. The customer was told.')
            : back()->with('error', self::CHANGED);
    }

    public function restore(Request $request, Review $review): RedirectResponse
    {
        return $review->restore($request->user())
            ? back()->with('status', 'The review is public again.')
            : back()->with('error', self::CHANGED);
    }
}
