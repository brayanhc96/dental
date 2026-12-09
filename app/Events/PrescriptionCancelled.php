<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se anuló una receta (equivale a `prescription.cancelled` de DentalPin).
 */
final class PrescriptionCancelled
{
    use Dispatchable;

    public function __construct(
        public readonly int $clinicId,
        public readonly int $prescriptionId,
        public readonly int $patientId,
    ) {}
}
