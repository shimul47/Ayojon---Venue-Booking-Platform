<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\OwnerProfileRequest;
use App\Models\City;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('owner.profile.edit', [
            'profile' => $request->user()->ownerProfile()->firstOrNew([], ['business_name' => $request->user()->name]),
            'cities' => City::active()->pluck('name', 'id'),
        ]);
    }

    public function update(OwnerProfileRequest $request): RedirectResponse
    {
        $profile = $request->user()->ownerProfile()->firstOrNew();
        $profile->fill($request->safe()->except('logo'));

        if ($request->hasFile('logo')) {
            if ($profile->logo) {
                Storage::disk('public')->delete($profile->logo);
            }
            $profile->logo = $request->file('logo')->store('logos', 'public');
        }

        $profile->save();
        return back()->with('status', 'Business profile saved.');
    }
}
