<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se cerró una sesión del periodontograma (borrador → cerrada). Mismo contrato que DentalPin
 * `periodontogram.snapshot.closed`, para que otro módulo pueda engancharse sin tocar este.
 */
final class PeriodontogramSnapshotClosed
{
    use Dispatchable;

    /**
     * @param  array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int}  $indices
     */
    public function __construct(
        public readonly int $clinicId,
        public readonly int $patientId,
        public readonly int $snapshotId,
        public readonly int $closedBy,
        public readonly string $closedAt,
        public readonly array $indices,
    ) {}
}
