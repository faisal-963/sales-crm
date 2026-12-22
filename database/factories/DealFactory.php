<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Deal;
use App\Models\Stage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Deal> */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'owner_id' => fn (array $attributes) => Company::findOrFail($attributes['company_id'])->owner_id,
            'title' => fake()->words(3, true),
            'value' => 100_000, // 1,000.00
            'stage' => 'new',
        ];
    }

    public function stage(string $stage): static
    {
        return $this->state(['stage' => $stage, 'closed_at' => in_array($stage, Stage::CLOSED, true) ? now() : null]);
    }
}
