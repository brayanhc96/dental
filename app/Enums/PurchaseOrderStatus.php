<?php

namespace App\Enums;

/**
 * Ciclo de una orden de compra, como DentalPin: borrador → enviada → confirmada → recibida, o cancelada.
 * «Recibida» nunca se elige a mano: la pone la recepción que completa todas las líneas.
 */
enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Confirmed = 'confirmed';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Sent => 'Enviada',
            self::Confirmed => 'Confirmada',
            self::Received => 'Recibida',
            self::Cancelled => 'Cancelada',
        };
    }

    /** Clave de color para <x-badge-status>. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'mute',
            self::Sent => 'info',
            self::Confirmed => 'accent',
            self::Received => 'ok',
            self::Cancelled => 'danger',
        };
    }

    /** Texto del botón que lleva a este estado. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Draft => 'Volver a borrador',
            self::Sent => 'Marcar enviada',
            self::Confirmed => 'Marcar confirmada',
            self::Received => 'Recibida',
            self::Cancelled => 'Cancelar orden',
        };
    }

    /**
     * Cambios de estado que el usuario puede pedir desde este estado.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Sent, self::Cancelled],
            self::Sent => [self::Draft, self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Cancelled],
            self::Received, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Se puede registrar una entrega. */
    public function isReceivable(): bool
    {
        return in_array($this, [self::Sent, self::Confirmed], true);
    }

    /**
     * Estados cuyas cantidades pendientes cuentan como «en camino» para la reposición.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Draft, self::Sent, self::Confirmed];
    }
}
