<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::$auditingEnabled = false;

        $values = array_merge(Setting::DEFAULTS, [
            'store_name' => 'HEIM Café',
            'store_address' => 'Peace Avenue, Santan St., Bangkal, Davao City, Philippines',
            'store_contact' => '0917 842 1950',
            'store_tin' => '418-293-605-00000',
            'table_count' => '8',
        ]);

        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Setting::$auditingEnabled = true;
    }
}
