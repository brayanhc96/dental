<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Permissions\AccountingExportPermissionsSeeder;
use Database\Seeders\Permissions\ActivityJournalPermissionsSeeder;
use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\DataProtectionPermissionsSeeder;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\Permissions\InventoryPermissionsSeeder;
use Database\Seeders\Permissions\LabOrdersPermissionsSeeder;
use Database\Seeders\Permissions\LeadsPermissionsSeeder;
use Database\Seeders\Permissions\MediaPermissionsSeeder;
use Database\Seeders\Permissions\MedicalReferencePermissionsSeeder;
use Database\Seeders\Permissions\MigrationImportPermissionsSeeder;
use Database\Seeders\Permissions\NotificationsPermissionsSeeder;
use Database\Seeders\Permissions\OrthodonticsPermissionsSeeder;
use Database\Seeders\Permissions\PatientsClinicalPermissionsSeeder;
use Database\Seeders\Permissions\PatientSegmentsRelationshipsPermissionsSeeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\Permissions\PeriodontogramPermissionsSeeder;
use Database\Seeders\Permissions\PrescriptionsPermissionsSeeder;
use Database\Seeders\Permissions\PurchaseOrdersPermissionsSeeder;
use Database\Seeders\Permissions\ReportsPermissionsSeeder;
use Database\Seeders\Permissions\StaffPermissionsSeeder;
use Database\Seeders\Permissions\SuppliersPermissionsSeeder;
use Database\Seeders\Permissions\TreasuryPermissionsSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(CashPermissionsSeeder::class);
        $this->call(PdfPermissionsSeeder::class);
        $this->call(BudgetPermissionsSeeder::class);
        $this->call(ExpensesPermissionsSeeder::class);
        $this->call(InventoryPermissionsSeeder::class);
        $this->call(LabOrdersPermissionsSeeder::class);
        $this->call(PrescriptionsPermissionsSeeder::class);
        $this->call(MedicationCatalogSeeder::class);
        $this->call(MediaPermissionsSeeder::class);
        $this->call(NotificationsPermissionsSeeder::class);
        $this->call(ReportsPermissionsSeeder::class);
        $this->call(PatientsClinicalPermissionsSeeder::class);
        $this->call(TreasuryPermissionsSeeder::class);
        $this->call(SuppliersPermissionsSeeder::class);
        $this->call(PurchaseOrdersPermissionsSeeder::class);
        $this->call(PeriodontogramPermissionsSeeder::class);
        $this->call(OrthodonticsPermissionsSeeder::class);
        $this->call(DataProtectionPermissionsSeeder::class);
        $this->call(ActivityJournalPermissionsSeeder::class);
        $this->call(LeadsPermissionsSeeder::class);
        $this->call(MedicalReferencePermissionsSeeder::class);
        $this->call(StaffPermissionsSeeder::class);
        $this->call(MigrationImportPermissionsSeeder::class);
        $this->call(AccountingExportPermissionsSeeder::class);
        $this->call(PatientSegmentsRelationshipsPermissionsSeeder::class);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
