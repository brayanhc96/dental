<?php

namespace App\Services\Leads;

use App\Models\LeadIntakeKey;
use App\Models\LeadSettings;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;

/**
 * Límite diario, contador de hoy y clave de captación (réplica DentalPin `leads`).
 * El contador se incrementa ANTES de escribir: los intentos bloqueados también cuentan (medidor de avalancha).
 * Rotar la clave o cambiar el límite nunca reinicia el contador; solo el cambio de día.
 */
final class LeadSettingsService
{
    public const DEFAULT_CAP = 200;

    public const MAX_CAP = 5000;

    public const KEY_PREFIX = 'lk_';

    public function getOrCreate(int $clinicId): LeadSettings
    {
        // Insertar-o-ignorar: dos primeras solicitudes a la vez no chocan con la clave única.
        DB::table('leads_settings')->insertOrIgnore(['clinic_id' => $clinicId, 'updated_at' => now()]);

        return LeadSettings::query()->findOrFail($clinicId);
    }

    public function updateCap(int $clinicId, int $dailyCap): LeadSettings
    {
        $settings = $this->getOrCreate($clinicId);
        $settings->daily_cap = max(0, min(self::MAX_CAP, $dailyCap));
        $settings->save();

        return $settings;
    }

    /** Recuento de hoy en hora de la clínica (0 si el contador es de otro día). */
    public function todayCount(LeadSettings $settings): int
    {
        return $settings->day_count_date?->toDateString() === ClinicClock::today()->toDateString() ? $settings->day_count : 0;
    }

    /**
     * Cuenta el intento en una sola sentencia y devuelve [recuento de hoy, límite].
     *
     * @return array{0: int, 1: int}
     */
    public function consumeDailyQuota(int $clinicId): array
    {
        $this->getOrCreate($clinicId);
        $today = ClinicClock::today()->toDateString();

        DB::update(
            'UPDATE leads_settings SET day_count = CASE WHEN day_count_date = ? THEN day_count + 1 ELSE 1 END, day_count_date = ?, updated_at = ? WHERE clinic_id = ?',
            [$today, $today, now(), $clinicId],
        );

        $row = LeadSettings::query()->findOrFail($clinicId);

        return [$row->day_count, $row->daily_cap];
    }

    public function key(int $clinicId): ?LeadIntakeKey
    {
        return LeadIntakeKey::query()->where('clinic_id', $clinicId)->first();
    }

    /**
     * Genera una clave nueva (y desactiva la anterior al reemplazar su hash). El texto plano se
     * devuelve una sola vez: nunca se guarda ni se registra.
     *
     * @return array{key: LeadIntakeKey, plaintext: string}
     */
    public function rotateKey(int $clinicId): array
    {
        $plaintext = self::KEY_PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $key = LeadIntakeKey::query()->updateOrCreate(['clinic_id' => $clinicId], [
            'key_hash' => hash('sha256', $plaintext),
            'key_prefix' => substr($plaintext, 0, 12),
            'is_active' => true,
        ]);

        return ['key' => $key, 'plaintext' => $plaintext];
    }

    public function setKeyActive(int $clinicId, bool $active): ?LeadIntakeKey
    {
        $key = $this->key($clinicId);
        $key?->forceFill(['is_active' => $active])->save();

        return $key;
    }

    /** null para clave ausente, desconocida o desactivada (indistinguibles a propósito). */
    public function resolveClinicId(?string $plaintext): ?int
    {
        if ($plaintext === null || $plaintext === '') {
            return null;
        }

        $key = LeadIntakeKey::query()
            ->where('key_hash', hash('sha256', $plaintext))
            ->where('is_active', true)
            ->first();

        if ($key === null) {
            return null;
        }

        $key->forceFill(['last_used_at' => now()])->save();

        return (int) $key->clinic_id;
    }
}
