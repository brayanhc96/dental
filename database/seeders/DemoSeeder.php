<?php

namespace Database\Seeders;

use App\Actions\Patients\CreatePatient;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\PriceList;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\ClinicalNoteService;
use App\Services\OdontogramService;
use App\Services\PaymentService;
use App\Services\PlanQuoteService;
use App\Services\RecallService;
use App\Services\TreatmentPlanService;
use App\Support\ClinicContext;
use Database\Seeders\Demo\DemoPatientCatalog;
use Database\Seeders\Demo\DemoPatientProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Pacientes demo ficticios (solo local). Idempotente por DNI 9999xxxx.
 */
class DemoSeeder extends Seeder
{
    private const DEMO_DNI_PREFIX = '9999';

    public function run(): void
    {
        ClinicContext::run(1, function (): void {
            $catalog = DemoPatientCatalog::patients();
            $expected = count($catalog);
            $existing = Patient::query()
                ->where('document_number', 'like', self::DEMO_DNI_PREFIX.'%')
                ->count();

            if ($existing >= $expected && $existing > 0) {
                return;
            }

            DemoPatientProvisioner::resetAppointmentSlots();
            $this->ensureFoundationData();
            $this->ensureTeam();

            if (Room::query()->where('clinic_id', 1)->where('is_active', true)->doesntExist()) {
                return;
            }

            $admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
            $reception = $this->receptionUser();
            $dentists = $this->dentistUsers();

            $provisioner = new DemoPatientProvisioner(
                $admin,
                $dentists,
                $reception,
                app(CreatePatient::class),
                app(OdontogramService::class),
                app(ClinicalNoteService::class),
                app(AppointmentBookingService::class),
                app(TreatmentPlanService::class),
                app(PlanQuoteService::class),
                app(PaymentService::class),
                app(RecallService::class),
            );

            foreach ($catalog as $row) {
                $provisioner->seed($row);
            }
        });
    }

    private function ensureFoundationData(): void
    {
        $this->call([
            CatalogoMinsaSeeder::class,
            ServiceCatalogSeeder::class,
            ClinicScheduleSeeder::class,
            Cie10Seeder::class,
        ]);

        $this->ensureDemoServicePrices();
    }

    /** Precios de demo para servicios del catálogo que vienen sin monto en ServiceCatalogSeeder. */
    private function ensureDemoServicePrices(): void
    {
        $normal = PriceList::query()->where('clinic_id', 1)->where('is_default', true)->first();
        if ($normal === null) {
            return;
        }

        Service::query()->where('clinic_id', 1)->orderBy('id')->each(function (Service $service) use ($normal): void {
            $row = ServicePrice::query()->firstOrCreate(
                ['service_id' => $service->id, 'price_list_id' => $normal->id],
                ['clinic_id' => 1, 'price' => null],
            );

            if ($row->price !== null && ! $row->price->isZero()) {
                return;
            }

            $fallback = number_format((float) $service->default_duration_min * 4, 2, '.', '');
            $row->forceFill(['price' => $fallback])->save();
        });
    }

    private function ensureTeam(): void
    {
        $this->dentistUsers();
        $this->receptionUser();
    }

    /**
     * @return array<string, User>
     */
    private function dentistUsers(): array
    {
        $defs = [
            'quispe' => ['name' => 'Dra. Lucía Quispe', 'email' => 'lucia.quispe@consultorio.test', 'cop' => '12345'],
            'salazar' => ['name' => 'Dr. Mario Salazar', 'email' => 'mario.salazar@consultorio.test', 'cop' => '23456'],
        ];

        $users = [];
        foreach ($defs as $key => $def) {
            $user = User::query()->withoutGlobalScope('clinic')->firstOrCreate(
                ['email' => $def['email']],
                ['name' => $def['name'], 'password' => Hash::make('password')],
            );
            $user->forceFill([
                'clinic_id' => 1,
                'cop_number' => $def['cop'],
            ])->save();

            $user->syncRoles([UserRole::Dentist->value]);
            $this->ensureSchedule($user);
            $users[$key] = $user->fresh();
        }

        return $users;
    }

    private function receptionUser(): User
    {
        $user = User::query()->withoutGlobalScope('clinic')->firstOrCreate(
            ['email' => 'recepcion.demo@consultorio.test'],
            ['name' => 'Recepción Demo', 'password' => Hash::make('password')],
        );
        $user->forceFill(['clinic_id' => 1])->save();
        $user->syncRoles([UserRole::Receptionist->value]);

        return $user->fresh();
    }

    private function ensureSchedule(User $dentist): void
    {
        foreach (range(1, 6) as $weekday) {
            ProfessionalSchedule::query()->firstOrCreate(
                [
                    'clinic_id' => 1,
                    'user_id' => $dentist->id,
                    'weekday' => $weekday,
                    'start_time' => '09:00:00',
                    'end_time' => '19:00:00',
                ],
            );
        }
    }
}
