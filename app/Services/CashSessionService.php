<?php

namespace App\Services;

use App\Enums\CashSessionStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainRuleException;
use App\Models\CashSession;
use App\Models\Room;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CashSessionService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function open(Room $room, Money|string $openingAmount, ?User $user = null): CashSession
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            throw new DomainRuleException('Debes iniciar sesión.');
        }

        $opening = Money::of($openingAmount);

        if ($opening->isNegative()) {
            throw new DomainRuleException('El monto de apertura no puede ser negativo.');
        }

        $existing = CashSession::query()
            ->where('opened_by', $user->id)
            ->where('room_id', $room->id)
            ->where('status', CashSessionStatus::Open)
            ->exists();

        if ($existing) {
            throw new DomainRuleException('Ya tienes una caja abierta en este sillón.');
        }

        try {
            return DB::transaction(function () use ($room, $opening, $user): CashSession {
                $session = CashSession::query()->create([
                    'room_id' => $room->id,
                    'opened_by' => $user->id,
                    'opened_at' => now(),
                    'open_marker' => 1,
                    'opening_amount' => $opening,
                    'status' => CashSessionStatus::Open,
                ]);

                $this->audit->log('cash_session.opened', $session, [], [
                    'room_id' => $room->id,
                    'opening_amount' => (string) $opening,
                ]);

                return $session;
            });
        } catch (QueryException $exception) {
            if ($this->isOpenMarkerCollision($exception)) {
                throw new DomainRuleException('Ya tienes una caja abierta en este sillón.');
            }

            throw $exception;
        }
    }

    public function close(CashSession $session, Money|string $countedCash, ?string $notes = null, ?User $user = null): CashSession
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            throw new DomainRuleException('Debes iniciar sesión.');
        }

        if (! $session->isOpen()) {
            throw new DomainRuleException('Esta caja ya está cerrada.');
        }

        $counted = Money::of($countedCash);
        $expected = $this->expectedCash($session);
        $difference = $counted->minus($expected);
        $totals = $this->totalsByMethod($session);

        return DB::transaction(function () use ($session, $counted, $expected, $difference, $totals, $notes, $user): CashSession {
            $session->update([
                'status' => CashSessionStatus::Closed,
                'open_marker' => null,
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'difference' => $difference,
                'totals_by_method' => $totals,
                'notes' => $notes,
            ]);

            $this->audit->log('cash_session.closed', $session->fresh(), [], [
                'expected_cash' => (string) $expected,
                'counted_cash' => (string) $counted,
                'difference' => (string) $difference,
            ]);

            return $session->fresh();
        });
    }

    public function findOpenForUserAndRoom(User $user, Room $room): ?CashSession
    {
        return CashSession::query()
            ->where('opened_by', $user->id)
            ->where('room_id', $room->id)
            ->where('status', CashSessionStatus::Open)
            ->first();
    }

    public function expectedCash(CashSession $session): Money
    {
        $cashPayments = $session->payments()
            ->where('status', PaymentStatus::Valid)
            ->where('method', PaymentMethod::Cash)
            ->get()
            ->reduce(fn (Money $carry, $payment) => $carry->plus($payment->amount), Money::zero());

        return Money::of($session->opening_amount)->plus($cashPayments);
    }

    /**
     * @return array<string, string>
     */
    public function totalsByMethod(CashSession $session): array
    {
        $totals = [];

        foreach (PaymentMethod::cases() as $method) {
            $totals[$method->value] = '0.00';
        }

        $session->payments()
            ->where('status', PaymentStatus::Valid)
            ->get()
            ->each(function ($payment) use (&$totals): void {
                $key = $payment->method->value;
                $totals[$key] = (string) Money::of($totals[$key])->plus($payment->amount);
            });

        return $totals;
    }

    public function businessDateForSession(CashSession $session): string
    {
        return ClinicClock::toLocal($session->opened_at)->toDateString();
    }

    private function isOpenMarkerCollision(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'cash_sessions_open_unique');
    }
}
