<?php

namespace Database\Seeders;

use App\Http\Controllers\Admin\AccountController;
use App\Models\Admin;
use App\Models\BusinessUnit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class PlatformSeeder extends Seeder
{
    public const BUSINESS_UNITS = [
        ['Retail Banking', 'RETAIL', 'Personal current accounts, savings and cards.'],
        ['Payments', 'PAY', 'Domestic and cross-border payment services.'],
        ['Corporate Banking', 'CORP', 'Lending, trade finance and treasury for corporate clients.'],
        ['Technology', 'TECH', 'Infrastructure, engineering and information security.'],
        ['Operations', 'OPS', 'Service centres, onboarding and back-office processing.'],
        ['People', 'PEOPLE', 'Human resources, recruitment and learning.'],
        ['Group Finance', 'FIN', 'Financial control, regulatory reporting and treasury.'],
    ];

    /** Demo job titles for the web app's demo personas. */
    private const TITLES = [
        'CRO' => 'Chief Risk Officer', 'CCO' => 'Chief Compliance Officer', 'MLRO' => 'Money Laundering Reporting Officer',
        'AML_ANALYST' => 'Financial Crime Analyst', 'COMPLIANCE_OFFICER' => 'Compliance Officer', 'AUDIT' => 'Head of Internal Audit',
        'CISO' => 'Chief Information Security Officer', 'HR' => 'HR Director', 'BU_MANAGER' => 'Business Unit Manager',
        'BOARD' => 'Non-Executive Director', 'ADMIN' => 'Platform Administrator',
    ];

    public function run(): void
    {
        foreach (self::BUSINESS_UNITS as [$name, $code, $description]) {
            BusinessUnit::updateOrCreate(['code' => $code], ['name' => $name, 'description' => $description, 'active' => true]);
        }

        Admin::updateOrCreate(['email' => env('ADMIN_EMAIL', 'admin@oysterchecks.com')], [
            'name' => env('ADMIN_NAME', 'Super Admin'),
            'password' => env('ADMIN_PASSWORD', 'Oyster@Admin2026'),
            'phone' => '+44 20 7946 0000',
            'is_active' => true,
        ]);

        // Same personas and demo password as the OysterChecks web app.
        $units = BusinessUnit::pluck('id', 'name');
        $users = json_decode(file_get_contents(database_path('seeders/data/users.json')), true);

        foreach ($users as $i => $u) {
            (new User)->forceFill([
                'id' => $u['id'],
                'name' => $u['name'],
                'email' => $u['email'],
                'role' => $u['role'],
                'business_unit_id' => $u['businessUnit'] ? $units[$u['businessUnit']] ?? null : null,
                'job_title' => self::TITLES[$u['role']] ?? null,
                'password' => 'OysterDemo!2026',
                'email_verified_at' => now(),
                'mfa_enabled' => $i % 4 !== 3,
                'active' => true,
                'last_login_at' => now()->subHours(($i * 7) % 90),
            ])->save();
        }

        Setting::put(AccountController::defaults());
    }
}
