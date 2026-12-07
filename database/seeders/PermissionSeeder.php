<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permission::ALL as $key => [$label, $group]) {
            Permission::updateOrCreate(['key' => $key], compact('label', 'group'));
        }
    }
}
