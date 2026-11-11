<?php

namespace Database\Seeders;

use App\Enums\ChargeMode;
use App\Enums\IgvAffectation;
use App\Models\PriceList;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use App\Support\ClinicContext;
use Illuminate\Database\Seeder;

class ServiceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        ClinicContext::run(1, function (): void {
            $this->seedCatalog();
        });
    }

    private function seedCatalog(): void
    {
        $clinicId = 1;

        $categories = [
            'Diagnóstico', 'Prevención', 'Operatoria', 'Endodoncia', 'Periodoncia', 'Cirugía',
            'Prótesis', 'Ortodoncia', 'Odontopediatría', 'Estética', 'Radiología', 'Otros',
        ];

        $categoryIds = [];
        foreach ($categories as $index => $name) {
            $categoryIds[$name] = ServiceCategory::query()->updateOrCreate(
                ['clinic_id' => $clinicId, 'name' => $name],
                ['sort_order' => $index + 1],
            )->id;
        }

        $normal = PriceList::query()->updateOrCreate(
            ['clinic_id' => $clinicId, 'name' => 'Normal'],
            ['is_default' => true, 'is_active' => true],
        );

        $services = [
            ['DX-EVA', 'Evaluación y diagnóstico', 'Diagnóstico', ChargeMode::PerService, 30, null, true, null, null],
            ['PRE-PRO', 'Profilaxis y destartraje', 'Prevención', ChargeMode::PerService, 45, null, true, 6, 'hygiene'],
            ['PRE-SEL', 'Sellante', 'Prevención', ChargeMode::PerTooth, 20, null, false, null, null],
            ['PRE-FLU', 'Flúor', 'Prevención', ChargeMode::PerService, 15, null, false, null, null],
            ['OPE-RS', 'Resina simple (caries de esmalte)', 'Operatoria', ChargeMode::PerTooth, 45, '120.00', false, null, null],
            ['OPE-RC', 'Resina compuesta (caries de dentina)', 'Operatoria', ChargeMode::PerTooth, 60, '160.00', false, null, null],
            ['OPE-CAMB', 'Cambio de restauración', 'Operatoria', ChargeMode::PerTooth, 60, null, false, null, null],
            ['END-GEN', 'Endodoncia (compromiso pulpar)', 'Endodoncia', ChargeMode::PerTooth, 90, '550.00', false, 6, 'post_treatment'],
            ['END-RET', 'Retratamiento de conductos', 'Endodoncia', ChargeMode::PerTooth, 120, null, false, null, null],
            ['END-PUL', 'Pulpotomía', 'Endodoncia', ChargeMode::PerTooth, 45, null, false, null, null],
            ['END-PEC', 'Pulpectomía', 'Endodoncia', ChargeMode::PerTooth, 60, null, false, null, null],
            ['CIR-EXO', 'Exodoncia simple', 'Cirugía', ChargeMode::PerTooth, 45, '80.00', false, null, null],
            ['CIR-EXO-RR', 'Exodoncia de remanente radicular', 'Cirugía', ChargeMode::PerTooth, 60, '90.00', false, null, null],
            ['CIR-TER', 'Exodoncia de tercer molar', 'Cirugía', ChargeMode::PerTooth, 90, null, false, null, null],
            ['PRO-COR', 'Corona', 'Prótesis', ChargeMode::PerTooth, 90, null, false, null, null],
            ['PRO-PFJ', 'Prótesis fija (por pieza)', 'Prótesis', ChargeMode::PerTooth, 90, null, false, null, null],
            ['PRO-PPR', 'Prótesis parcial removible', 'Prótesis', ChargeMode::PerService, 120, null, false, null, null],
            ['PRO-PTO', 'Prótesis total', 'Prótesis', ChargeMode::PerService, 120, null, false, null, null],
            ['ORT-EVA', 'Evaluación de ortodoncia', 'Ortodoncia', ChargeMode::PerService, 30, null, true, null, null],
            ['ORT-CTL', 'Control de ortodoncia', 'Ortodoncia', ChargeMode::PerService, 20, null, false, 1, 'orthodontics'],
            ['RX-PER', 'Radiografía periapical', 'Radiología', ChargeMode::PerUnit, 10, '15.00', false, null, null],
            ['RX-PAN', 'Radiografía panorámica', 'Radiología', ChargeMode::PerUnit, 15, null, false, null, null],
            ['EST-BLA', 'Blanqueamiento', 'Estética', ChargeMode::PerService, 60, null, false, null, null],
        ];

        foreach ($services as [$code, $name, $category, $mode, $duration, $price, $online, $recallMonths, $recallReason]) {
            $service = Service::query()->updateOrCreate(
                ['clinic_id' => $clinicId, 'code' => $code],
                [
                    'category_id' => $categoryIds[$category],
                    'name' => $name,
                    'charge_mode' => $mode,
                    'default_duration_min' => $duration,
                    'igv_affectation' => IgvAffectation::Gravado,
                    'sunat_unit_code' => 'ZZ',
                    'is_bookable_online' => $online,
                    'show_price_online' => false,
                    'recall_months' => $recallMonths,
                    'recall_reason' => $recallReason,
                    'is_active' => true,
                ],
            );

            ServicePrice::query()->updateOrCreate(
                ['service_id' => $service->id, 'price_list_id' => $normal->id],
                [
                    'clinic_id' => $clinicId,
                    'price' => $price,
                    'cost' => null,
                ],
            );
        }
    }
}
