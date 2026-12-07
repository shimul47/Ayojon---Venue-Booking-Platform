<?php

namespace Database\Seeders;

use App\Enums\VenueStatus;
use App\Models\Amenity;
use App\Models\City;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Models\VenueMedia;
use Database\Seeders\Support\DemoImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ten more approved demo venues across Bangladesh, each with 4–5 pictures.
 *
 * Pictures: real photos from database/seeders/images/<category-slug>/ (jpg, jpeg, png, webp) when that
 * folder has any; otherwise generated illustrations (Support\DemoImage).
 * Safe to run again: venues that already exist are skipped.
 *
 *   php artisan db:seed --class=MoreDemoVenuesSeeder
 */
class MoreDemoVenuesSeeder extends Seeder
{
    private const SCENES = [
        'convention-hall' => 'hall',
        'rooftop' => 'rooftop',
        'restaurant' => 'restaurant',
        'resort' => 'resort',
        'community-centre' => 'community',
    ];

    public function run(): void
    {
        $owners = [
            'karim' => $this->owner('Karim Uddin', 'karim@ayojon.test', 'Karim Halls Ltd.', 'dhaka'),
            'nusrat' => $this->owner('Nusrat Jahan', 'nusrat@ayojon.test', 'Bay & Hills Hospitality', 'chattogram'),
            'tanvir' => $this->owner('Tanvir Ahmed', 'tanvir@ayojon.test', 'Surma Events', 'sylhet'),
        ];

        foreach ($this->venues() as $index => $data) {
            if (Venue::withTrashed()->where('slug', Str::slug($data['name']))->exists()) {
                $this->command?->line("  skipped (exists): {$data['name']}");

                continue;
            }

            $venue = new Venue([
                'category_id' => VenueCategory::where('slug', $data['category'])->value('id'),
                'city_id' => City::where('slug', $data['city'])->value('id'),
                'name' => $data['name'],
                'area' => $data['area'],
                'address' => $data['address'],
                'contact_phone' => $data['phone'],
                'description' => $data['description'],
                'house_rules' => $data['rules'],
            ]);
            $venue->owner_id = $owners[$data['owner']]->id;
            $venue->status = VenueStatus::Approved;
            $venue->reviewed_at = now();
            $venue->is_featured = $data['featured'] ?? false;
            $venue->save();

            $venue->amenities()->sync(Amenity::whereIn('slug', $data['amenities'])->pluck('id'));

            foreach ($data['spaces'] as $order => $space) {
                $slots = $space['slots'] ?? [];
                unset($space['slots']);
                $created = $venue->spaces()->create([...$space, 'sort_order' => $order + 1]);
                foreach ($slots as $slotOrder => $slot) {
                    $created->slots()->create([...$slot, 'sort_order' => $slotOrder + 1]);
                }
            }

            $this->addPictures($venue, $data['category'], $data['captions'], $index);
            $this->command?->line("  added: {$data['name']}");
        }

        // The original demo venue gets pictures too, if it has none.
        $grand = Venue::where('slug', 'grand-celebration-hall')->first();
        if ($grand && $grand->media()->doesntExist()) {
            $this->addPictures($grand, 'convention-hall', ['Hall A set for a wedding', 'Stage and backdrop', 'Hall B', 'Rooftop at night'], 99);
            $this->command?->line('  pictures added: Grand Celebration Hall');
        }
    }

    private function owner(string $name, string $email, string $business, string $city): User
    {
        $user = User::where('email', $email)->first()
            ?? User::factory()->owner()->create(['name' => $name, 'email' => $email]); // password: "password"

        if (! $user->ownerProfile) {
            $user->ownerProfile()->create([
                'business_name' => $business,
                'business_phone' => $user->phone,
                'city_id' => City::where('slug', $city)->value('id'),
            ]);
        }

        return $user;
    }

