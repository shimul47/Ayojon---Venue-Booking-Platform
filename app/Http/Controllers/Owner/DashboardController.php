<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BookingStatus;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('owner.dashboard', [
            'profile' => $request->user()->ownerProfile,
            'overdue' => $request->user()->commissions()->overdue()->sum('amount'),
            'needsAccount' => $request->user()->payoutAccount()->doesntExist() && $request->user()->payouts()->exists(),
            'followUps' => Lead::forOwner($request->user())->followUpDue()->count(),
            'newLeads' => Lead::forOwner($request->user())->where('status', LeadStatus::New)->count(),
            'pendingRequests' => Booking::forOwner($request->user())->where('status', BookingStatus::Pending)->count(),
        ]);
    }
}
