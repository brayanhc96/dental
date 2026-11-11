<?php

namespace Database\Seeders;

use App\Models\PrescriptionTemplate;
use Illuminate\Database\Seeder;

class PrescriptionTemplateSeeder extends Seeder
{
    public function run(?int $clinicId = null): void
    {
        $clinicId ??= 1;

        $templates = [
            [
                'name' => 'Post-extracción (antibiótico + analgésico)',
                'items' => [
                    ['drug_name' => 'Amoxicilina', 'presentation' => 'cápsula · 500 mg', 'dose' => '1 cápsula', 'frequency' => 'cada 8 horas', 'duration' => '7 días'],
                    ['drug_name' => 'Ibuprofeno 400 mg', 'presentation' => 'tableta · 400 mg', 'dose' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '3 días'],
                ],
            ],
            [
                'name' => 'Dolor leve',
                'items' => [
                    ['drug_name' => 'Paracetamol 500 mg', 'presentation' => 'tableta · 500 mg', 'dose' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '3 días'],
                ],
            ],
            [
                'name' => 'Profilaxis antibiótica',
                'items' => [
                    ['drug_name' => 'Amoxicilina', 'presentation' => 'cápsula · 500 mg', 'dose' => '2 g', 'frequency' => '1 hora antes del procedimiento', 'duration' => 'dosis única'],
                ],
            ],
            [
                'name' => 'Candidiasis oral',
                'items' => [
                    ['drug_name' => 'Nistatina', 'presentation' => 'suspensión · 100 000 U/ml', 'dose' => '5 ml', 'frequency' => 'después de comer', 'duration' => '14 días'],
                    ['drug_name' => 'Clorhexidina', 'presentation' => 'colutorio · 0,2%', 'dose' => '15 ml enjuague', 'frequency' => '2 veces al día', 'duration' => '7 días'],
                ],
            ],
        ];

        foreach ($templates as $template) {
            PrescriptionTemplate::query()->withoutGlobalScope('clinic')->updateOrCreate(
                ['clinic_id' => $clinicId, 'name' => $template['name']],
                ['items' => $template['items']],
            );
        }
    }
}
