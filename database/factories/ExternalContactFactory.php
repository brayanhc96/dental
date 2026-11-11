<?php

namespace Database\Factories;

use App\Enums\ExternalContactType;
use App\Models\ExternalContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExternalContact>
 */
class ExternalContactFactory extends Factory
{
    protected $model = ExternalContact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_id' => 1,
            'name' => fake()->company().' Lab',
            'contact_type' => ExternalContactType::Lab,
            'phone' => '+51'.fake()->numerify('9########'),
            'email' => fake()->safeEmail(),
            'address' => fake()->streetAddress(),
            'notes' => null,
            'is_active' => true,
        ];
    }
}
