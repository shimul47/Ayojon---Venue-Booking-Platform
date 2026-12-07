<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Default platform data (required).
        $this->call([
            PlatformSettingSeeder::class,
            PermissionSeeder::class,
            CitySeeder::class,
            VenueLookupSeeder::class,
            RefundPolicySeeder::class,
        ]);

        // Demo accounts for development. Password for all: "password".
        $admin = User::factory()->superAdmin()->create(['name' => 'Admin', 'email' => 'admin@ayojon.test']);

        $mahin = User::factory()->moderator()->create(['name' => 'Mahin', 'email' => 'mahin@ayojon.test']);
        $mahin->permissions()->attach(
            Permission::whereIn('key', ['venues.moderate', 'reviews.moderate', 'users.manage', 'bookings.view', 'leads.manage', 'content.manage', 'reports.view'])->pluck('id'),
            ['granted_by' => $admin->id],
        );

        $karim = User::factory()->owner()->create(['name' => 'Karim Uddin', 'email' => 'karim@ayojon.test']);
        $karim->ownerProfile()->create([
            'business_name' => 'Karim Halls Ltd.',
            'business_phone' => $karim->phone,
            'address' => 'House 12, Road 45, Gulshan 2',
            'city_id' => City::where('slug', 'dhaka')->value('id'),
        ]);

        User::factory()->create(['name' => 'Rahim Uddin', 'email' => 'rahim@ayojon.test']);

        $this->call([DemoVenueSeeder::class, MoreDemoVenuesSeeder::class]);
    }
}
