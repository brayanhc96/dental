<?php

namespace App\Services;

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\FindingOrigin;
use App\Enums\OdontogramStatus;
use App\Enums\OdontogramType;
use App\Enums\ToothSurface;
use App\Exceptions\DomainRuleException;
use App\Models\MinsaFinding;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class OdontogramService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function view(Odontogram $odontogram): void
    {
        Gate::authorize('view', $odontogram);
        $this->audit->log('clinical_record.viewed', $odontogram);
    }

    public function openInitial(Patient $patient, Dentition $dentition, ?string $recordedOn = null): Odontogram
    {
        Gate::authorize('create', Odontogram::class);

        return DB::transaction(function () use ($patient, $dentition, $recordedOn): Odontogram {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            $active = Odontogram::query()
                ->where('patient_id', $patient->id)
                ->where('active_marker', 1)
                ->exists();

            if ($active) {
                throw new DomainRuleException('Este paciente ya tiene un odontograma vigente.', 'patient_id');
            }

            $version = (int) Odontogram::query()->where('patient_id', $patient->id)->max('version') + 1;

            $chart = Odontogram::query()->create([
                'patient_id' => $patient->id,
                'version' => $version,
                'type' => OdontogramType::Initial,
                'status' => OdontogramStatus::Active,
                'active_marker' => 1,
                'dentition' => $dentition,
                'recorded_on' => $recordedOn ?? ClinicClock::today()->toDateString(),
                'opened_by' => $this->actor()->id,
            ]);

            $this->audit->log('odontograms.opened', $chart, [], ['type' => 'initial', 'version' => $version]);

            return $chart;
        });
    }

    public function evolve(Odontogram $chart): Odontogram
    {
        Gate::authorize('close', $chart);

        return DB::transaction(function () use ($chart): Odontogram {
            $current = Odontogram::query()->whereKey($chart->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== OdontogramStatus::Active) {
                throw new DomainRuleException('Solo se evoluciona el odontograma vigente.', 'status');
            }

            $actor = $this->actor();
            $current->forceFill([
                'status' => OdontogramStatus::Closed,
                'active_marker' => null,
                'closed_at' => now(),
                'closed_by' => $actor->id,
            ])->save();

            $next = Odontogram::query()->create([
                'patient_id' => $current->patient_id,
                'version' => $current->version + 1,
                'type' => OdontogramType::Evolution,
                'status' => OdontogramStatus::Active,
                'active_marker' => 1,
                'dentition' => $current->dentition,
                'recorded_on' => ClinicClock::today()->toDateString(),
                'opened_by' => $actor->id,
            ]);

            $this->audit->log('odontograms.evolved', $next, ['from' => $current->id], ['version' => $next->version]);

            return $next;
        });
    }

    /**
     * @param  array{finding_code: string, tooth?: int|null, tooth_to?: int|null, arch?: string|null, surfaces?: list<string>|null, condition?: FindingCondition|null, abbreviation?: string|null, notes?: string|null}  $data
     */
    public function recordFinding(Odontogram $chart, array $data): OdontogramFinding
    {
        Gate::authorize('update', $chart);

        if ($chart->status !== OdontogramStatus::Active) {
            throw new DomainRuleException('El odontograma está cerrado.', 'status');
        }

        $catalog = MinsaFinding::query()->whereKey($data['finding_code'])->where('is_active', true)->first();

        if ($catalog === null) {
            throw ValidationException::withMessages(['finding_code' => 'Ese hallazgo no está en el catálogo MINSA.']);
        }

        $origin = $this->originFor((string) $catalog->marking_type);
        $condition = $this->conditionFor($catalog, $data['condition'] ?? null);
        $tooth = $data['tooth'] ?? null;
        $toothTo = $data['tooth_to'] ?? null;
        $arch = $data['arch'] ?? null;
        $surfaces = $this->surfacesFor($origin, $data['surfaces'] ?? null);
        $abbreviation = $this->abbreviationFor($catalog, $data['abbreviation'] ?? null);

        $this->assertLocation($chart->dentition, $origin, $tooth, $toothTo, $arch);

        $finding = OdontogramFinding::query()->create([
            'odontogram_id' => $chart->id,
            'finding_code' => $catalog->code,
            'tooth' => $origin === FindingOrigin::Arch ? null : $tooth,
            'tooth_to' => in_array($origin, [FindingOrigin::Between, FindingOrigin::Range], true) ? $toothTo : null,
            'arch' => $origin === FindingOrigin::Arch ? $arch : null,
            'surfaces' => $surfaces,
            'condition' => $condition,
            'abbreviation' => $abbreviation,
            'origin' => $origin,
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $this->actor()->id,
            'recorded_at' => now(),
        ]);

        $this->audit->log('odontogram_findings.recorded', $finding, [], ['finding_code' => $catalog->code]);

        return $finding;
    }

    public function voidFinding(OdontogramFinding $finding, string $reason): OdontogramFinding
    {
        Gate::authorize('voidFinding', $finding);

        $text = trim($reason);

        if (mb_strlen($text) < 3) {
            throw ValidationException::withMessages(['void_reason' => 'Escribe el motivo de la anulación.']);
        }

        if ($finding->voided_at !== null) {
            throw new DomainRuleException('Ese hallazgo ya está anulado.', 'voided_at');
        }

        $finding->forceFill([
            'voided_at' => now(),
            'voided_by' => $this->actor()->id,
            'void_reason' => $text,
        ])->save();

        $this->audit->log('odontogram_findings.voided', $finding, [], ['void_reason' => $text]);

        return $finding;
    }

    /** Especificaciones y observaciones (NTS 188, 5.14 y 5.15). Solo en el odontograma vigente; se audita si cambian. */
    public function saveNotes(Odontogram $chart, ?string $specifications, ?string $observations): Odontogram
    {
        Gate::authorize('update', $chart);

        if ($chart->status !== OdontogramStatus::Active) {
            throw new DomainRuleException('El odontograma está cerrado.', 'status');
        }

        $old = $chart->only(['specifications', 'observations']);
        $new = [
            'specifications' => $this->noteText($specifications),
            'observations' => $this->noteText($observations),
        ];

        if ($new === $old) {
            return $chart;
        }

        $chart->forceFill($new)->save();
        $this->audit->log('odontograms.notes_saved', $chart, $old, $new);

        return $chart;
    }

    private function noteText(?string $text): ?string
    {
        $value = trim((string) $text);

        if (mb_strlen($value) > 2000) {
            throw ValidationException::withMessages(['notes' => 'Las notas no pueden pasar de 2000 caracteres.']);
        }

        return $value === '' ? null : $value;
    }

    private function originFor(string $marking): FindingOrigin
    {
        if (str_contains($marking, 'cara')) {
            return FindingOrigin::Surface;
        }

        if (str_contains($marking, 'entre_piezas')) {
            return FindingOrigin::Between;
        }

        if (str_contains($marking, 'rango_piezas')) {
            return FindingOrigin::Range;
        }

        if (str_contains($marking, 'arcada')) {
            return FindingOrigin::Arch;
        }

        return FindingOrigin::Tooth;
    }

    private function conditionFor(MinsaFinding $catalog, ?FindingCondition $requested): FindingCondition
    {
        $fixed = match ($catalog->color_rule) {
            'siempre_rojo' => FindingCondition::Bad,
            'siempre_azul' => FindingCondition::Good,
            'azul_bueno_rojo_malo' => null,
            default => throw ValidationException::withMessages(['finding_code' => 'El catálogo no define el color de ese hallazgo.']),
        };

        if ($fixed === null) {
            if ($requested === null) {
                throw ValidationException::withMessages(['condition' => 'Indica si está en buen estado (azul) o mal estado (rojo).']);
            }

            return $requested;
        }

        if ($requested !== null && $requested !== $fixed) {
            throw ValidationException::withMessages(['condition' => 'Ese hallazgo tiene color fijo en la norma.']);
        }

        return $fixed;
    }

    /**
     * @param  list<string>|null  $surfaces
     * @return list<string>|null
     */
    private function surfacesFor(FindingOrigin $origin, ?array $surfaces): ?array
    {
        if ($origin !== FindingOrigin::Surface) {
            return null;
        }

        if ($surfaces === null || $surfaces === []) {
            throw ValidationException::withMessages(['surfaces' => 'Marca al menos una cara.']);
        }

        $allowed = array_map(fn (ToothSurface $surface) => $surface->value, ToothSurface::cases());
        $picked = [];

        foreach ($surfaces as $surface) {
            $value = strtoupper((string) $surface);

            if (! in_array($value, $allowed, true) || in_array($value, $picked, true)) {
                throw ValidationException::withMessages(['surfaces' => 'Cara inválida. Usa M, D, V, L u O.']);
            }

            $picked[] = $value;
        }

        return $picked;
    }

    private function abbreviationFor(MinsaFinding $catalog, ?string $abbreviation): ?string
    {
        $allowed = $catalog->abbreviations ?? [];
        $value = $abbreviation === null ? null : strtoupper(trim($abbreviation));

        if ($allowed === []) {
            return $value === '' ? null : $value;
        }

        if ($value === null || $value === '' || ! in_array($value, $allowed, true)) {
            throw ValidationException::withMessages(['abbreviation' => 'Elige una sigla del catálogo.']);
        }

        return $value;
    }

    private function assertLocation(Dentition $dentition, FindingOrigin $origin, ?int $tooth, ?int $toothTo, ?string $arch): void
    {
        if ($origin === FindingOrigin::Arch) {
            if (! in_array($arch, ['upper', 'lower'], true)) {
                throw ValidationException::withMessages(['arch' => 'Indica la arcada superior o inferior.']);
            }

            return;
        }

        if ($tooth === null || ! $dentition->accepts($tooth)) {
            throw ValidationException::withMessages(['tooth' => 'Esa pieza no corresponde a la dentición.']);
        }

        if (! in_array($origin, [FindingOrigin::Between, FindingOrigin::Range], true)) {
            return;
        }

        if ($toothTo === null || $toothTo === $tooth || ! $dentition->accepts($toothTo)) {
            throw ValidationException::withMessages(['tooth_to' => 'Indica la segunda pieza.']);
        }
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
