<?php

namespace App\Http\Controllers\Owner;

use App\Exceptions\SlotTakenException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\BlockRequest;
use App\Models\AvailabilityBlock;
use App\Support\AvailabilityCalendar;
use App\Support\Occupancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AvailabilityController extends Controller
{
    public function index(Request $request): View
    {
        $venues = $request->user()->venues()->with('spaces.slots')->orderBy('name')->get();
        $venue = $venues->firstWhere('id', $request->integer('venue')) ?? $venues->first();
        $space = $venue?->spaces->firstWhere('id', $request->integer('space')) ?? $venue?->spaces->first();
        $month = AvailabilityCalendar::month($request->query('month'));

        return view('owner.availability.index', [
            'venues' => $venues,
            'venue' => $venue,
            'space' => $space,
            'calendar' => $space ? AvailabilityCalendar::build($space, $month) : null,
            'blocks' => $space
                ? $space->availabilityBlocks()->whereDate('block_date', '>=', today())->orderBy('block_date')->orderBy('start_time')->get()
                : collect(),
            // Clicking a day in the calendar fills the block form with that date.
            'selectedDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : null,
        ]);
    }

    public function store(BlockRequest $request): RedirectResponse
    {
        $space = $request->space();
        try {
            DB::transaction(function () use ($request, $space) {
                $block = AvailabilityBlock::create($request->blockData());
                Occupancy::lock($space, $block->block_date, $block->units(), blockId: $block->id);
            });
        } catch (SlotTakenException) {
            return back()->withInput()->withErrors([
                'date' => 'Part of this time is already blocked or requested by a customer. Pick a free time, or remove the existing block first.',
            ]);
        }

        return redirect()->route('owner.calendar', [
            'venue' => $space->venue_id, 'space' => $space->id, 'month' => substr($request->input('date'), 0, 7),
        ])->with('status', 'Blocked. Customers can no longer request this time.');
    }

    public function destroy(Request $request, AvailabilityBlock $block): RedirectResponse
    {
        $block->load('space.venue');
        abort_unless($block->space->venue->owner_id === $request->user()->id, 403);
        $block->delete(); 
        return back()->with('status', 'Block removed. The time is available again.');
    }
}
