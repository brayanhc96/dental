<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se emitió una receta (equivale a `prescription.issued` de DentalPin).
 * Nadie lo escucha todavía; la línea de tiempo del paciente puede engancharse sin tocar recetas.
 */
final class PrescriptionIssued
{
    use Dispatchable;

    public function __construct(
        public readonly int $clinicId,
        public readonly int $prescriptionId,
        public readonly int $patientId,
    ) {}
}
