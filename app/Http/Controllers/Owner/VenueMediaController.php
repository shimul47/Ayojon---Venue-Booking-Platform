<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Models\VenueMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class VenueMediaController extends Controller
{
    public function store(Request $request, Venue $venue): RedirectResponse
    {
        Gate::authorize('update', $venue);
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:20480'],
            'caption' => ['nullable', 'string', 'max:255'],
            'space_id' => ['nullable', 'integer', 'in:'.$venue->spaces()->pluck('id')->implode(',')],
        ], [
            'files.required' => 'Choose at least one photo or video.',
            'files.*.mimes' => 'Only JPG, PNG or WebP photos and MP4 or WebM videos.',
            'files.*.max' => 'Each file can be at most 20 MB.',
        ]);

        DB::transaction(function () use ($request, $venue) {
            $order = (int) $venue->media()->max('sort_order');
            $hasCover = $venue->media()->where('is_cover', true)->exists();

            foreach ($request->file('files') as $file) {
                $isImage = str_starts_with((string) $file->getMimeType(), 'image/');

                $venue->media()->create([
                    'space_id' => $request->input('space_id'),
                    'type' => $isImage ? 'image' : 'video',
                    'path' => $file->store("venues/{$venue->id}", 'public'),
                    'caption' => $request->input('caption'),
                    'is_cover' => $isImage && ! $hasCover,
                    'sort_order' => ++$order,
                ]);

                $hasCover = $hasCover || $isImage;
            }

            $venue->markChangedByOwner();
        });

        return back()->with('status', count($request->file('files')).' file(s) uploaded.');
    }

    public function cover(Venue $venue, VenueMedia $media): RedirectResponse
    {
        Gate::authorize('update', $venue);
        abort_if($media->isVideo(), 422, 'A video cannot be the cover.');

        DB::transaction(function () use ($venue, $media) {
            $venue->media()->update(['is_cover' => false]);
            $media->update(['is_cover' => true]);
            $venue->markChangedByOwner();
        });

        return back()->with('status', 'Cover photo changed.');
    }

    public function destroy(Venue $venue, VenueMedia $media): RedirectResponse
    {
        Gate::authorize('update', $venue);
        DB::transaction(function () use ($venue, $media) {
            $media->delete(); 
            if ($media->is_cover) {
                $venue->media()->where('type', 'image')->first()?->update(['is_cover' => true]);
            }

            $venue->markChangedByOwner();
        });
        return back()->with('status', 'File deleted.');
    }
}
