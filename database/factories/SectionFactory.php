<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(),
            'intro' => fake()->paragraph(),
            'user_id' => fake()->randomDigitNotNull(),
            'parent_id' => fake()->randomDigitNotNull(),
        ];
    }

    /**
     * The home section: the top of the section tree, with no parent.
     */
    public function home(): static
    {
        return $this->state(fn (array $attributes) => ['parent_id' => null]);
    }
}
