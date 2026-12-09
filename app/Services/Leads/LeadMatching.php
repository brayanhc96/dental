<?php

namespace App\Services\Leads;

use App\Enums\PatientStatus;
use App\Models\Patient;
use Illuminate\Support\Collection;

/**
 * Regla de coincidencia de DentalPin `leads`: teléfono por sus últimos 9 dígitos (o completo si es
 * más corto) o correo sin distinguir mayúsculas; solo pacientes no archivados de la clínica.
 * Heurística, no normalizador: por eso convertir pide confirmación humana.
 */
final class LeadMatching
{
    public const MATCH_LIMIT = 3;

    private const PHONE_KEY_LENGTH = 9;

    public static function phoneKey(?string $raw): string
    {
        $digits = preg_replace('/\D/', '', (string) $raw) ?? '';

        return strlen($digits) >= self::PHONE_KEY_LENGTH ? substr($digits, -self::PHONE_KEY_LENGTH) : $digits;
    }

    /**
     * Se llama dentro del contexto de la clínica (scope global de Patient).
     *
     * @return Collection<int, Patient>
     */
    public function findMatchingPatients(?string $phone, ?string $email): Collection
    {
        $key = self::phoneKey($phone);
        $address = mb_strtolower(trim((string) $email));

        if ($key === '' && $address === '') {
            return collect();
        }

        $candidates = Patient::query()
            ->where('status', '!=', PatientStatus::Archived->value)
            ->where(function ($q) use ($key, $address): void {
                if ($key !== '') {
                    $q->orWhere('phone_e164', 'like', '%'.$key);
                }
                if ($address !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$address]);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // El LIKE solo preselecciona; la regla exacta (últimos 9 dígitos) se confirma aquí.
        $phoneMatches = $key === '' ? collect() : $candidates->filter(fn (Patient $p) => self::phoneKey($p->phone_e164) === $key);
        $emailMatches = $address === '' ? collect() : $candidates->filter(fn (Patient $p) => mb_strtolower(trim((string) $p->email)) === $address);

        // Coincidencias por teléfono primero, luego por correo; las más recientes antes.
        return $phoneMatches->merge($emailMatches)->unique('id')->take(self::MATCH_LIMIT)->values();
    }
}
