<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/** Illustrative institution subscription plans — admin-configurable. */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['name_en' => 'Free', 'name_ne' => 'नि:शुल्क', 'slug' => 'free', 'price' => 0,
             'duration_days' => 365, 'student_limit' => 50, 'teacher_limit' => 5,
             'features' => ['Up to 50 students', 'Up to 5 teachers', 'Groups, attendance and reports'], 'sort_order' => 1],
            ['name_en' => 'Starter', 'name_ne' => 'स्टार्टर', 'slug' => 'starter', 'price' => 9999,
             'duration_days' => 365, 'student_limit' => 200, 'teacher_limit' => 20,
             'features' => ['Up to 200 students', 'Up to 20 teachers', 'Everything in Free'], 'sort_order' => 2],
            ['name_en' => 'Professional', 'name_ne' => 'प्रोफेसनल', 'slug' => 'professional', 'price' => 24999,
             'duration_days' => 365, 'student_limit' => 1000, 'teacher_limit' => 100,
             'features' => ['Up to 1000 students', 'Up to 100 teachers', 'Everything in Starter', 'Priority support'], 'sort_order' => 3],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['slug' => $plan['slug']],
                [...$plan, 'currency' => 'NPR', 'is_active' => true]
            );
        }
    }
}
