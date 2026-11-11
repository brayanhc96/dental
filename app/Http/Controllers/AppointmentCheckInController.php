<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\User;
use App\Services\CheckInQrService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AppointmentCheckInController extends Controller
{
    public function __construct(private CheckInQrService $qr) {}

    /** Pantalla con el QR (o el enlace) de la cita, para mostrar al paciente. */
    public function show(Request $request, int $appointment): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $model = Appointment::query()->visibleTo($user)->with(['patient', 'dentist'])->findOrFail($appointment);
        $url = $this->qr->url($model);

        return view('appointments.qr', ['appointment' => $model, 'url' => $url, 'svg' => $this->qr->svg($url)]);
    }

    /** Destino del QR: URL firmada + sesión de recepción con appointments.manage. */
    public function scan(Request $request, int $appointment): RedirectResponse
    {
        abort_unless($request->user()?->can('appointments.manage'), 403);

        $model = Appointment::query()->with('patient')->findOrFail($appointment);
        $result = $this->qr->checkIn($model);
        $name = $result['appointment']->patient?->full_name ?? 'Paciente';

        return redirect()->route('waiting-room.panel')->with(
            'status',
            $result['already'] ? $name.' ya estaba registrado.' : $name.' llegó y pasó a la sala de espera.',
        );
    }
}
