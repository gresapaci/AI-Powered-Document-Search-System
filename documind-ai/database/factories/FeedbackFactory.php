<?php

namespace Database\Factories;

use App\Models\Feedback;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Feedback> */
class FeedbackFactory extends Factory
{
    protected $model = Feedback::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'rating' => fake()->numberBetween(1, 5),
            'category' => fake()->randomElement(array_keys(config('feedback.categories'))),
            'message' => fake()->sentence(12),
            'status' => 'new',
        ];
    }
}
