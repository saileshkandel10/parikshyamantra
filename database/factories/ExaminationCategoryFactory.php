<?php

namespace Database\Factories;

use App\Models\ExaminationCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExaminationCategory> */
class ExaminationCategoryFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['name_en' => 'Category '.$n, 'name_ne' => 'वर्ग '.$n, 'slug' => 'category-'.$n, 'is_active' => true, 'sort_order' => 0];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
