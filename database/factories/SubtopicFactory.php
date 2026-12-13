<?php

namespace Database\Factories;

use App\Models\Subtopic;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subtopic> */
class SubtopicFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['topic_id' => Topic::factory(), 'name_en' => 'Subtopic '.$n, 'name_ne' => 'उपशीर्षक '.$n, 'slug' => 'subtopic-'.$n, 'is_active' => true, 'sort_order' => 0];
    }
}
