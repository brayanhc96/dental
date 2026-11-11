<?php

namespace App\Services;

use App\Models\LabOrder;
use App\Models\User;
use App\Support\ClinicClock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

final class LabOrderPdfService
{
    public function download(LabOrder $order, User $actor): Response
    {
        $order->load(['patient', 'laboratory', 'treatmentPlan', 'creator']);

        $filename = sprintf('orden-lab-%s-%s.pdf', $order->id, $order->patient->clinical_record_number ?? $order->patient_id);

        return Pdf::loadView('pdf.lab-order', [
            'order' => $order,
            'actor' => $actor,
            'generatedAt' => ClinicClock::now(),
        ])->setPaper('a4')->download($filename);
    }
}
