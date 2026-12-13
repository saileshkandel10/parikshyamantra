<?php

namespace Database\Factories;

use App\Models\SyllabusVersion;
use App\Models\Examination;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SyllabusVersion> */
class SyllabusVersionFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['examination_id' => Examination::factory(), 'title_en' => 'Syllabus '.$n, 'title_ne' => 'पाठ्यक्रम '.$n, 'version_label' => 'v'.$n, 'status' => 'draft', 'is_current' => false, 'is_active' => true, 'sort_order' => 0];
    }

    public function publishedCurrent(): static
    {
        return $this->state(fn () => ['status' => 'published', 'is_current' => true, 'published_at' => now()]);
    }
}
