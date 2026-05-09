<?php

namespace Database\Factories;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomType>
 */
class RoomTypeFactory extends Factory
{
    protected $model = RoomType::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement([
                'Studio',
                'Loft One Bedroom',
                'Loft Two Bedroom',
                'Executive Suite',
            ]).' '.fake()->unique()->numerify('##'),
            'beds' => fake()->numberBetween(0, 3),
            'baths' => fake()->numberBetween(1, 2),
            'area_sqm' => fake()->numberBetween(24, 85),
            'base_price' => fake()->numberBetween(4500, 14500),
            'description' => fake()->sentence(),
            'charges' => [],
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 20),
        ];
    }
}
