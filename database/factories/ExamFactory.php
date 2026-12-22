<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Exam> */
class ExamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'exam_tier_id' => ExamTier::factory(),
            'name' => 'Exam '.$this->faker->unique()->numerify('####'),
            'code' => strtoupper($this->faker->lexify('???')).$this->faker->numerify('###'),
            'description' => $this->faker->sentence(),
            'cost' => $this->faker->randomElement([10000, 15000, 25000]),
            'currency' => 'NGN',
            'is_active' => true,
            'sort_order' => $this->faker->numberBetween(1, 10),
        ];
    }
}
