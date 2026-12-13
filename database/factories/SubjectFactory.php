<?php

namespace Database\Factories;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subject> */
class SubjectFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['name_en' => 'Subject '.$n, 'name_ne' => 'विषय '.$n, 'slug' => 'subject-'.$n, 'is_active' => true, 'sort_order' => 0];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
