<?php

namespace App\Http\Controllers\Api\Public;

use App\Exceptions\PublicBookingException;
use App\Http\Controllers\Controller;
use App\Models\IdempotencyKey;
use App\Models\OnlineBookingRequest;
use App\Services\OnlineBookingService;
use App\Support\Captcha\CaptchaVerifier;
use App\Support\ClinicClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Reservas públicas (M12): POST con idempotencia, consulta y cancelación con token. */
class BookingController extends Controller
{
    private const SCOPE = 'public-booking';

    public function store(Request $request, OnlineBookingService $bookings, CaptchaVerifier $captcha): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if ($key === '') {
            return $this->error(400, 'idempotency_key_missing', 'Falta el encabezado Idempotency-Key.');
        }
        if (! Str::isUuid($key)) {
            return $this->error(400, 'idempotency_key_missing', 'El encabezado Idempotency-Key debe ser un UUID v4.');
        }

        $body = $request->all();
        $hash = hash('sha256', $this->canonical($body));

        $stored = IdempotencyKey::query()->where('scope', self::SCOPE)->where('key', $key)->first();
        if ($stored !== null && Carbon::parse($stored->expires_at)->isFuture()) {
            if (hash_equals($stored->request_hash, $hash)) {
                return response()->json($stored->response_body, $stored->response_status);
            }

            return $this->error(422, 'idempotency_key_reused', 'Esta solicitud ya se usó con otros datos.');
        }

        // Honeypot: un campo oculto que los humanos no llenan. Respuesta genérica, sin motivo.
        if (filled($body['website'] ?? null)) {
            return $this->validationFailed(['website' => ['Revisa los datos enviados.']]);
        }

        if (! $captcha->verify(is_string($body['captcha_token'] ?? null) ? $body['captcha_token'] : null, $request->ip())) {
            return $this->error(403, 'captcha_failed', 'No pudimos verificar que no eres un robot. Intenta de nuevo.');
        }

        $validator = Validator::make($body, $this->rules(), $this->messages());
        if ($validator->fails()) {
            return $this->validationFailed($validator->errors()->toArray());
        }

        $docKey = 'booking-doc:'.sha1(($body['patient']['document_type'] ?? '').':'.($body['patient']['document_number'] ?? ''));
        if (RateLimiter::tooManyAttempts($docKey, 3)) {
            return $this->tooMany(RateLimiter::availableIn($docKey));
        }

        try {
            $result = $bookings->book($body, $request->ip(), $request->userAgent());
        } catch (PublicBookingException $exception) {
            $payload = ['code' => $exception->errorCode, 'message' => $exception->getMessage()] + $exception->extra;
            if ($exception->extra !== []) {
                $payload['alternatives'] = array_map(fn (array $slot) => $slot, $exception->extra['alternatives'] ?? []);
            }

            return response()->json($payload, $exception->status);
        }

        RateLimiter::hit($docKey, 86400);

        $appointment = $result['appointment'];
        $dentist = $appointment->dentist;
        $service = $appointment->service;
        $data = [
            'code' => $result['request']->code,
            'status' => 'received',
            'start' => $appointment->starts_at->setTimezone(ClinicClock::timezone())->toIso8601String(),
            'end' => $appointment->ends_at->setTimezone(ClinicClock::timezone())->toIso8601String(),
            'dentist' => $dentist?->name,
            'service' => $service?->name,
            'manage_token' => $result['token'],
            'whatsapp_url' => $this->whatsappUrl($result['request']->code),
            'message' => 'Recibimos tu solicitud. Te confirmaremos por WhatsApp.',
        ];

        $response = ['data' => $data];
        IdempotencyKey::query()->updateOrCreate(
            ['scope' => self::SCOPE, 'key' => $key],
            [
                'request_hash' => $hash,
                'response_status' => 201,
                'response_body' => $response,
                'expires_at' => now()->addHours((int) config('public_api.idempotency_ttl_hours', 24)),
            ],
        );

        return response()->json($response, 201);
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $booking = $this->booking($code, (string) $request->header('X-Booking-Token', ''));
        if ($booking === null) {
            return $this->notFound();
        }

        return response()->json(['data' => $this->summary($booking)]);
    }

    public function cancel(Request $request, string $code, OnlineBookingService $bookings): JsonResponse
    {
        $booking = $this->booking($code, (string) $request->header('X-Booking-Token', ''));
        if ($booking === null) {
            return $this->notFound();
        }

        try {
            $bookings->cancel($booking, is_string($request->input('reason')) ? $request->input('reason') : null);
        } catch (PublicBookingException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }

        return response()->json(['data' => ['code' => $booking->code, 'status' => 'cancelled']]);
    }

    private function booking(string $code, string $token): ?OnlineBookingRequest
    {
        if ($token === '') {
            return null;
        }

        $booking = OnlineBookingRequest::query()->where('code', strtoupper($code))->first();
        if ($booking === null || ! hash_equals($booking->manage_token_hash, hash('sha256', $token))) {
            return null;
        }

        return $booking;
    }

    /** @return array<string, mixed> */
    private function summary(OnlineBookingRequest $booking): array
    {
        $appointment = $booking->appointment()->with('dentist')->first();

        return [
            'code' => $booking->code,
            'status' => match ($appointment?->status->value) {
                'requested' => 'received',
                'confirmed', 'scheduled' => 'confirmed',
                'cancelled' => 'cancelled',
                default => $appointment?->status->value,
            },
            'start' => $appointment?->starts_at->setTimezone(ClinicClock::timezone())->toIso8601String(),
            'dentist' => $appointment?->dentist?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'service_id' => ['required', 'string', 'max:20'],
            'dentist_id' => ['required', 'string', 'max:20'],
            'start' => ['required', 'date'],
            'patient' => ['required', 'array'],
            'patient.document_type' => ['required', 'in:dni,ce,passport'],
            'patient.document_number' => ['required', 'string', 'max:15'],
            'patient.first_names' => ['required', 'string', 'min:2', 'max:80'],
            'patient.last_names' => ['required', 'string', 'min:2', 'max:80'],
            'patient.phone' => ['nullable', 'regex:/^9\d{8}$/'],
            'patient.phone_e164' => ['nullable', 'regex:/^\+519\d{8}$/'],
            'patient.email' => ['nullable', 'email:rfc', 'max:150'],
            'patient.birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'consent.accepted' => 'Debes aceptar la política de privacidad para reservar.',
        ];
    }

    /** @param  array<string, mixed>  $errors */
    private function validationFailed(array $errors): JsonResponse
    {
        return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => $errors], 422);
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $message], $status);
    }

    private function notFound(): JsonResponse
    {
        return $this->error(404, 'not_found', 'No encontramos esa reserva.');
    }

    private function tooMany(int $seconds): JsonResponse
    {
        return response()->json(['code' => 'too_many_requests', 'message' => 'Demasiadas solicitudes. Intenta en unos minutos.'], 429)
            ->header('Retry-After', (string) max(1, $seconds));
    }

    private function whatsappUrl(string $code): string
    {
        $number = preg_replace('/\D+/', '', (string) config('public_api.whatsapp_number', '')) ?? '';

        return 'https://wa.me/'.$number.'?text='.rawurlencode('Hola, mi código de reserva es '.$code);
    }

    /** JSON canónico (claves ordenadas recursivamente) para el hash de idempotencia. */
    private function canonical(mixed $value): string
    {
        $sort = function (mixed $node) use (&$sort): mixed {
            if (is_array($node)) {
                ksort($node);

                return array_map($sort, $node);
            }

            return $node;
        };

        return (string) json_encode($sort($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
