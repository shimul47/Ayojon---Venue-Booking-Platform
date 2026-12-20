<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Reviews of the owner's venues: one public reply each, and reporting bad ones. */
class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $mine = fn () => Review::visible()->whereHas('venue', fn ($venue) => $venue->withTrashed()->where('owner_id', $request->user()->id));
        $tabs = ['all' => $mine, 'unanswered' => fn () => $mine()->whereNull('owner_reply')];
        $tab = $request->query('tab') === 'unanswered' ? 'unanswered' : 'all';

        return view('owner.reviews.index', [
            'tab' => $tab,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'venues' => $request->user()->venues()->where('review_count', '>', 0)->orderBy('name')->get(),
            'reviews' => $tabs[$tab]()->with(['venue', 'customer', 'booking'])->latest('id')->paginate(10)->withQueryString(),
        ]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('answer', $review);
        $text = $this->text($request, 'reply_'.$review->id, 2, 1000, 'Write your reply.');

        return $review->reply($text)
            ? back()->with('status', 'Your reply is public now.')
            : back()->with('error', 'This review already has a reply, or was removed.');
    }

    public function report(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('answer', $review);
        $reason = $this->text($request, 'report_'.$review->id, 10, 255, 'Tell us what is wrong with this review.');

        return $review->report($reason)
            ? back()->with('status', 'Thank you. An admin will check this review.')
            : back()->with('error', 'This review was already reported or removed.');
    }

    /** The page has a form per review, so the field names end with the review id. */
    private function text(Request $request, string $field, int $min, int $max, string $message): string
    {
        return $request->validate(
            [$field => ['required', 'string', "min:$min", "max:$max"]],
            [$field.'.required' => $message, $field.'.min' => "Please write at least $min characters.", $field.'.max' => "At most $max characters."],
        )[$field];
    }
}
