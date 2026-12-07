<?php

namespace App\Http\Controllers\Owner;

use App\Enums\VenueStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\VenueRequest;
use App\Models\Amenity;
use App\Models\City;
use App\Models\Venue;
use App\Models\VenueCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class VenueController extends Controller
{
    public function index(Request $request): View
    {
        $venues = $request->user()->venues()
            ->with(['category', 'city', 'cover'])
            ->withCount('spaces')
            ->latest()
            ->get();

        return view('owner.venues.index', compact('venues'));
    }

    public function create(): View
    {
        return view('owner.venues.create', $this->formOptions());
    }

    public function store(VenueRequest $request): RedirectResponse
    {
        $venue = DB::transaction(function () use ($request) {
            $venue = new Venue($request->venueData());
            $venue->owner_id = $request->user()->id;
            $venue->save(); // status defaults to draft
            $venue->amenities()->sync($request->input('amenities', []));
            return $venue;
        });
        return redirect()->route('owner.venues.edit', $venue)
            ->with('status', 'Venue saved as a draft. Now add photos and at least one space, then submit it for approval.');
    }

    public function edit(Venue $venue): View
    {
        Gate::authorize('update', $venue);
        $venue->load(['spaces.slots', 'media.space', 'amenities']);
        return view('owner.venues.edit', ['venue' => $venue, ...$this->formOptions()]);
    }

    public function update(VenueRequest $request, Venue $venue): RedirectResponse
    {
        Gate::authorize('update', $venue);
        DB::transaction(function () use ($request, $venue) {
            $venue->update($request->venueData());
            $venue->amenities()->sync($request->input('amenities', []));
            $venue->markChangedByOwner();
        });
        if ($request->input('action') === 'submit') {
            return $this->submit($venue);
        }
        return back()->with('status', $venue->status === VenueStatus::Pending
            ? 'Changes saved. They will be public after an admin approves them.'
            : 'Changes saved.');
    }

    public function destroy(Venue $venue): RedirectResponse
    {
        Gate::authorize('delete', $venue);
        $venue->delete(); // soft delete
        return redirect()->route('owner.venues.index')->with('status', '"'.$venue->name.'" was deleted.');
    }

    private function submit(Venue $venue): RedirectResponse
    {
        $problems = $venue->submissionProblems();
        if ($problems !== []) {
            return back()->with('error', 'Not submitted yet: '.implode(' ', $problems));
        }
        $venue->submitForApproval();
        return back()->with('status', 'Submitted for approval. We will let you know when an admin has reviewed it.');
    }

    private function formOptions(): array
    {
        return [
            'categories' => VenueCategory::active()->pluck('name', 'id'),
            'cities' => City::active()->pluck('name', 'id'),
            'amenities' => Amenity::active()->get(),
        ];
    }
}
