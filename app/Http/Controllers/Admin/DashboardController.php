<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VenueStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Permission;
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
            'paymentsToCheck' => $user->can('refunds.manage') ? Payment::where('needs_attention', true)->count() : null,
            'granted' => collect(Permission::ALL)->filter(fn ($p, string $key) => $user->hasPermission($key)),
        ]);
    }
}
