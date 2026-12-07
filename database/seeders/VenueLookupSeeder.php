<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\VenueCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Venue categories and amenities (admins can edit them later under "Pages and content"). */
class VenueLookupSeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['Convention hall', 'Rooftop', 'Restaurant', 'Resort', 'Community centre'];
        foreach ($categories as $i => $name) {
            VenueCategory::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'sort_order' => $i]);
        }

        $amenities = [
            'Parking', 'Air conditioning', 'Generator backup', 'In-house catering', 'Stage', 'Bridal room',
            'Sound system', 'Projector', 'Wheelchair access', 'Prayer room', 'Wi-Fi', 'Lift',
        ];
        foreach ($amenities as $name) {
            Amenity::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }
    }
}
