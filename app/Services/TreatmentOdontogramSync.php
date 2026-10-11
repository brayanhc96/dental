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
use App\Models\Service;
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

        Gate::forUser($actor)->authorize('update', $chart);

        $targets = $this->matchFindings($chart, $item);

        DB::transaction(function () use ($chart, $item, $patient, $actor, $targets): void {
            if ($targets->isEmpty()) {
                $this->writeEvolutionNote($patient, $item, $actor);

                return;
            }

            $closed = $chart;
            $next = $this->odontograms->evolve($closed->fresh());
            $resolvedIds = $targets->pluck('id')->all();
            $now = now();

            foreach ($targets as $finding) {
                $finding->forceFill(['resolved_at' => $now])->save();
                $this->recordResultFinding($next, $finding, $item->service, $actor);
            }

            OdontogramFinding::query()
                ->where('odontogram_id', $closed->id)
                ->whereNull('voided_at')
                ->whereNotIn('id', $resolvedIds)
                ->orderBy('id')
                ->each(fn (OdontogramFinding $finding) => $this->duplicateFinding($next, $finding, $actor));

            $this->audit->log('odontogram.treatment_item_applied', $next, [], [
                'plan_item_id' => $item->id,
                'resolved' => $resolvedIds,
            ]);

            $this->writeEvolutionNote($patient, $item, $actor);
        });
    }

    /**
     * @return Collection<int, OdontogramFinding>
     */
    private function matchFindings(Odontogram $chart, TreatmentPlanItem $item): Collection
    {
        $service = $item->service;

        if ($service === null) {
            return collect();
        }

        $codes = OdontogramBudgetPreview::findingCodesForService($service);
        $location = ToothFdi::parse($item->tooth_fdi);

        return OdontogramFinding::query()
            ->where('odontogram_id', $chart->id)
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->where('condition', FindingCondition::Bad)
            ->whereIn('finding_code', $codes)
            ->when($location['tooth'] !== null, fn ($q) => $q->where('tooth', $location['tooth']))
            ->get()
            ->filter(function (OdontogramFinding $finding) use ($location): bool {
                if ($location['surfaces'] === []) {
                    return true;
                }

                if ($finding->origin !== FindingOrigin::Surface) {
                    return false;
                }

                $faces = $finding->surfaces ?? [];

                return array_intersect($location['surfaces'], $faces) !== [];
            })
            ->values();
    }

    private function recordResultFinding(Odontogram $chart, OdontogramFinding $source, ?Service $service, User $actor): void
    {
        $result = OdontogramBudgetPreview::resultFindingForService($service);

        if ($result === null) {
            return;
        }

        $catalog = MinsaFinding::query()->whereKey($result['finding_code'])->where('is_active', true)->first();

        if ($catalog === null) {
            return;
        }

        OdontogramFinding::query()->create([
            'odontogram_id' => $chart->id,
            'finding_code' => $result['finding_code'],
            'tooth' => $source->tooth,
            'tooth_to' => $source->tooth_to,
            'arch' => $source->arch,
            'surfaces' => $source->origin === FindingOrigin::Surface ? $source->surfaces : null,
            'condition' => FindingCondition::Good,
            'abbreviation' => $result['abbreviation'],
            'origin' => $source->origin,
            'notes' => null,
            'recorded_by' => $actor->id,
            'recorded_at' => now(),
        ]);
    }

    private function duplicateFinding(Odontogram $chart, OdontogramFinding $source, User $actor): void
    {
        OdontogramFinding::query()->create([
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
