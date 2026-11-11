<?php

namespace App\Services;

use App\Enums\ClinicalNoteKind;
use App\Enums\FindingCondition;
use App\Enums\FindingOrigin;
use App\Enums\OdontogramStatus;
use App\Models\ClinicalNote;
use App\Models\MinsaFinding;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\OdontogramBudgetPreview;
use App\Support\ToothFdi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * F1-20: al marcar un ítem del plan como hecho, resuelve hallazgos rojos y abre evolución con resultado azul.
 */
final class TreatmentOdontogramSync
{
    public function __construct(
        private readonly OdontogramService $odontograms,
        private readonly ClinicalNoteService $notes,
        private readonly AuditLogger $audit,
        private readonly FindingServiceRules $rules,
    ) {}

    public function afterItemMarkedDone(TreatmentPlanItem $item, User $actor): void
    {
        $item->loadMissing(['plan.patient', 'service']);
        $patient = $item->plan->patient;
        $chart = $patient->activeOdontogram();

        if ($chart === null || $chart->status !== OdontogramStatus::Active) {
            $this->writeEvolutionNote($patient, $item, $actor);

            return;
        }

        $targets = $this->matchFindings($chart, $item);

        if ($targets->isEmpty()) {
            $this->writeEvolutionNote($patient, $item, $actor);

            return;
        }

        Gate::forUser($actor)->authorize('update', $chart);

        DB::transaction(function () use ($chart, $item, $patient, $actor, $targets): void {
            $closed = $chart;
            $next = $this->odontograms->evolve($closed->fresh());
            $resolvedIds = $targets->pluck('id')->all();
            $now = now();

            foreach ($targets as $finding) {
                $finding->forceFill(['resolved_at' => $now])->save();
                $this->recordResultFinding($next, $finding, $item, $actor);
            }

            // Pieza extraída: sus demás hallazgos de pieza no pasan a la evolución (una pieza ausente no tiene caries que presupuestar).
            $result = OdontogramBudgetPreview::resultFindingForService($item->service);
            $extractedTeeth = ($result['finding_code'] ?? null) === 'pieza_ausente'
                ? $targets->pluck('tooth')->unique()->all()
                : [];

            OdontogramFinding::query()
                ->where('odontogram_id', $closed->id)
                ->whereNull('voided_at')
                ->whereNull('resolved_at')
                ->whereNotIn('id', $resolvedIds)
                ->orderBy('id')
                ->get()
                ->reject(fn (OdontogramFinding $finding): bool => $finding->tooth_to === null
                    && empty($finding->teeth)
                    && in_array($finding->tooth, $extractedTeeth, true))
                ->each(fn (OdontogramFinding $finding) => $this->duplicateFinding($next, $finding, $actor));

            $this->audit->log('odontogram.treatment_item_applied', $next, [], [
                'plan_item_id' => $item->id,
                'resolved' => $resolvedIds,
            ]);

            $this->writeEvolutionNote($patient, $item, $actor);
        });
    }

    /**
     * Hallazgos rojos vigentes de la misma pieza (y cara, si el ítem la indica) que el servicio trata.
     * Sin pieza en el ítem no se resuelve nada: no se adivina a qué hallazgo de la boca se refiere.
     *
     * @return Collection<int, OdontogramFinding>
     */
    private function matchFindings(Odontogram $chart, TreatmentPlanItem $item): Collection
    {
        $service = $item->service;
        $location = ToothFdi::parse($item->tooth_fdi);

        if ($service === null || $location['tooth'] === null) {
            return collect();
        }

        $previewCodes = OdontogramBudgetPreview::findingCodesForService($service);

        return OdontogramFinding::query()
            ->where('odontogram_id', $chart->id)
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->where('condition', FindingCondition::Bad)
            ->where('tooth', $location['tooth'])
            ->get()
            ->filter(fn (OdontogramFinding $finding): bool => $this->rules->serviceCode($finding) === $service->code
                || in_array($finding->finding_code, $previewCodes, true))
            ->filter(function (OdontogramFinding $finding) use ($location): bool {
                if ($location['surfaces'] === []) {
                    return true;
                }

                if ($finding->origin !== FindingOrigin::Surface) {
                    return false;
                }

                return array_intersect($location['surfaces'], $finding->surfaces ?? []) !== [];
            })
            ->values();
    }

    private function recordResultFinding(Odontogram $chart, OdontogramFinding $source, TreatmentPlanItem $item, User $actor): void
    {
        $result = OdontogramBudgetPreview::resultFindingForService($item->service);

        if ($result === null) {
            return;
        }

        $catalog = MinsaFinding::query()->whereKey($result['finding_code'])->where('is_active', true)->first();

        if ($catalog === null) {
            return;
        }

        // El origen lo define el hallazgo resultado (NTS 188), no el hallazgo rojo que se resuelve.
        $origin = $this->odontograms->originFor((string) $catalog->marking_type);
        $surfaces = null;

        if ($origin === FindingOrigin::Surface) {
            $surfaces = $source->origin === FindingOrigin::Surface && ! empty($source->surfaces)
                ? array_values($source->surfaces)
                : ToothFdi::parse($item->tooth_fdi)['surfaces'];

            if ($surfaces === []) {
                // Sin caras conocidas no se inventa dónde quedó la restauración.
                return;
            }
        }

        if (! in_array($origin, [FindingOrigin::Surface, FindingOrigin::Tooth], true)) {
            return;
        }

        OdontogramFinding::query()->create([
            'clinic_id' => $chart->clinic_id,
            'odontogram_id' => $chart->id,
            'finding_code' => $catalog->code,
            'tooth' => $source->tooth,
            'tooth_to' => null,
            'arch' => null,
            'surfaces' => $surfaces,
            'condition' => FindingCondition::Good,
            'abbreviation' => $result['abbreviation'],
            'origin' => $origin,
            'notes' => null,
            'recorded_by' => $actor->id,
            'recorded_at' => now(),
        ]);
    }

    private function duplicateFinding(Odontogram $chart, OdontogramFinding $source, User $actor): void
    {
        OdontogramFinding::query()->create([
            'clinic_id' => $chart->clinic_id,
            'odontogram_id' => $chart->id,
            'finding_code' => $source->finding_code,
            'tooth' => $source->tooth,
            'tooth_to' => $source->tooth_to,
            'teeth' => $source->teeth,
            'arch' => $source->arch,
            'surfaces' => $source->surfaces,
            'condition' => $source->condition,
            'abbreviation' => $source->abbreviation,
            'variant' => $source->variant,
            'stroke' => $source->stroke,
            'origin' => $source->origin,
            'auto_rule' => $source->auto_rule,
            'notes' => $source->notes,
            'recorded_by' => $actor->id,
            'recorded_at' => now(),
        ]);
    }

    private function writeEvolutionNote(Patient $patient, TreatmentPlanItem $item, User $actor): void
    {
        $place = $item->tooth_fdi ? ' · pieza/zona '.$item->tooth_fdi : '';
        $body = 'Procedimiento realizado: '.$item->description.$place.'.';

        Gate::forUser($actor)->authorize('create', ClinicalNote::class);
        $this->notes->write($patient, ClinicalNoteKind::Evolution, $body);
    }
}
