<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\ClinicNotificationSetting;
use App\Models\NotificationPreference;
use App\Models\Patient;
use Illuminate\Validation\ValidationException;

/**
 * Ajustes de la clínica y preferencias del paciente + la regla de consentimiento
 * (réplica de DentalPin `NotificationService.should_send_notification`).
 * Todas las consultas filtran por clinic_id explícito: se usan también desde comandos sin sesión.
 */
final class NotificationSettingsService
{
    public const MIN_HOURS_BEFORE = 1;

    public const MAX_HOURS_BEFORE = 168;

    /**
     * Ajustes por tipo con los valores por defecto completados.
     *
     * @return array<string, array{enabled: bool, auto_send: bool, hours_before?: int}>
     */
    public function clinicSettings(int $clinicId): array
    {
        $stored = ClinicNotificationSetting::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)
            ->value('settings');
        $stored = is_string($stored) ? (json_decode($stored, true) ?: []) : ($stored ?? []);

        $result = [];
        foreach (NotificationType::cases() as $type) {
            $defaults = $type->defaultSettings();
            $row = is_array($stored[$type->value] ?? null) ? $stored[$type->value] : [];
            $merged = [
                'enabled' => (bool) ($row['enabled'] ?? $defaults['enabled']),
                'auto_send' => (bool) ($row['auto_send'] ?? $defaults['auto_send']),
            ];
            if (array_key_exists('hours_before', $defaults)) {
                $merged['hours_before'] = (int) ($row['hours_before'] ?? $defaults['hours_before']);
            }
            $result[$type->value] = $merged;
        }

        return $result;
    }

    /**
     * @param  array<string, array<string, mixed>>  $input
     * @return array<string, array{enabled: bool, auto_send: bool, hours_before?: int}>
     */
    public function updateClinicSettings(int $clinicId, array $input): array
    {
        $current = $this->clinicSettings($clinicId);

        foreach (NotificationType::cases() as $type) {
            $row = $input[$type->value] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $current[$type->value]['enabled'] = (bool) ($row['enabled'] ?? $current[$type->value]['enabled']);
            $current[$type->value]['auto_send'] = (bool) ($row['auto_send'] ?? $current[$type->value]['auto_send']);

            if (array_key_exists('hours_before', $current[$type->value]) && array_key_exists('hours_before', $row)) {
                $hours = filter_var($row['hours_before'], FILTER_VALIDATE_INT);
                if ($hours === false || $hours < self::MIN_HOURS_BEFORE || $hours > self::MAX_HOURS_BEFORE) {
                    throw ValidationException::withMessages([
                        'settings.'.$type->value.'.hours_before' => 'Indique entre '.self::MIN_HOURS_BEFORE.' y '.self::MAX_HOURS_BEFORE.' horas.',
                    ]);
                }
                $current[$type->value]['hours_before'] = $hours;
            }
        }

        $row = ClinicNotificationSetting::query()
            ->withoutGlobalScope('clinic')
            ->firstOrNew(['clinic_id' => $clinicId]);
        $row->forceFill(['clinic_id' => $clinicId, 'settings' => $current])->save();

        return $current;
    }

    public function preferencesFor(Patient $patient): ?NotificationPreference
    {
        return NotificationPreference::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $patient->clinic_id)
            ->where('patient_id', $patient->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $types  tipo => bool
     */
    public function updatePreferences(Patient $patient, bool $emailEnabled, array $types): NotificationPreference
    {
        $clean = [];
        foreach (NotificationType::cases() as $type) {
            $clean[$type->value] = (bool) ($types[$type->value] ?? true);
        }

        $pref = $this->preferencesFor($patient) ?? new NotificationPreference;
        $pref->forceFill([
            'clinic_id' => $patient->clinic_id,
            'patient_id' => $patient->id,
            'email_enabled' => $emailEnabled,
            'preferences' => $clean,
        ])->save();

        return $pref;
    }

    /**
     * ¿Se envía este aviso? Devuelve [sí/no, motivo] como la referencia.
     *
     * @return array{0: bool, 1: string}
     */
    public function shouldSend(int $clinicId, NotificationType $type, ?Patient $patient, bool $checkAutoSend = true): array
    {
        $settings = $this->clinicSettings($clinicId)[$type->value];

        if (! $settings['enabled']) {
            return [false, 'disabled_at_clinic_level'];
        }

        if ($checkAutoSend && ! $settings['auto_send']) {
            return [false, 'manual_send_required'];
        }

        if ($patient !== null) {
            $prefs = $this->preferencesFor($patient);
            if ($prefs !== null) {
                if (! $prefs->email_enabled) {
                    return [false, 'patient_opted_out'];
                }
                if (! $prefs->allows($type->value)) {
                    return [false, 'patient_opted_out_of_'.$type->value];
                }
            }
        }

        return [true, 'ok'];
    }
}
