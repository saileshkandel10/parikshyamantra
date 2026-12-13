<?php

namespace Database\Factories;

use App\Models\ExamOrganization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExamOrganization> */
class ExamOrganizationFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['name_en' => 'Exam Organization '.$n, 'name_ne' => 'परीक्षा संस्था '.$n, 'slug' => 'exam-organization-'.$n, 'type' => 'government', 'is_active' => true, 'sort_order' => 0];
    }
}
