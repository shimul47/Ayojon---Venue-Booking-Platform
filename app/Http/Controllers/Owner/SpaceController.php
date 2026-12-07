<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\SpaceRequest;
use App\Models\Space;
use App\Models\Venue;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SpaceController extends Controller
{
    public function create(Venue $venue): View
    {
        Gate::authorize('update', $venue);
        return view('owner.spaces.create', ['venue' => $venue, 'space' => new Space(['is_active' => true]), ...$this->commission($venue)]);
    }

    public function store(SpaceRequest $request, Venue $venue): RedirectResponse
    {
        Gate::authorize('update', $venue);
        DB::transaction(function () use ($request, $venue) {
            $space = $venue->spaces()->make($request->spaceData());
            $space->sort_order = ($venue->spaces()->max('sort_order') ?? 0) + 1;
            $space->save();
            $this->syncSlots($space, $request->slotsData());
            $venue->markChangedByOwner();
        });

        return redirect()->route('owner.venues.edit', $venue)->with('status', 'Space added.');
    }

    public function edit(Venue $venue, Space $space): View
    {
        Gate::authorize('update', $venue);
        $space->load('slots');
        return view('owner.spaces.edit', ['venue' => $venue, 'space' => $space, ...$this->commission($venue)]);
    }

    public function update(SpaceRequest $request, Venue $venue, Space $space): RedirectResponse
    {
        Gate::authorize('update', $venue);
        DB::transaction(function () use ($request, $venue, $space) {
            $space->update($request->spaceData());
            $this->syncSlots($space, $request->slotsData());
            $venue->markChangedByOwner();
        });
        return redirect()->route('owner.venues.edit', $venue)->with('status', '"'.$space->name.'" saved.');
    }

    public function destroy(Venue $venue, Space $space): RedirectResponse
    {
        Gate::authorize('update', $venue);
        $space->delete(); // soft delete; past bookings keep pointing to it
        $venue->markChangedByOwner();
        return back()->with('status', '"'.$space->name.'" was removed.');
    }

    /**
     * Save the slot rows from the form: update existing ones, create new ones, delete the rest.
     *
     * @param  array<int, array{id:?int, name:string, start_time:string, end_time:string, price:mixed, weekend_price:mixed, sort_order:int}>  $rows
     */
    private function syncSlots(Space $space, array $rows): void
    {
        $keepIds = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        // Delete removed slots first, so a new slot may reuse a removed slot's name.
        $space->slots()->whereNotIn('id', $keepIds)->delete();

        foreach ($rows as $row) {
            $data = collect($row)->except('id')->all();
            $existing = $row['id'] ? $space->slots()->whereKey($row['id'])->first() : null;
            $existing ? $existing->update($data) : $space->slots()->create($data);
        }
    }

    /** Commission info shown in the space editor. */
    private function commission(Venue $venue): array
    {
        return ['commissionRate' => $venue->commissionRate(), 'commissionDueDays' => Settings::commissionDueDays()];
    }
}
