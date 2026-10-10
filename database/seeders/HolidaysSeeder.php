<?php

namespace Database\Seeders;

use App\Enums\ScheduleExceptionType;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class HolidaysSeeder extends Seeder
{
    public function run(): void
    {
        $clinicId = 1;
        $creator = User::query()->where('email', 'admin@consultorio.test')->first()
            ?? User::query()->create([
                'name' => 'Administrador',
                'email' => 'admin@consultorio.test',
                'password' => Hash::make('password'),
                'clinic_id' => $clinicId,
                'email_verified_at' => now(),
            ]);

        foreach ($this->peruHolidays() as [$date, $reason]) {
            $starts = Carbon::parse($date.' 00:00:00', 'America/Lima')->utc();
            $ends = Carbon::parse($date.' 00:00:00', 'America/Lima')->addDay()->utc();

            ScheduleException::query()->updateOrCreate(
                [
                    'clinic_id' => $clinicId,
                    'user_id' => null,
                    'type' => ScheduleExceptionType::Holiday,
                    'starts_at' => $starts,
                ],
                [
                    'room_id' => null,
                    'ends_at' => $ends,
                    'reason' => $reason,
                    'created_by' => $creator->id,
                ],
            );
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function peruHolidays(): array
    {
        return [
            ['2026-01-01', 'Año Nuevo'],
            ['2026-04-02', 'Jueves Santo'],
            ['2026-04-03', 'Viernes Santo'],
            ['2026-05-01', 'Día del Trabajo'],
            ['2026-06-07', 'Batalla de Arica'],
            ['2026-06-29', 'San Pedro y San Pablo'],
            ['2026-07-28', 'Fiestas Patrias'],
            ['2026-07-29', 'Fiestas Patrias'],
            ['2026-08-30', 'Santa Rosa de Lima'],
            ['2026-10-08', 'Combate de Angamos'],
            ['2026-11-01', 'Todos los Santos'],
            ['2026-12-08', 'Inmaculada Concepción'],
            ['2026-12-25', 'Navidad'],
            ['2027-01-01', 'Año Nuevo'],
            ['2027-03-25', 'Jueves Santo'],
            ['2027-03-26', 'Viernes Santo'],
            ['2027-05-01', 'Día del Trabajo'],
            ['2027-06-07', 'Batalla de Arica'],
            ['2027-06-29', 'San Pedro y San Pablo'],
            ['2027-07-28', 'Fiestas Patrias'],
            ['2027-07-29', 'Fiestas Patrias'],
            ['2027-08-30', 'Santa Rosa de Lima'],
            ['2027-10-08', 'Combate de Angamos'],
            ['2027-11-01', 'Todos los Santos'],
            ['2027-12-08', 'Inmaculada Concepción'],
            ['2027-12-25', 'Navidad'],
        ];
    }
}
