<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Una orden de laboratorio cambió de estado (equivale a `lab_order.status_changed` de DentalPin).
 * Nadie lo escucha todavía; un módulo de avisos puede engancharse sin tocar laboratorio.
 */
final class LabOrderStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $clinicId,
        public readonly int $orderId,
        public readonly int $patientId,
        public readonly string $previousStatus,
        public readonly string $status,
        public readonly string $workType,
        public readonly ?string $toothReference,
    ) {}
}
