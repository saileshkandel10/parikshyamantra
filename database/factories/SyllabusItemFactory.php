<?php

namespace Database\Factories;

use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SyllabusItem> */
class SyllabusItemFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['syllabus_version_id' => SyllabusVersion::factory(), 'title_en' => 'Item '.$n, 'title_ne' => 'बुँदा '.$n, 'is_active' => true, 'sort_order' => 0];
    }
}
