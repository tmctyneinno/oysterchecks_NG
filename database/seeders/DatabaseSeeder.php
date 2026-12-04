<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds a complete, realistic OysterChecks tenant.
     * Model events stay enabled on purpose: they derive KRI/ESG status,
     * audit-log hashes and other computed fields.
     */
    public function run(): void
    {
        $this->call([
            PlatformSeeder::class,   // business units, super admin, platform users, settings
            GrcDemoSeeder::class,    // every GRC module, from the web app's demo snapshot
            OperationsSeeder::class, // vetting, access reviews, programme, integrations, extra data
        ]);
    }
}
