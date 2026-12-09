<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Services\Leads\LeadIntakeService;
use App\Services\Leads\LeadRules;
use App\Services\Leads\LeadSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Entrada pública del formulario web de la clínica (réplica DentalPin `leads`).
 * La autenticación es la cabecera X-Lead-Key (sin sesión ni cookies). Dos reglas:
 * 1) la respuesta es idéntica en todos los casos aceptados (prospecto nuevo, seguimiento encolado,
 *    paciente que no quiere contacto, honeypot): no se puede sondear si un teléfono es paciente;
 * 2) la clave en texto plano nunca se guarda ni se registra.
 */
class LeadIntakeController extends Controller
{
    public const MAX_BODY_KB = 8;

    public function store(Request $request, LeadSettingsService $settings, LeadIntakeService $intake): JsonResponse
    {
        $declared = $request->header('Content-Length');
        if (is_string($declared) && ctype_digit($declared) && (int) $declared > self::MAX_BODY_KB * 1024) {
            return response()->json(['message' => 'La solicitud supera '.self::MAX_BODY_KB.' KB.'], 413);
        }

        $body = $request->json()->all();

        // Campos desconocidos: 422 que nombra el campo (un cambio de contrato debe notarse).
        $unknown = array_values(array_diff(array_keys($body), LeadRules::INTAKE_FIELDS));
        if ($unknown !== []) {
            return response()->json([
                'message' => 'Campos no permitidos.',
                'errors' => array_fill_keys($unknown, ['Campo no permitido.']),
            ], 422);
        }

        $validator = Validator::make($body, LeadRules::intake(), LeadRules::messages());
        if ($validator->fails()) {
            return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => $validator->errors()->toArray()], 422);
        }
        $data = LeadRules::clean($validator->validated());

        // Honeypot: se descarta en silencio con la misma respuesta.
        if (filled($data['website'] ?? null)) {
            return $this->ack();
        }

        $clinicId = $settings->resolveClinicId($request->header('X-Lead-Key'));
        if ($clinicId === null) {
            return response()->json(['message' => 'Clave de captación no válida.'], 401);
        }

        // Se cuenta antes de escribir; el 429 conserva el conteo (fuera de transacción, ya confirmado).
        [$dayCount, $dailyCap] = $settings->consumeDailyQuota($clinicId);
        if ($dailyCap > 0 && $dayCount > $dailyCap) {
            Log::warning('leads: límite diario alcanzado', ['clinic_id' => $clinicId, 'count' => $dayCount, 'cap' => $dailyCap]);

            return response()->json(['message' => 'Se alcanzó el límite diario de solicitudes de esta clínica.'], 429, ['Retry-After' => '3600']);
        }

        unset($data['website']);
        $intake->route($clinicId, $data, null);

        return $this->ack();
    }

    private function ack(): JsonResponse
    {
        return response()->json(['data' => ['received' => true]], 201);
    }
}
