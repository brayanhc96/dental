<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SequenceService
{
    public function next(string $key, ?int $clinicId = null): int
    {
        $clinicId ??= $this->resolveClinicId();

        return (int) DB::transaction(function () use ($key, $clinicId): int {
            $row = DB::table('sequences')
                ->where('clinic_id', $clinicId)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                DB::table('sequences')->insert([
                    'clinic_id' => $clinicId,
                    'key' => $key,
                    'next_value' => 2,
                    'updated_at' => now(),
                ]);

                return 1;
            }

            $value = (int) $row->next_value;

            DB::table('sequences')
                ->where('clinic_id', $clinicId)
                ->where('key', $key)
                ->update([
                    'next_value' => $value + 1,
                    'updated_at' => now(),
                ]);

            return $value;
        });
    }

    public function clinicalRecord(int $n): string
    {
        return 'HC-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    public function yearly(string $prefix, int $year, int $n, int $pad = 4): string
    {
        return sprintf('%s-%d-%s', $prefix, $year, str_pad((string) $n, $pad, '0', STR_PAD_LEFT));
    }

    public function internalReceiptNumber(int $year): string
    {
        $n = $this->next('payment_receipt_'.$year);

        return $this->yearly('RC', $year, $n, 6);
    }

    private function resolveClinicId(): int
    {
        $user = auth()->user();

        if ($user instanceof User && is_numeric($user->getAttribute('clinic_id'))) {
            return (int) $user->getAttribute('clinic_id');
        }

        throw new DomainRuleException('No se pudo determinar la clínica para la numeración.');
    }
}
