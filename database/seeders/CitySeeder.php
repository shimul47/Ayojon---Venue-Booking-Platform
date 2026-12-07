<?php

namespace Database\Seeders;

use App\Models\City;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        $cities = [
            'Dhaka' => 'Dhaka',
            'Chattogram' => 'Chattogram',
            "Cox's Bazar" => 'Chattogram',
            'Cumilla' => 'Chattogram',
            'Sylhet' => 'Sylhet',
            'Khulna' => 'Khulna',
            'Rajshahi' => 'Rajshahi',
            'Barishal' => 'Barishal',
            'Rangpur' => 'Rangpur',
            'Mymensingh' => 'Mymensingh',
        ];

        foreach ($cities as $name => $division) {
            City::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'division' => $division]);
        }
    }
}
