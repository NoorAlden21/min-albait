<?php

namespace Database\Seeders;

use App\Support\DefaultAppSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AppSettingsSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('app_settings')->insertOrIgnore(DefaultAppSettings::rows());
    }
}
