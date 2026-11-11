<?php

namespace Database\Seeders;

use App\Models\MedicationCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MedicationCatalogSeeder extends Seeder
{
    public function run(?int $clinicId = null): void
    {
        $clinicId ??= 1;
        $path = database_path('data/dental_medications_pe.json');

        if (! is_file($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $items */
        $items = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        MedicationCatalog::unguarded(function () use ($items, $clinicId): void {
            DB::transaction(function () use ($items, $clinicId): void {
                foreach ($items as $row) {
                    $name = trim((string) ($row['generic_name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }

                    MedicationCatalog::query()->withoutGlobalScope('clinic')->updateOrCreate(
                        [
                            'clinic_id' => $clinicId,
                            'generic_name' => $name,
                        ],
                        [
                            'form' => (string) ($row['form'] ?? 'tableta'),
                            'concentration' => $row['concentration'] ?? null,
                            'suggested_dose' => $row['suggested_dose'] ?? null,
                            'route' => $row['route'] ?? null,
                            'suggested_frequency' => $row['suggested_frequency'] ?? null,
                            'suggested_duration' => $row['suggested_duration'] ?? null,
                            'is_active' => true,
                        ],
                    );
                }
            });
        });
    }
}