    /** First picture is the cover. */
    private function addPictures(Venue $venue, string $category, array $captions, int $index): void
    {
        $photos = $this->photosFor($category);

        foreach ($captions as $n => $caption) {
            if ($photos !== []) {
                $source = $photos[($index * 3 + $n) % count($photos)];
                $path = "venues/{$venue->id}/demo-{$n}.".strtolower(pathinfo($source, PATHINFO_EXTENSION));
                Storage::disk('public')->put($path, File::get($source));
            } else {
                // Rooftop shots also appear at halls and restaurants, so mix scenes a little.
                $scene = $n === 3 && $category === 'convention-hall' ? 'rooftop' : self::SCENES[$category];
                $path = "venues/{$venue->id}/demo-{$n}.svg";
                Storage::disk('public')->put($path, DemoImage::svg($scene, $index + $n, $venue->slug));
            }

            VenueMedia::create([
                'venue_id' => $venue->id,
                'type' => 'image',
                'path' => $path,
                'caption' => $caption,
                'is_cover' => $n === 0,
                'sort_order' => $n,
            ]);
        }
    }

    /** @return string[] real photo files for the category, if any were added */
    private function photosFor(string $category): array
    {
        $dir = database_path("seeders/images/$category");
        if (! is_dir($dir)) {
            return [];
        }

        return collect(File::files($dir))
            ->filter(fn ($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
            ->map->getPathname()->sort()->values()->all();
    }

    private function venues(): array
    {
        $percent = fn (int $value) => ['down_payment_type' => 'percent', 'down_payment_value' => $value];
        $fixed = fn (int $value) => ['down_payment_type' => 'fixed', 'down_payment_value' => $value];

        return [
            [
                'name' => 'Shapla Convention Centre', 'category' => 'convention-hall', 'city' => 'dhaka', 'owner' => 'karim', 'featured' => true,
                'area' => 'Mirpur 10', 'address' => 'Plot 7, Road 3, Section 10, Mirpur', 'phone' => '01711000011',
                'description' => "One of Mirpur's largest wedding venues, with a grand hall for up to 800 guests and a smaller hall for holud and akdh. Chandeliers, a full stage and in-house Bangladeshi and Mughlai catering.",
                'rules' => "Music until 11 PM.\nDecoration by approved decorators only.\nNo fireworks inside the building.",
                'amenities' => ['parking', 'air-conditioning', 'generator-backup', 'in-house-catering', 'stage', 'bridal-room', 'sound-system', 'lift', 'prayer-room'],
                'spaces' => [
                    ['name' => 'Grand Hall', 'capacity_min' => 300, 'capacity_max' => 800, 'booking_mode' => 'full_day', 'base_price' => 85000, 'weekend_price' => 110000, ...$percent(25)],
                    ['name' => 'Shapla Hall', 'capacity_min' => 80, 'capacity_max' => 250, 'booking_mode' => 'slot', ...$percent(20), 'slots' => [
                        ['name' => 'Lunch', 'start_time' => '11:00:00', 'end_time' => '16:00:00', 'price' => 30000, 'weekend_price' => 38000],
                        ['name' => 'Dinner', 'start_time' => '18:00:00', 'end_time' => '23:00:00', 'price' => 40000, 'weekend_price' => 50000],
                    ]],
                ],
                'captions' => ['Grand Hall set for a wedding reception', 'Stage and floral backdrop', 'Shapla Hall', 'Dinner setup', 'Entrance lobby'],
            ],
            [
                'name' => 'Skyline Rooftop Lounge', 'category' => 'rooftop', 'city' => 'dhaka', 'owner' => 'karim', 'featured' => true,
                'area' => 'Banani', 'address' => 'Level 14, Road 11, Banani', 'phone' => '01711000012',
                'description' => 'An open-air rooftop with a view over Banani and Gulshan lake. Ideal for birthdays, engagement parties and corporate evenings. String lights, lounge seating and a covered bar area for rainy days.',
                'rules' => "Open until midnight.\nNo glass on the parapet.\nSmoking only in the marked corner.",
                'amenities' => ['lift', 'sound-system', 'wi-fi', 'generator-backup', 'in-house-catering'],
                'spaces' => [
                    ['name' => 'Open Deck', 'capacity_min' => 20, 'capacity_max' => 120, 'booking_mode' => 'hourly', 'base_price' => 6000, 'weekend_price' => 7500,
                        'open_time' => '16:00:00', 'close_time' => '24:00:00', 'min_hours' => 3, 'max_hours' => 8, ...$fixed(5000)],
                    ['name' => 'Covered Lounge', 'capacity_min' => 10, 'capacity_max' => 40, 'booking_mode' => 'hourly', 'base_price' => 3000,
                        'open_time' => '12:00:00', 'close_time' => '24:00:00', 'min_hours' => 2, 'max_hours' => 6, ...$fixed(2000)],
                ],
                'captions' => ['Open Deck at sunset', 'String lights after dark', 'Lounge seating', 'City view'],
            ],
            [
                'name' => 'Nodir Paar Restaurant', 'category' => 'restaurant', 'city' => 'dhaka', 'owner' => 'karim',
                'area' => 'Dhanmondi', 'address' => 'House 21, Road 8/A, Dhanmondi', 'phone' => '01711000013',
                'description' => 'A warm family restaurant by Dhanmondi Lake with a private dining room for small celebrations, office lunches and family dinners. Set menus from ৳850 per guest.',
                'rules' => "Outside food not allowed (cake is fine).\nPrivate room must be cleared 30 minutes after the slot ends.",
                'amenities' => ['air-conditioning', 'in-house-catering', 'wi-fi', 'wheelchair-access'],
                'spaces' => [
                    ['name' => 'Private Dining Room', 'capacity_min' => 10, 'capacity_max' => 50, 'booking_mode' => 'slot', ...$percent(30), 'slots' => [
                        ['name' => 'Lunch', 'start_time' => '12:00:00', 'end_time' => '16:00:00', 'price' => 8000, 'weekend_price' => 10000],
                        ['name' => 'Dinner', 'start_time' => '18:30:00', 'end_time' => '22:30:00', 'price' => 12000, 'weekend_price' => 15000],
                    ]],
                    ['name' => 'Whole Restaurant', 'capacity_min' => 40, 'capacity_max' => 120, 'booking_mode' => 'full_day', 'base_price' => 60000, 'weekend_price' => 75000, ...$percent(30)],
                ],
                'captions' => ['Main dining area', 'Private Dining Room', 'Evening lights', 'Table setting'],
            ],
            [
                'name' => 'Mohanagar Community Centre', 'category' => 'community-centre', 'city' => 'dhaka', 'owner' => 'karim',
                'area' => 'Uttara Sector 7', 'address' => 'Road 18, Sector 7, Uttara', 'phone' => '01711000014',
                'description' => 'An affordable community centre for weddings, aqiqah, milad and family events. Large hall, separate dining area and a big courtyard. Cooking space available for your own cooks.',
                'rules' => "Own cooks allowed in the kitchen area.\nMusic until 10 PM.\nHall must be left clean.",
                'amenities' => ['parking', 'generator-backup', 'stage', 'prayer-room', 'wheelchair-access'],
                'spaces' => [
                    ['name' => 'Main Hall', 'capacity_min' => 100, 'capacity_max' => 400, 'booking_mode' => 'slot', ...$percent(20), 'slots' => [
                        ['name' => 'Day', 'start_time' => '10:00:00', 'end_time' => '16:00:00', 'price' => 18000, 'weekend_price' => 22000],
                        ['name' => 'Night', 'start_time' => '17:00:00', 'end_time' => '23:00:00', 'price' => 22000, 'weekend_price' => 28000],
                    ]],
                ],
                'captions' => ['Front of the building', 'Main Hall', 'Courtyard', 'Dining area'],
            ],
            [
                'name' => 'Bay View Resort', 'category' => 'resort', 'city' => 'coxs-bazar', 'owner' => 'nusrat', 'featured' => true,
                'area' => 'Kolatoli', 'address' => 'Marine Drive, Kolatoli, Cox\'s Bazar', 'phone' => '01811000021',
                'description' => 'A beachside resort for destination weddings and company retreats. Sea-facing lawn, poolside dinners and a ballroom. Rooms for guests can be arranged with the resort directly.',
                'rules' => "Beach lawn events end at 10 PM.\nNo loud music by the pool after 9 PM.",
                'amenities' => ['parking', 'air-conditioning', 'generator-backup', 'in-house-catering', 'stage', 'sound-system', 'wi-fi', 'bridal-room'],
                'spaces' => [
                    ['name' => 'Beach Lawn', 'capacity_min' => 100, 'capacity_max' => 600, 'booking_mode' => 'full_day', 'base_price' => 150000, 'weekend_price' => 180000, ...$percent(30)],
                    ['name' => 'Ocean Ballroom', 'capacity_min' => 80, 'capacity_max' => 300, 'booking_mode' => 'slot', ...$percent(25), 'slots' => [
                        ['name' => 'Afternoon', 'start_time' => '12:00:00', 'end_time' => '17:00:00', 'price' => 60000, 'weekend_price' => 70000],
                        ['name' => 'Evening', 'start_time' => '18:00:00', 'end_time' => '23:00:00', 'price' => 80000, 'weekend_price' => 95000],
                    ]],
                    ['name' => 'Poolside', 'capacity_min' => 20, 'capacity_max' => 80, 'booking_mode' => 'hourly', 'base_price' => 9000,
                        'open_time' => '10:00:00', 'close_time' => '22:00:00', 'min_hours' => 2, 'max_hours' => 6, ...$fixed(8000)],
                ],
                'captions' => ['Pool and beach', 'Beach Lawn', 'Poolside evening', 'Ocean Ballroom', 'Sunset from the lawn'],
            ],
            [
                'name' => 'Port City Convention Hall', 'category' => 'convention-hall', 'city' => 'chattogram', 'owner' => 'nusrat',
                'area' => 'GEC Circle', 'address' => '1450 CDA Avenue, GEC Circle', 'phone' => '01811000022',
                'description' => 'A modern convention hall in the heart of Chattogram for weddings, seminars and product launches. Two halls that can be combined, LED wall and projector.',
                'rules' => "Events end by 11 PM.\nOutside catering allowed with a service charge.",
                'amenities' => ['parking', 'air-conditioning', 'generator-backup', 'stage', 'sound-system', 'projector', 'lift', 'wi-fi'],
                'spaces' => [
                    ['name' => 'Karnaphuli Hall', 'capacity_min' => 200, 'capacity_max' => 700, 'booking_mode' => 'full_day', 'base_price' => 70000, 'weekend_price' => 90000, ...$percent(20)],
                    ['name' => 'Seminar Room', 'capacity_min' => 20, 'capacity_max' => 100, 'booking_mode' => 'hourly', 'base_price' => 3500,
                        'open_time' => '09:00:00', 'close_time' => '21:00:00', 'min_hours' => 2, 'max_hours' => 10, ...$percent(25)],
                ],
                'captions' => ['Karnaphuli Hall', 'Stage', 'Reception setup', 'Rooftop terrace'],
            ],
            [
                'name' => 'Khulshi Hill Rooftop', 'category' => 'rooftop', 'city' => 'chattogram', 'owner' => 'nusrat',
                'area' => 'Khulshi', 'address' => 'Road 2, Khulshi Residential Area', 'phone' => '01811000023',
                'description' => 'A rooftop terrace on the hills of Khulshi with views of the city and the port lights. Perfect for engagement parties, birthdays and small receptions.',
                'rules' => "Ends at midnight.\nMaximum 4 decoration staff during setup.",
                'amenities' => ['lift', 'sound-system', 'generator-backup'],
                'spaces' => [
                    ['name' => 'Terrace', 'capacity_min' => 15, 'capacity_max' => 90, 'booking_mode' => 'hourly', 'base_price' => 4500, 'weekend_price' => 5500,
                        'open_time' => '15:00:00', 'close_time' => '24:00:00', 'min_hours' => 3, 'max_hours' => 9, ...$fixed(4000)],
                ],
                'captions' => ['Terrace at dusk', 'City lights', 'Seating area', 'Decorated for an engagement'],
            ],
            [
                'name' => 'Tea Valley Resort', 'category' => 'resort', 'city' => 'sylhet', 'owner' => 'tanvir', 'featured' => true,
                'area' => 'Khadimnagar', 'address' => 'Airport Road, Khadimnagar', 'phone' => '01911000031',
                'description' => 'A green resort between tea gardens, 20 minutes from Sylhet city. Garden lawn for weddings, a pool for day events and cottages for overnight guests.',
                'rules' => "Garden events end at 10 PM.\nPlease respect the neighbouring tea estates: no fireworks.",
                'amenities' => ['parking', 'generator-backup', 'in-house-catering', 'stage', 'wi-fi', 'prayer-room'],
                'spaces' => [
                    ['name' => 'Garden Lawn', 'capacity_min' => 80, 'capacity_max' => 400, 'booking_mode' => 'full_day', 'base_price' => 95000, 'weekend_price' => 120000, ...$percent(25)],
                    ['name' => 'Pool Deck', 'capacity_min' => 10, 'capacity_max' => 60, 'booking_mode' => 'hourly', 'base_price' => 5000,
                        'open_time' => '09:00:00', 'close_time' => '20:00:00', 'min_hours' => 3, 'max_hours' => 8, ...$fixed(5000)],
                ],
                'captions' => ['Pool and gardens', 'Garden Lawn', 'Cottages', 'Pool Deck', 'Evening by the pool'],
            ],
            [
                'name' => 'Surma Community Centre', 'category' => 'community-centre', 'city' => 'sylhet', 'owner' => 'tanvir',
                'area' => 'Zindabazar', 'address' => 'Lamabazar Road, Zindabazar', 'phone' => '01911000032',
                'description' => 'A well-kept community centre in central Sylhet for weddings, walima and family programmes at a fair price. Separate seating areas for women available.',
                'rules' => "Music until 10 PM.\nOwn cooks allowed.",
                'amenities' => ['generator-backup', 'stage', 'prayer-room', 'parking'],
                'spaces' => [
                    ['name' => 'Hall', 'capacity_min' => 100, 'capacity_max' => 350, 'booking_mode' => 'full_day', 'base_price' => 25000, 'weekend_price' => 32000, ...$fixed(5000)],
                ],
                'captions' => ['Front view', 'Hall', 'Stage area', 'Courtyard'],
            ],
            [
                'name' => 'Silk City Banquet', 'category' => 'convention-hall', 'city' => 'rajshahi', 'owner' => 'tanvir',
                'area' => 'Shaheb Bazar', 'address' => 'Zero Point, Shaheb Bazar', 'phone' => '01911000033',
                'description' => "Rajshahi's elegant banquet hall for weddings and receptions, with rich interiors, chandeliers and a separate bridal room.",
                'rules' => "Events end at 11 PM.\nNo outside caterers.",
                'amenities' => ['parking', 'air-conditioning', 'generator-backup', 'in-house-catering', 'stage', 'bridal-room', 'sound-system'],
                'spaces' => [
                    ['name' => 'Banquet Hall', 'capacity_min' => 150, 'capacity_max' => 500, 'booking_mode' => 'slot', ...$percent(20), 'slots' => [
                        ['name' => 'Lunch', 'start_time' => '11:00:00', 'end_time' => '16:00:00', 'price' => 35000, 'weekend_price' => 42000],
                        ['name' => 'Dinner', 'start_time' => '17:30:00', 'end_time' => '23:00:00', 'price' => 45000, 'weekend_price' => 55000],
                    ]],
                ],
                'captions' => ['Banquet Hall', 'Wedding stage', 'Dinner tables', 'Terrace'],
            ],
        ];
    }
}
