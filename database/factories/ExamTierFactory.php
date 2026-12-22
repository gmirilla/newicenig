<?php

namespace Database\Factories;

use App\Models\ExamTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExamTier> */
class ExamTierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Tier '.$this->faker->unique()->numerify('####'),
            'description' => $this->faker->sentence(),
            'is_active' => true,
            'sort_order' => $this->faker->numberBetween(1, 10),
        ];
    }
}
