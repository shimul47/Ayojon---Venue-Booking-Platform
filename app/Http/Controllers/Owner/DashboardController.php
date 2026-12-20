<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BookingStatus;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Lead;
use App\Queries\BookingReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const LIST = 5;

    public function __invoke(Request $request): View
    {
        $owner = $request->user();
        $today = CarbonImmutable::today();
        $pending = fn () => Booking::forOwner($owner)->where('status', BookingStatus::Pending);
        $upcoming = fn () => Booking::forOwner($owner)->where('status', BookingStatus::Confirmed)->whereDate('booking_date', '>=', $today);
        $rating = $owner->venues()->toBase()->selectRaw('sum(review_count) as reviews, sum(avg_rating * review_count) as stars')->first();

        return view('owner.dashboard', [
            'profile' => $owner->ownerProfile,
            'overdue' => $owner->commissions()->overdue()->sum('amount'),
            'needsAccount' => $owner->payoutAccount()->doesntExist() && $owner->payouts()->exists(),
            'followUps' => Lead::forOwner($owner)->followUpDue()->count(),
            'newLeads' => Lead::forOwner($owner)->where('status', LeadStatus::New)->count(),
            'pendingCount' => $pending()->count(),
            'pending' => $pending()->with(['customer', 'venue', 'space', 'slot'])->orderBy('respond_by')->limit(self::LIST)->get(),
            'upcomingCount' => $upcoming()->count(),
            'upcoming' => $upcoming()->with(['customer', 'venue', 'space', 'slot'])->orderBy('booking_date')->orderBy('start_time')->limit(self::LIST)->get(),
            'year' => (new BookingReport($today->startOfYear(), $today->endOfYear()->startOfDay(), $owner))->totals(),
            'months' => BookingReport::aroundToday($owner)->months(),
            'reviewCount' => (int) $rating->reviews,
            'rating' => $rating->reviews > 0 ? round($rating->stars / $rating->reviews, 1) : null,
        ]);
    }
}
