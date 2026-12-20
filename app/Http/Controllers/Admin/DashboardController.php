<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeadStatus;
use App\Enums\PayoutStatus;
use App\Enums\VenueStatus;
use App\Http\Controllers\Controller;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Permission;
use App\Models\Prospect;
use App\Models\Review;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('admin.dashboard', [
            'pendingVenues' => $user->can('venues.moderate') ? Venue::where('status', VenueStatus::Pending)->count() : null,
            'reportedReviews' => $user->can('reviews.moderate') ? Review::reported()->count() : null,
            'newProspects' => $user->can('leads.manage') ? Prospect::where('status', LeadStatus::New)->count() : null,
            'paymentsToCheck' => $user->can('refunds.manage') ? Payment::where('needs_attention', true)->count() : null,
            'readyPayouts' => $user->can('payouts.manage') ? Payout::where('status', PayoutStatus::Ready)->count() : null,
            'overdueCommissions' => $user->can('payouts.manage') ? Commission::overdue()->count() : null,
            'granted' => collect(Permission::ALL)->filter(fn ($p, string $key) => $user->hasPermission($key)),
        ]);
    }
}
