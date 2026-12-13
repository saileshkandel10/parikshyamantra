<?php

namespace Database\Factories;

use App\Models\ExamLevel;
use App\Models\Examination;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExamLevel> */
class ExamLevelFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['examination_id' => Examination::factory(), 'type' => 'level', 'name_en' => 'Level '.$n, 'name_ne' => 'तह '.$n, 'slug' => 'level-'.$n, 'is_active' => true, 'sort_order' => 0];
    }
}
