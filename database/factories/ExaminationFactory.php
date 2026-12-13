<?php

namespace Database\Factories;

use App\Models\Examination;
use App\Models\ExaminationCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Examination> */
class ExaminationFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['examination_category_id' => ExaminationCategory::factory(), 'name_en' => 'Examination '.$n, 'name_ne' => 'परीक्षा '.$n, 'slug' => 'examination-'.$n, 'mode' => 'offline', 'is_active' => true, 'sort_order' => 0];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
