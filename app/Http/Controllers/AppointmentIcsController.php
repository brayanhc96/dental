<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarFeedToken;
use App\Models\User;
use App\Services\IcsService;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AppointmentIcsController extends Controller
{
    public function __construct(private IcsService $ics) {}

    /** Descarga .ics de una cita; solo las que el usuario puede ver en su agenda. */
    public function appointment(Request $request, int $appointment): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $model = Appointment::query()
            ->visibleTo($user)
            ->with(['patient', 'dentist', 'room', 'service'])
            ->findOrFail($appointment);

        return $this->icsResponse($this->ics->forAppointment($model), 'cita-'.$model->id.'.ics');
    }

    /** Feed público por token (hash en BD, revocable). Citas de los últimos 30 días y los próximos 180. */
    public function feed(string $token): Response
    {
        $record = CalendarFeedToken::query()
            ->withoutGlobalScopes()
            ->where('token_hash', CalendarFeedToken::hash($token))
            ->whereNull('revoked_at')
            ->first();

        abort_if($record === null, 404);

        return ClinicContext::run((int) $record->clinic_id, function () use ($record): Response {
            $record->forceFill(['last_used_at' => now()])->save();

            $professional = User::query()->withoutGlobalScopes()->find($record->professional_id);
            abort_if($professional === null, 404);

            $appointments = Appointment::query()
                ->with(['patient', 'dentist', 'room', 'service'])
                ->where('dentist_id', $professional->id)
                ->where('status', '!=', AppointmentStatus::Cancelled)
                ->whereBetween('starts_at', [now()->subDays(30), now()->addDays(180)])
                ->orderBy('starts_at')
                ->get();

            return $this->icsResponse($this->ics->forFeed($appointments, 'Agenda '.$professional->name), 'agenda.ics');
        });
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $data = $request->validate([
            'professional_id' => ['required', 'integer'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $professional = User::query()->findOrFail($data['professional_id']);
        // Sin view_all solo se emite para uno mismo.
        abort_unless($user->can('appointments.view_all') || $professional->id === $user->id, 403);

        [, $plain] = CalendarFeedToken::issue($professional, $user, $data['label'] ?? null);

        return redirect()->route('appointments.feeds')
            ->with('feed_url', route('appointments.feed', ['token' => $plain]));
    }

    public function revokeToken(Request $request, int $token): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $record = CalendarFeedToken::query()->findOrFail($token);
        abort_unless($user->can('appointments.view_all') || $record->professional_id === $user->id, 403);

        $record->forceFill(['revoked_at' => ClinicClock::now()])->save();

        return redirect()->route('appointments.feeds')->with('status', 'Enlace revocado.');
    }

    private function icsResponse(string $body, string $filename): Response
    {
        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
