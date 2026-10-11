<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\User;
use App\Services\PriceResolver;
use App\Services\PublicAvailabilityService;
use App\Support\ClinicClock;
use App\Support\PublicId;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/** Catálogo y disponibilidad públicos (M12). Sin datos internos: solo ids opacos, nombres y horarios. */
class CatalogController extends Controller
{
    public function services(PriceResolver $prices): JsonResponse
    {
        $data = Service::query()
            ->where('is_active', true)
            ->where('is_bookable_online', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service) => [
                'id' => PublicId::encode('svc', (int) $service->id),
                'name' => $service->name,
                'duration_min' => (int) $service->default_duration_min,
                'price' => $service->show_price_online ? (string) $prices->for($service) : null,
            ])
            ->values();

        return response()->json(['data' => $data]);
    }

    public function dentists(Request $request): JsonResponse
    {
        $query = User::query()->role('dentist')->where('is_active', true)->where('is_bookable_online', true);

        if ($request->filled('service_id')) {
            $serviceId = PublicId::decode('svc', (string) $request->query('service_id'));
            if ($serviceId === null || ! Service::query()->whereKey($serviceId)->where('is_active', true)->exists()) {
                return response()->json(['message' => 'Elige un servicio reservable.', 'errors' => ['service_id' => ['Servicio inválido.']]], 422);
            }
        }

        $data = $query->orderBy('name')->get()->map(fn (User $dentist) => [
            'id' => PublicId::encode('den', (int) $dentist->id),
            'name' => $dentist->name,
            'specialty' => null,
        ])->values();

        return response()->json(['data' => $data]);
    }

    public function availability(Request $request, PublicAvailabilityService $availability): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'service_id' => ['required', 'string'],
            'dentist_id' => ['nullable', 'string'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => $validator->errors()], 422);
        }

        $service = Service::query()
            ->whereKey(PublicId::decode('svc', (string) $request->query('service_id')))
            ->where('is_active', true)
            ->where('is_bookable_online', true)
            ->first();

        if ($service === null) {
            return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => ['service_id' => ['Elige un servicio reservable.']]], 422);
        }

        $dentist = null;
        if ($request->filled('dentist_id')) {
            $dentist = User::query()->role('dentist')->whereKey(PublicId::decode('den', (string) $request->query('dentist_id')))
                ->where('is_bookable_online', true)->where('is_active', true)->first();
            if ($dentist === null) {
                return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => ['dentist_id' => ['Elige un profesional reservable.']]], 422);
            }
        }

        $from = CarbonImmutable::parse((string) $request->query('from'), ClinicClock::timezone())->startOfDay();
        $to = $request->filled('to')
            ? CarbonImmutable::parse((string) $request->query('to'), ClinicClock::timezone())->startOfDay()
            : $from;

        if ($to->lt($from) || $to->gt($from->addDays(13))) {
            return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => ['to' => ['El rango máximo es de 14 días.']]], 422);
        }

        $key = 'public-availability:'.$service->id.':'.($dentist !== null ? $dentist->id : 'any').':'.$from->format('Y-m-d').':'.$to->format('Y-m-d');
        $days = Cache::remember($key, 60, fn () => $availability->days($service, $dentist, $from, $to));

        return response()->json([
            'timezone' => ClinicClock::timezone(),
            'slot_minutes' => (int) config('public_api.slot_minutes', 15),
            'data' => $days,
        ]);
    }
}
