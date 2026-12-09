<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Services\MedicationCatalogService;
use Illuminate\Database\Seeder;

/**
 * Carga en cada clínica el set inicial de 56 medicamentos dentales de la referencia (DentalPin
 * `medication_catalog`). Idempotente: no duplica nombres ya presentes, así que puede repetirse.
 */
class MedicationCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(MedicationCatalogService::class);

        foreach (Clinic::query()->pluck('id') as $clinicId) {
            $service->seedStarterSet((int) $clinicId);
        }
    }
}
