<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de la API pública con código estable (spec M12, tabla de errores). */
final class PublicBookingException extends RuntimeException
{
    /** @param  array<string, mixed>  $extra */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }
}
