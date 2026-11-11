<?php

namespace App\Http\Controllers;

use App\Models\LabOrder;
use App\Models\User;
use App\Services\LabOrderPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class LabOrderPdfController extends Controller
{
    public function __invoke(LabOrder $labOrder, LabOrderPdfService $pdf): Response
    {
        Gate::authorize('download', $labOrder);

        $user = request()->user();
        abort_unless($user instanceof User, 403);

        return $pdf->download($labOrder, $user);
    }
}
