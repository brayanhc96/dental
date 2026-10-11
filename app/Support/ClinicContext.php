<?php

namespace App\Support;

use App\Models\User;

final class ClinicContext
{
    private static ?int $clinicId = null;

    public static function set(?int $clinicId): void
    {
        self::$clinicId = $clinicId;
    }

    public static function clear(): void
    {
        self::$clinicId = null;
    }

    public static function has(): bool
    {
        return self::$clinicId !== null;
    }

    public static function id(): ?int
    {
        return self::$clinicId;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function run(int $clinicId, callable $callback): mixed
    {
        $previous = self::$clinicId;
        self::$clinicId = $clinicId;

        try {
            return $callback();
        } finally {
            self::$clinicId = $previous;
        }
    }

    public static function idForDispatch(): ?int
    {
        if (self::$clinicId !== null) {
            return self::$clinicId;
        }

        $guard = auth()->guard('web');

        if (! $guard->hasUser()) {
            return null;
        }

        $user = $guard->user();

        if (! $user instanceof User) {
            return null;
        }

        $clinicId = $user->getAttribute('clinic_id');

        if (! is_numeric($clinicId)) {
            return null;
        }

        return (int) $clinicId;
    }
}
