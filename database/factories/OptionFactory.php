<?php

namespace Database\Factories;

use App\Models\Option;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Option>
 */
class OptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = 'app';
        $sequence = fake()->unique()->numberBetween(100, 999999);

        return [
            'id' => "{$key}:{$sequence}",
            'key' => $key,
            'label' => fake()->words(2, true),
            'semantic' => '',
            'sort' => 0,
            'archived' => false,
            'category' => null,
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived' => true]);
    }
}
