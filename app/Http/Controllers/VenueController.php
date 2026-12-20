<?php

namespace App\Http\Controllers;

use App\Models\RefundPolicyRule;
use App\Models\Venue;
use App\Support\AvailabilityCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class VenueController extends Controller
{
    public function show(Request $request, Venue $venue): View
    {
        $venue->load([
            'owner.ownerProfile', 'city', 'category', 'amenities', 'media',
            'spaces' => fn ($q) => $q->where('is_active', true),
            'spaces.slots' => fn ($q) => $q->where('is_active', true),
        ]);

        abort_unless(Gate::allows('view', $venue), 404);
        $user = $request->user();

        $calendarSpace = $venue->spaces->firstWhere('id', $request->integer('space')) ?? $venue->spaces->first();
        $calendar = $calendarSpace
            ? AvailabilityCalendar::build($calendarSpace, AvailabilityCalendar::month($request->query('month')))
            : null;

        $reviews = $venue->reviews()->visible()->with('customer')->latest('id')
            ->paginate(5, pageName: 'reviews')->withQueryString()->fragment('reviews');

        return view('venues.show', [
            'reviews' => $reviews,
            'ratingCounts' => $venue->review_count > 0
                ? $venue->reviews()->visible()->toBase()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating')
                : collect(),
            'venue' => $venue,
            'calendarSpace' => $calendarSpace,
            'calendar' => $calendar,
            'fromPrice' => $venue->spaces->map->cheapestTotal()->filter()->min(),
            'refundRules' => RefundPolicyRule::active()->get(),
            'saved' => $user?->isCustomer() && $user->wishlist()->whereKey($venue->id)->exists(),
        ]);
    }
}
