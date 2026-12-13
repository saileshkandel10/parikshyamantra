<?php

namespace Database\Factories;

use App\Models\Topic;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Topic> */
class TopicFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['subject_id' => Subject::factory(), 'name_en' => 'Topic '.$n, 'name_ne' => 'शीर्षक '.$n, 'slug' => 'topic-'.$n, 'is_active' => true, 'sort_order' => 0];
    }
}
