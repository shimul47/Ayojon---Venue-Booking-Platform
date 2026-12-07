<?php

namespace Database\Seeders;

use App\Enums\VenueStatus;
use App\Models\Amenity;
use App\Models\City;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use Illuminate\Database\Seeder;

/** "Grand Celebration Hall" from the wireframes, owned by the demo owner Karim. */
class DemoVenueSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::where('email', 'karim@ayojon.test')->firstOrFail();

        $venue = new Venue([
            'category_id' => VenueCategory::where('slug', 'convention-hall')->value('id'),
            'city_id' => City::where('slug', 'dhaka')->value('id'),
            'name' => 'Grand Celebration Hall',
            'area' => 'Gulshan 2',
            'address' => 'House 12, Road 45, Gulshan 2',
            'contact_phone' => '01711000000',
            'description' => 'A spacious convention hall in Gulshan 2 with three spaces for weddings, receptions and corporate events. In-house catering, ample parking and full generator backup.',
            'house_rules' => "Music until 11 PM.\nNo outside caterers.",
        ]);
        $venue->owner_id = $owner->id;
        $venue->status = VenueStatus::Approved;
        $venue->reviewed_at = now();
        $venue->save();

        $venue->amenities()->sync(Amenity::whereIn('slug', [
            'parking', 'air-conditioning', 'generator-backup', 'in-house-catering', 'stage', 'bridal-room', 'sound-system', 'wheelchair-access',
        ])->pluck('id'));

        $venue->spaces()->create([
            'name' => 'Hall A', 'capacity_min' => 200, 'capacity_max' => 500, 'booking_mode' => 'full_day',
            'base_price' => 45000, 'weekend_price' => 55000,
            'down_payment_type' => 'percent', 'down_payment_value' => 20, 'sort_order' => 1,
        ]);

        $hallB = $venue->spaces()->create([
            'name' => 'Hall B', 'capacity_min' => 50, 'capacity_max' => 150, 'booking_mode' => 'slot',
            'down_payment_type' => 'percent', 'down_payment_value' => 20, 'sort_order' => 2,
        ]);
        $hallB->slots()->createMany([
            ['name' => 'Morning', 'start_time' => '09:00:00', 'end_time' => '13:00:00', 'price' => 15000, 'weekend_price' => 18000, 'sort_order' => 1],
            ['name' => 'Evening', 'start_time' => '17:00:00', 'end_time' => '23:00:00', 'price' => 20000, 'weekend_price' => 25000, 'sort_order' => 2],
        ]);

        $venue->spaces()->create([
            'name' => 'Rooftop', 'capacity_min' => 30, 'capacity_max' => 120, 'booking_mode' => 'hourly',
            'base_price' => 4000, 'weekend_price' => 5000, 'open_time' => '16:00:00', 'close_time' => '24:00:00',
            'min_hours' => 3, 'max_hours' => 8,
            'down_payment_type' => 'fixed', 'down_payment_value' => 3000, 'sort_order' => 3,
        ]);
    }
}
