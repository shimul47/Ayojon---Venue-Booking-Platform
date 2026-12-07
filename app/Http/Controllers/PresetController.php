<?php

namespace App\Http\Controllers;

use App\Enums\BookingMode;
use App\Http\Requests\PresetRequest;
use App\Models\Amenity;
use App\Models\City;
use App\Models\CustomerPreset;
use App\Models\VenueCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;


class PresetController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        abort_if($user && ! $user->isCustomer(), 403, 'Presets are for customer accounts.');
        return view('preset.edit', [
            'preset' => $user?->preset,
            'cities' => City::active()->orderBy('name')->pluck('name', 'id'),
            'categories' => VenueCategory::active()->orderBy('name')->pluck('name', 'id'),
            'amenities' => Amenity::active()->orderBy('name')->pluck('name', 'id'),
            'modes' => collect(BookingMode::cases())->mapWithKeys(fn (BookingMode $m) => [$m->value => $m->label()]),
            'eventTypes' => CustomerPreset::EVENT_TYPES,
        ]);
    }

    public function update(PresetRequest $request): RedirectResponse
    {
        $request->user()->preset()->updateOrCreate([], $request->presetData());
        return redirect()->route('home')->with('status', 'Preset saved. Showing venues that match it.');
    }

    public function toggle(Request $request): RedirectResponse
    {
        $preset = $request->user()->preset;
        abort_unless($preset, 404);
        $preset->update(['is_active' => ! $preset->is_active]);
        return redirect()->route('home')->with('status', $preset->is_active ? 'Preset turned on.' : 'Preset turned off. Showing all venues.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->preset()->delete();
        return redirect()->route('home')->with('status', 'Preset deleted.');
    }
}
