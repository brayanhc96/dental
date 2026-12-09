<?php

namespace App\Services\Leads;

use App\Models\Lead;
use Illuminate\Validation\Rule;

/** Reglas de validación compartidas por la entrada pública, el alta manual y la edición. */
final class LeadRules
{
    public const INTAKE_FIELDS = ['full_name', 'phone', 'email', 'motive', 'description', 'availability_days', 'availability_slot', 'website'];

    /**
     * @return array<string, mixed>
     */
    public static function intake(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:200'],
            'phone' => ['required', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail): void {
                // Al menos 6 dígitos en total (admite espacios, guiones y +51).
                if (strlen((string) preg_replace('/\D/', '', (string) $value)) < 6) {
                    $fail('Ingresa un teléfono válido (al menos 6 dígitos).');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'motive' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:4000'],
            'availability_days' => ['nullable', 'array', 'max:7'],
            'availability_days.*' => ['string', Rule::in(Lead::DAYS)],
            'availability_slot' => ['nullable', 'string', Rule::in(array_keys(Lead::SLOTS))],
            'website' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'full_name.required' => 'Este campo es obligatorio.',
            'phone.required' => 'Este campo es obligatorio.',
            'motive.required' => 'Este campo es obligatorio.',
            'email.email' => 'Ingresa un correo válido, por ejemplo nombre@ejemplo.com.',
            'availability_days.*.in' => 'Días permitidos: mon, tue, wed, thu, fri, sat, sun.',
            'availability_slot.in' => 'Franja permitida: morning, afternoon o evening.',
        ];
    }

    /**
     * Recorta espacios; los vacíos opcionales pasan a null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(array $data): array
    {
        foreach (['full_name', 'phone', 'email', 'motive', 'description', 'availability_slot'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
                if ($data[$field] === '' && ! in_array($field, ['full_name', 'phone', 'motive'], true)) {
                    $data[$field] = null;
                }
            }
        }

        return $data;
    }
}
