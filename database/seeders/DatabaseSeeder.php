<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed reference data only — roles, permissions and illustrative
     * examination categories (Phase 3; no official syllabi or fake users).
     * Create the first Super Admin with
     * `php artisan app:create-super-admin` (see docs/IDENTITY.md).
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            ExaminationCategorySeeder::class,
            CommissionRuleSeeder::class,
            SubscriptionPlanSeeder::class,
            ContentSeeder::class,
        ]);
    }
}
