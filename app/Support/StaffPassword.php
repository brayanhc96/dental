<?php

namespace App\Support;

final class StaffPassword
{
    public const MESSAGE = 'La contraseña debe tener al menos 10 caracteres con letras y números.';

    /** @return list<string> */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'confirmed',
            'regex:/^(?=.*\p{L})(?=.*\d).{10,}$/u',
        ];
    }
}
