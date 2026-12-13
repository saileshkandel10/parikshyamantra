<?php

namespace Database\Factories;

use App\Models\ExaminationReference;
use App\Models\Examination;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExaminationReference> */
class ExaminationReferenceFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999999);
        return ['referenceable_type' => 'examination', 'referenceable_id' => Examination::factory(), 'title_en' => 'Reference '.$n, 'title_ne' => 'सन्दर्भ '.$n, 'type' => 'website', 'url' => 'https://example.com/reference-'.$n, 'is_active' => true, 'sort_order' => 0];
    }
}
