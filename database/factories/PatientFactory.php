<?php

namespace Database\Factories;

use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_id' => 1,
            'clinical_record_number' => 'HC-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'document_type' => IdentityDocumentType::Dni,
            'document_number' => (string) fake()->unique()->numerify('########'),
            'first_names' => fake()->firstName(),
            'paternal_surname' => fake()->lastName(),
            'maternal_surname' => fake()->lastName(),
            'sex' => Sex::Female,
            'birth_date' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'phone_e164' => '+519'.fake()->numerify('########'),
            'whatsapp_opt_in' => true,
            'do_not_contact' => false,
            'portal_enabled' => true,
            'status' => PatientStatus::Active,
            'data_consent_at' => now(),
        ];
    }

    public function prospect(): static
    {
        return $this->state(fn () => [
            'status' => PatientStatus::Prospect,
            'birth_date' => null,
        ]);
    }

    public function minor(): static
    {
        return $this->state(fn () => [
            'birth_date' => now()->subYears(10)->toDateString(),
            'guardian_name' => fake()->name(),
            'guardian_relationship' => 'madre',
        ]);
    }
}
