<?php

namespace Database\Factories;

use App\Enums\QuoteStatus;
use App\Models\Patient;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    protected $model = Quote::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_id' => 1,
            'patient_id' => Patient::factory(),
            'number' => 'PR-2026-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'version' => 1,
            'status' => QuoteStatus::Accepted,
            'total' => '108.00',
            'discount_total' => '0.00',
            'paid_total' => '0.00',
            'accepted_at' => now(),
        ];
    }

    public function accepted(string $total = '108.00'): static
    {
        return $this->state(fn () => [
            'status' => QuoteStatus::Accepted,
            'total' => $total,
            'paid_total' => '0.00',
            'accepted_at' => now(),
        ]);
    }
}
