<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    /** The customer reviews a completed booking. */
    public function store(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $page = redirect()->route('bookings.show', $booking);
        if (Gate::denies('review', $booking)) {
            return $page->with('error', 'This booking can\'t be reviewed, or you already did.');
        }

        $data = $request->validate([
            'rating' => ['required', Rule::in(array_keys(Review::RATINGS))],
            'comment' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['rating.required' => 'Choose a rating.', 'comment.required' => 'Tell others how it was.']);

        return Review::post($booking, (int) $data['rating'], $data['comment'])
            ? $page->with('status', 'Thank you! Your review is now on the venue page.')
            : $page->with('error', 'This booking can\'t be reviewed, or you already did.');
    }
}
