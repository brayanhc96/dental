<?php

namespace App\Enums;

/**
 * Estado de un caso de ortodoncia. Máquina explícita como DentalPin: «Derivado» es terminal (el paciente
 * se fue), «Finalizado» solo se reabre a «Activo». Mismo estado = solo actualizar el motivo.
 */
enum OrthoCaseStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Finished = 'finished';
    case TransferredOut = 'transferred_out';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Paused => 'En pausa',
            self::Finished => 'Finalizado',
            self::TransferredOut => 'Derivado',
        };
    }

    /** Clases de distintivo con tokens existentes (sin colores del odontograma). */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-accent-50 text-accent',
            self::Paused => 'bg-info-50 text-info',
            self::Finished => 'bg-ok-50 text-ok',
            self::TransferredOut => 'bg-line text-ink-2',
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Finished || $this === self::TransferredOut;
    }

    /** @return list<self> */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Active => [self::Paused, self::Finished, self::TransferredOut],
            self::Paused => [self::Active, self::Finished, self::TransferredOut],
            self::Finished => [self::Active],
            self::TransferredOut => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return $to === $this || in_array($to, $this->nextStatuses(), true);
    }
}
