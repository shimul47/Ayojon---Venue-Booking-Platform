<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VenueStatus;
use App\Http\Controllers\Controller;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VenueApprovalController extends Controller
{
    private const TABS = ['pending', 'approved', 'rejected', 'suspended'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), self::TABS, true) ? $request->query('status') : 'pending';

        $venues = Venue::query()
            ->where('status', $tab)
            ->with(['owner.ownerProfile', 'category', 'city', 'cover', 'spaces:id,venue_id,capacity_min,capacity_max'])
            ->withCount(['spaces', 'media as photos_count' => fn (Builder $q) => $q->where('type', 'image')])
            ->withExists(['activityLogs as was_approved_before' => fn (Builder $q) => $q->where('action', 'venue.approved')])
            ->orderBy($tab === 'pending' ? 'updated_at' : 'reviewed_at', $tab === 'pending' ? 'asc' : 'desc') // oldest request first
            ->paginate(10)
            ->withQueryString();

        $counts = Venue::query()->whereIn('status', self::TABS)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.venues.index', compact('venues', 'counts', 'tab'));
    }

    public function show(Venue $venue): View
    {
        $venue->load(['owner.ownerProfile', 'category', 'city', 'amenities', 'media.space', 'spaces.slots', 'activityLogs.actor']);
        return view('admin.venues.show', compact('venue'));
    }

    public function approve(Request $request, Venue $venue): RedirectResponse
    {
        $venue->approve($request->user());
        return back()->with('status', '"'.$venue->name.'" is approved and now public.');
    }

    public function reject(Request $request, Venue $venue): RedirectResponse
    {
        $reason = $this->reason($request, $venue);
        $venue->reject($request->user(), $reason);

        return back()->with('status', '"'.$venue->name.'" was rejected. The owner can see your reason.');
    }

    public function suspend(Request $request, Venue $venue): RedirectResponse
    {
        $reason = $this->reason($request, $venue);
        $venue->suspend($request->user(), $reason);
        return back()->with('status', '"'.$venue->name.'" is suspended and hidden from customers.');
    }

    public function reactivate(Request $request, Venue $venue): RedirectResponse
    {
        $venue->reactivate($request->user());
        return back()->with('status', '"'.$venue->name.'" is public again.');
    }

    private function reason(Request $request, Venue $venue): string
    {
        $field = 'reason_'.$venue->id;
        return $request->validate(
            [$field => ['required', 'string', 'min:5', 'max:255']],
            [$field.'.required' => 'Write a reason for the owner.', $field.'.min' => 'Write a reason for the owner.'],
        )[$field];
    }
}
