<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass the reported content with ->for($post, 'reportable').
 *
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * Define the model's default state: a new, anonymous report.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reason' => fake()->randomElement(array_keys(Report::REASONS)),
            'details' => fake()->optional()->sentence(),
            'status' => ReportStatus::New,
        ];
    }

    public function underReview(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ReportStatus::UnderReview]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ReportStatus::Closed]);
    }
}
