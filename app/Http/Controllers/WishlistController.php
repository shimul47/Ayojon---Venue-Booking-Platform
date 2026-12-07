<?php

namespace App\Http\Controllers;

use App\Models\Venue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        $venues = $request->user()->wishlist()
            ->publiclyVisible()
            ->with([
                'city', 'cover',
                'spaces' => fn ($q) => $q->where('is_active', true),
                'spaces.slots' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderByPivot('created_at', 'desc')
            ->paginate(12);

        // "From ৳..." on the cards: same rule as the search page.
        $venues->getCollection()->each(fn (Venue $venue) => $venue->from_price = $venue->spaces->map->cheapestTotal()->filter()->min());

        return view('wishlist.index', ['venues' => $venues]);
    }

    public function toggle(Request $request, Venue $venue): JsonResponse|RedirectResponse
    {
        abort_unless($venue->isPubliclyVisible(), 404);
        $changes = $request->user()->wishlist()->toggle($venue->id);
        $saved = $changes['attached'] !== [];

        if ($request->expectsJson()) {
            return response()->json(['saved' => $saved]);
        }
        return back()->with('status', $saved ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
    }
}
