<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('owner.dashboard', [
            'profile' => $request->user()->ownerProfile,
            'pendingRequests' => Booking::forOwner($request->user())->where('status', BookingStatus::Pending)->count(),
        ]);
    }
}
