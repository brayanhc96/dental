<?php

namespace Database\Seeders;

use App\Models\ClinicHour;
use App\Models\Room;
use Illuminate\Database\Seeder;

class ClinicScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $clinicId = 1;

        $rooms = [
            ['name' => 'Sillón 1', 'short_code' => 'C-1', 'color' => '#0F766E', 'sort_order' => 1],
            ['name' => 'Sillón 2', 'short_code' => 'C-2', 'color' => '#1D4ED8', 'sort_order' => 2],
        ];

        foreach ($rooms as $room) {
            Room::query()->updateOrCreate(
                ['clinic_id' => $clinicId, 'name' => $room['name']],
                [
                    'short_code' => $room['short_code'],
                    'color' => $room['color'],
                    'is_active' => true,
                    'sort_order' => $room['sort_order'],
                ],
            );
        }

        $turns = [
            // Lunes–Viernes: mañana y tarde
            ...collect(range(1, 5))->flatMap(fn (int $day) => [
                ['weekday' => $day, 'start_time' => '09:00:00', 'end_time' => '13:00:00'],
                ['weekday' => $day, 'start_time' => '15:00:00', 'end_time' => '19:00:00'],
            ])->all(),
            // Sábado solo mañana
            ['weekday' => 6, 'start_time' => '09:00:00', 'end_time' => '13:00:00'],
        ];

        ClinicHour::query()->where('clinic_id', $clinicId)->delete();

        foreach ($turns as $turn) {
            ClinicHour::query()->create([
                'clinic_id' => $clinicId,
                ...$turn,
            ]);
        }
    }
}
