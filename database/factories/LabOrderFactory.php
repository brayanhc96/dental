<?php

namespace Database\Factories;

use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Models\ExternalContact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LabOrder>
 */
class LabOrderFactory extends Factory
{
    protected $model = LabOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_type' => LabWorkType::Crown,
            'tooth_reference' => '1.6',
            'material' => 'Zirconia',
            'shade' => 'A2',
            'status' => LabOrderStatus::Sent,
            'sent_date' => ClinicClock::today(),
            'promised_date' => ClinicClock::today()->addDays(7),
            'cost' => '350.00',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (LabOrder $order): void {
            if ($order->patient_id === null) {
                $patient = Patient::factory()->create();
                $order->patient_id = $patient->id;
                $order->clinic_id = $patient->clinic_id;
            }
            if ($order->external_contact_id === null) {
                $clinicId = (int) ($order->clinic_id ?? 1);
                $lab = ExternalContact::factory()->create(['clinic_id' => $clinicId]);
                $order->external_contact_id = $lab->id;
                $order->clinic_id = $clinicId;
            }
        });
    }
}
