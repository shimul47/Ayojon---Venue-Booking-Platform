<?php

namespace App\Http\Controllers;

use App\Enums\BookingMode;
use App\Models\Amenity;
use App\Models\City;
use App\Models\VenueCategory;
use App\Queries\VenueSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;


class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $preset = $user?->isCustomer() ? $user->preset : null;
        $input = $request->query();

        $presetApplied = false;
        if ($preset?->is_active && ! $request->boolean('filtered') && ! VenueSearch::hasFilters($input)) {
            $input = $preset->toQuery();
            $presetApplied = true;
        }
        if (! $user && $request->boolean('from_preset')) {
            $presetApplied = true;
        }
        $filters = VenueSearch::clean($input);
        $sort = VenueSearch::cleanSort($request->query('sort'));
        $venues = VenueSearch::query($filters, $sort)
            ->with(['city', 'cover', 'spaces' => fn ($q) => $q->where('is_active', true)])
            ->paginate(12)
            ->withQueryString();
        $cities = City::active()->orderBy('name')->pluck('name', 'id');
        $categories = VenueCategory::active()->orderBy('name')->pluck('name', 'id');
        $amenities = Amenity::active()->orderBy('name')->pluck('name', 'id');
        return view('home', [
            'venues' => $venues,
            'filters' => $filters,
            'sort' => $sort,
            'cities' => $cities,
            'categories' => $categories,
            'amenities' => $amenities,
            'modes' => collect(BookingMode::cases())->mapWithKeys(fn (BookingMode $m) => [$m->value => $m->label()]),
            'preset' => $preset,
            'presetApplied' => $presetApplied,
            'presetChips' => $presetApplied ? VenueSearch::describe($filters, $cities, $categories, $amenities) : [],
            'savedIds' => $user?->isCustomer() ? $user->wishlist()->pluck('venues.id')->all() : [],
        ]);
    }
}
