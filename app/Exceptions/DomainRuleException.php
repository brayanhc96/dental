<?php

namespace App\Exceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Regla de negocio incumplida (solape de cita, estado inválido…). Hereda de ValidationException para que
 * Livewire y los formularios web la muestren bajo $field (o en el resumen, clave `form`) sin código extra.
 * En la API se responde 409 con `code` estable (bootstrap/app.php).
 */
class DomainRuleException extends ValidationException
{
    public function __construct(string $message, public readonly string $field = 'form', public readonly string $errorCode = 'domain_rule')
    {
        $validator = Validator::make([], []);
        $validator->errors()->add($field, $message);
        parent::__construct($validator);
        $this->message = $message;
    }
}
