<?php

namespace App\Services;

use App\Enums\PeriodontogramStatus;
use App\Enums\PerioPrognosis;
use App\Exceptions\DomainRuleException;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\PeriodontogramSite;
use App\Models\PeriodontogramSnapshot;
use App\Models\PeriodontogramTooth;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\PeriodontalIndices;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Periodontograma por snapshots (port DentalPin, ADR 0013 adaptado a Laravel).
 *
 * - Un borrador por paciente (draft_marker + unique). Abrir es idempotente.
 * - Al abrir se copian del odontograma MINSA vigente las piezas ausentes e implantes; el odontograma
 *   nunca se escribe desde aquí.
 * - Cerrar congela los índices en `indices`; un examen cerrado no se edita ni se borra.
 * - Solo dentición permanente (FDI 11–48), 6 sitios por pieza.
 */
final class PeriodontogramService
{
    /** Orden de pantalla: cuadrante 1 (der. del paciente) a la izquierda. */
    public const UPPER_TEETH = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];

    public const LOWER_TEETH = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];

    public const SITES = ['MV', 'V', 'DV', 'ML', 'L', 'DL'];

    public const FURCATIONS = ['0', 'I', 'II', 'III'];

    public const PD_MIN = 0;

    public const PD_MAX = 15;

    public const GM_MIN = -5;

    public const GM_MAX = 10;

    public const KG_MAX = 20;

    public const NOTES_MAX = 2000;

    private const SITE_FIELDS = ['probing_depth_mm', 'gingival_margin_mm', 'bleeding', 'plaque', 'suppuration'];

    private const TOOTH_FIELDS = ['is_present', 'is_implant', 'mobility', 'furcation_buccal', 'furcation_lingual', 'prognosis', 'keratinized_gingiva_mm'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<int> */
    public static function teeth(): array
    {
        return [...self::UPPER_TEETH, ...self::LOWER_TEETH];
    }

    /**
     * Sitios de una cara en orden de pantalla (mesial hacia la línea media).
     *
     * @param  'buccal'|'lingual'  $face
     * @return list<string>
     */
    public static function displaySites(int $tooth, string $face): array
    {
        $quadrant = intdiv($tooth, 10);
        $sites = $face === 'buccal' ? ['DV', 'V', 'MV'] : ['DL', 'L', 'ML'];

        return in_array($quadrant, [1, 4], true) ? $sites : array_reverse($sites);
    }

    public function draftFor(Patient $patient): ?PeriodontogramSnapshot
    {
        return PeriodontogramSnapshot::query()
            ->where('patient_id', $patient->id)
            ->where('status', PeriodontogramStatus::Draft)
            ->first();
    }

    /** Abre (o devuelve) el borrador del paciente con ausencias e implantes leídos del odontograma. */
    public function openDraft(Patient $patient): PeriodontogramSnapshot
    {
        Gate::authorize('create', PeriodontogramSnapshot::class);
        $actor = $this->actor();

        return DB::transaction(function () use ($patient, $actor): PeriodontogramSnapshot {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();

            $existing = $this->draftFor($patient);

            if ($existing !== null) {
                return $existing;
            }

            $flags = $this->odontogramFlags($patient);

            $snapshot = PeriodontogramSnapshot::query()->create([
                'patient_id' => $patient->id,
                'status' => PeriodontogramStatus::Draft,
                'draft_marker' => 1,
                'recorded_on' => ClinicClock::today()->toDateString(),
                'recorded_by' => $actor->id,
            ]);

            foreach (self::teeth() as $tooth) {
                $snapshot->teeth()->create([
                    'tooth_number' => $tooth,
                    'is_present' => ! in_array($tooth, $flags['missing'], true),
                    'is_implant' => in_array($tooth, $flags['implants'], true),
                ]);
            }

            $this->audit->log('periodontogram.opened', $snapshot, [], [
                'patient_id' => $patient->id,
                'missing_from_odontogram' => $flags['missing'],
                'implants_from_odontogram' => $flags['implants'],
            ]);

            return $snapshot;
        });
    }

    /**
     * Piezas ausentes e implantes según el odontograma vigente (o el último, si ninguno está vigente).
     * Solo lectura: hallazgos no anulados ni resueltos. Un implante cuenta como pieza presente (se sonda).
     *
     * @return array{missing: list<int>, implants: list<int>}
     */
    public function odontogramFlags(Patient $patient): array
    {
        $chart = $patient->activeOdontogram()
            ?? Odontogram::query()->where('patient_id', $patient->id)->orderByDesc('id')->first();

        if ($chart === null) {
            return ['missing' => [], 'implants' => []];
        }

        $findings = OdontogramFinding::query()
            ->where('odontogram_id', $chart->id)
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->whereIn('finding_code', ['pieza_ausente', 'edentulo_total', 'implante_dental'])
            ->get();

        $missing = [];
        $implants = [];

        foreach ($findings as $finding) {
            if ($finding->finding_code === 'pieza_ausente') {
                $missing = [...$missing, ...$this->findingTeeth($finding)];
            } elseif ($finding->finding_code === 'implante_dental') {
                $implants = [...$implants, ...$this->findingTeeth($finding)];
            } elseif ($finding->arch === 'upper') {
                $missing = [...$missing, ...self::UPPER_TEETH];
            } elseif ($finding->arch === 'lower') {
                $missing = [...$missing, ...self::LOWER_TEETH];
            }
        }

        $valid = self::teeth();
        $implants = array_values(array_unique(array_intersect($implants, $valid)));
        $missing = array_values(array_diff(array_unique(array_intersect($missing, $valid)), $implants));
        sort($missing);
        sort($implants);

        return ['missing' => $missing, 'implants' => $implants];
    }

    /**
     * Cambia datos de pieza (ausente, implante, movilidad, furca, pronóstico, encía queratinizada).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateTooth(PeriodontogramSnapshot $snapshot, int $tooth, array $data): PeriodontogramTooth
    {
        Gate::authorize('update', $snapshot);
        $this->assertDraft($snapshot);
        $this->assertTooth($tooth);

        $data = $this->normalize(array_intersect_key($data, array_flip(self::TOOTH_FIELDS)));

        $validated = Validator::make($data, [
            'is_present' => ['sometimes', 'boolean'],
            'is_implant' => ['sometimes', 'boolean'],
            'mobility' => ['sometimes', 'nullable', 'integer', 'between:0,3'],
            'furcation_buccal' => ['sometimes', 'nullable', Rule::in(self::FURCATIONS)],
            'furcation_lingual' => ['sometimes', 'nullable', Rule::in(self::FURCATIONS)],
            'prognosis' => ['sometimes', 'nullable', Rule::enum(PerioPrognosis::class)],
            'keratinized_gingiva_mm' => ['sometimes', 'nullable', 'integer', 'between:0,'.self::KG_MAX],
        ], [
            'mobility.*' => 'La movilidad va de 0 a 3 (Miller).',
            'furcation_buccal.*' => 'Furca: 0, I, II o III.',
            'furcation_lingual.*' => 'Furca: 0, I, II o III.',
            'prognosis.*' => 'Pronóstico inválido.',
            'keratinized_gingiva_mm.*' => 'La encía queratinizada va de 0 a '.self::KG_MAX.' mm.',
            'is_present.*' => 'Valor inválido.',
            'is_implant.*' => 'Valor inválido.',
        ])->validate();

        foreach (['is_present', 'is_implant'] as $flag) {
            if (array_key_exists($flag, $validated)) {
                $validated[$flag] = (bool) $validated[$flag];
            }
        }

        foreach (['mobility', 'keratinized_gingiva_mm'] as $int) {
            if (array_key_exists($int, $validated) && $validated[$int] !== null) {
                $validated[$int] = (int) $validated[$int];
            }
        }

        // Pieza ausente no puede ser implante (el implante ya cuenta como presente).
        if (($validated['is_implant'] ?? false) === true) {
            $validated['is_present'] = true;
        }

        if (($validated['is_present'] ?? true) === false) {
            $validated['is_implant'] = false;
        }

        return DB::transaction(function () use ($snapshot, $tooth, $validated): PeriodontogramTooth {
            $row = $snapshot->teeth()->firstOrCreate(['tooth_number' => $tooth]);
            $row->fill($validated)->save();

            return $row;
        });
    }

    /**
     * Guarda uno o más valores de un sitio. Crea el sitio la primera vez (carga perezosa).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSite(PeriodontogramSnapshot $snapshot, int $tooth, string $site, array $data): PeriodontogramSite
    {
        Gate::authorize('update', $snapshot);
        $this->assertDraft($snapshot);
        $this->assertTooth($tooth);

        $site = strtoupper(trim($site));

        if (! in_array($site, self::SITES, true)) {
            throw ValidationException::withMessages(['site' => 'Sitio inválido. Usa MV, V, DV, ML, L o DL.']);
        }

        $toothRow = $snapshot->teeth()->where('tooth_number', $tooth)->first();

        if ($toothRow !== null && ! $toothRow->is_present) {
            throw new DomainRuleException("La pieza {$tooth} está marcada como ausente.");
        }

        $data = $this->normalize(array_intersect_key($data, array_flip(self::SITE_FIELDS)));

        $validated = Validator::make($data, [
            'probing_depth_mm' => ['sometimes', 'nullable', 'integer', 'between:'.self::PD_MIN.','.self::PD_MAX],
            'gingival_margin_mm' => ['sometimes', 'nullable', 'integer', 'between:'.self::GM_MIN.','.self::GM_MAX],
            'bleeding' => ['sometimes', 'boolean'],
            'plaque' => ['sometimes', 'boolean'],
            'suppuration' => ['sometimes', 'boolean'],
        ], [
            'probing_depth_mm.*' => 'La profundidad de sondaje va de '.self::PD_MIN.' a '.self::PD_MAX.' mm.',
            'gingival_margin_mm.*' => 'El margen gingival va de '.self::GM_MIN.' a '.self::GM_MAX.' mm.',
            'bleeding.*' => 'Valor inválido.',
            'plaque.*' => 'Valor inválido.',
            'suppuration.*' => 'Valor inválido.',
        ])->validate();

        foreach ($validated as $field => $value) {
            if ($value === null) {
                continue;
            }

            $validated[$field] = in_array($field, ['bleeding', 'plaque', 'suppuration'], true) ? (bool) $value : (int) $value;
        }

        return DB::transaction(function () use ($snapshot, $tooth, $site, $validated): PeriodontogramSite {
            $row = $snapshot->sites()->firstOrCreate(['tooth_number' => $tooth, 'site_code' => $site]);
            $row->fill($validated)->save();

            return $row;
        });
    }

    /** Invierte sangrado, placa o supuración de un sitio (atajos b / p / s del teclado). */
    public function toggleSiteFlag(PeriodontogramSnapshot $snapshot, int $tooth, string $site, string $flag): PeriodontogramSite
    {
        if (! in_array($flag, ['bleeding', 'plaque', 'suppuration'], true)) {
            throw ValidationException::withMessages(['site' => 'Marca inválida.']);
        }

        $current = $snapshot->sites()
            ->where('tooth_number', $tooth)
            ->where('site_code', strtoupper(trim($site)))
            ->value($flag);

        return $this->updateSite($snapshot, $tooth, $site, [$flag => ! (bool) $current]);
    }

    public function updateNotes(PeriodontogramSnapshot $snapshot, ?string $notes): PeriodontogramSnapshot
    {
        Gate::authorize('update', $snapshot);
        $this->assertDraft($snapshot);

        $snapshot->forceFill(['notes' => $this->cleanNotes($notes)])->save();

        return $snapshot;
    }

    /** Cierra el examen: congela índices y libera el borrador. */
    public function close(PeriodontogramSnapshot $snapshot, ?string $notes = null): PeriodontogramSnapshot
    {
        Gate::authorize('update', $snapshot);
        $actor = $this->actor();

        return DB::transaction(function () use ($snapshot, $notes, $actor): PeriodontogramSnapshot {
            $locked = PeriodontogramSnapshot::query()->whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);

            $measured = $locked->sites()->whereNotNull('probing_depth_mm')->exists();

            if (! $measured) {
                throw new DomainRuleException('Registra al menos una profundidad de sondaje antes de cerrar el examen.');
            }

            $indices = $this->computeIndices($locked);

            $locked->forceFill([
                'status' => PeriodontogramStatus::Closed,
                'draft_marker' => null,
                'closed_at' => now(),
                'closed_by' => $actor->id,
                'indices' => $indices,
                'notes' => $notes === null ? $locked->notes : $this->cleanNotes($notes),
            ])->save();

            $this->audit->log('periodontogram.closed', $locked, ['status' => PeriodontogramStatus::Draft->value], [
                'status' => PeriodontogramStatus::Closed->value,
                'indices' => $indices,
            ]);

            return $locked;
        });
    }

    /** Descarta un borrador (los cerrados son inmutables). */
    public function discard(PeriodontogramSnapshot $snapshot): void
    {
        Gate::authorize('delete', $snapshot);
        $this->assertDraft($snapshot);

        DB::transaction(function () use ($snapshot): void {
            $this->audit->log('periodontogram.discarded', $snapshot, [
                'patient_id' => $snapshot->patient_id,
                'recorded_on' => $snapshot->recorded_on->toDateString(),
            ]);

            $snapshot->sites()->delete();
            $snapshot->teeth()->delete();
            $snapshot->delete();
        });
    }

    /**
     * Índices vigentes: congelados si el examen está cerrado; en vivo si es borrador.
     *
     * @return array<string, int|float|null>
     */
    public function indices(PeriodontogramSnapshot $snapshot): array
    {
        if (! $snapshot->isDraft() && is_array($snapshot->indices)) {
            return $snapshot->indices;
        }

        return $this->computeIndices($snapshot);
    }

    /** @return array<string, int|float|null> */
    public function computeIndices(PeriodontogramSnapshot $snapshot): array
    {
        $present = $snapshot->teeth()->pluck('is_present', 'tooth_number')
            ->map(fn ($value): bool => (bool) $value)
            ->all();

        $sites = $snapshot->sites()
            ->get(['tooth_number', 'probing_depth_mm', 'gingival_margin_mm', 'bleeding', 'plaque', 'suppuration'])
            ->map(fn (PeriodontogramSite $site): array => [
                'tooth_number' => $site->tooth_number,
                'probing_depth_mm' => $site->probing_depth_mm,
                'gingival_margin_mm' => $site->gingival_margin_mm,
                'bleeding' => $site->bleeding,
                'plaque' => $site->plaque,
                'suppuration' => $site->suppuration,
            ]);

        return PeriodontalIndices::compute($present, $sites);
    }

    /**
     * Grilla completa del examen: [diente => ['tooth' => datos, 'sites' => [código => datos]]].
     * Los dientes/sitios sin fila se devuelven vacíos (presentes por defecto).
     *
     * @return array<int, array{tooth: array<string, mixed>, sites: array<string, array<string, mixed>>}>
     */
    public function grid(PeriodontogramSnapshot $snapshot): array
    {
        $teeth = $snapshot->teeth()->get()->keyBy('tooth_number');
        $sites = $snapshot->sites()->get()->groupBy('tooth_number');
        $grid = [];

        foreach (self::teeth() as $number) {
            /** @var PeriodontogramTooth|null $tooth */
            $tooth = $teeth->get($number);
            $toothSites = $sites->get($number, collect())->keyBy('site_code');

            $row = [
                'tooth' => [
                    'is_present' => $tooth !== null ? $tooth->is_present : true,
                    'is_implant' => $tooth !== null ? $tooth->is_implant : false,
                    'mobility' => $tooth?->mobility,
                    'furcation_buccal' => $tooth?->furcation_buccal,
                    'furcation_lingual' => $tooth?->furcation_lingual,
                    'prognosis' => $tooth?->prognosis?->value,
                    'keratinized_gingiva_mm' => $tooth?->keratinized_gingiva_mm,
                ],
                'sites' => [],
            ];

            foreach (self::SITES as $code) {
                /** @var PeriodontogramSite|null $site */
                $site = $toothSites->get($code);
                $row['sites'][$code] = [
                    'probing_depth_mm' => $site?->probing_depth_mm,
                    'gingival_margin_mm' => $site?->gingival_margin_mm,
                    'cal' => $site?->cal(),
                    'bleeding' => $site !== null ? $site->bleeding : false,
                    'plaque' => $site !== null ? $site->plaque : false,
                    'suppuration' => $site !== null ? $site->suppuration : false,
                ];
            }

            $grid[$number] = $row;
        }

        return $grid;
    }

    /**
     * Compara dos exámenes del mismo paciente (de → a). Diferencias de índices y sitios cuya
     * profundidad de sondaje cambió (positivo = empeoró).
     *
     * @return array{indices: array<string, array{from: int|float|null, to: int|float|null, delta: int|float|null}>, worsened: list<array{tooth: int, site: string, from: int, to: int, delta: int}>, improved: list<array{tooth: int, site: string, from: int, to: int, delta: int}>}
     */
    public function compare(PeriodontogramSnapshot $from, PeriodontogramSnapshot $to): array
    {
        Gate::authorize('view', $from);
        Gate::authorize('view', $to);

        if ((int) $from->patient_id !== (int) $to->patient_id) {
            throw new DomainRuleException('Solo se comparan exámenes del mismo paciente.');
        }

        $a = $this->indices($from);
        $b = $this->indices($to);
        $indices = [];

        foreach (['bop_pct', 'pi_pct', 'cal_mean_mm', 'sites_4mm', 'deep_teeth_5mm'] as $key) {
            $x = $a[$key] ?? null;
            $y = $b[$key] ?? null;
            $indices[$key] = [
                'from' => $x,
                'to' => $y,
                'delta' => ($x === null || $y === null) ? null : round((float) $y - (float) $x, 2),
            ];
        }

        $before = $this->depthMap($from);
        $after = $this->depthMap($to);
        $worsened = [];
        $improved = [];

        foreach ($after as $key => $depth) {
            if (! array_key_exists($key, $before)) {
                continue;
            }

            $delta = $depth - $before[$key];

            if ($delta === 0) {
                continue;
            }

            [$tooth, $site] = explode('-', $key);
            $entry = ['tooth' => (int) $tooth, 'site' => $site, 'from' => $before[$key], 'to' => $depth, 'delta' => $delta];

            if ($delta > 0) {
                $worsened[] = $entry;
            } else {
                $improved[] = $entry;
            }
        }

        usort($worsened, fn (array $p, array $q): int => $q['delta'] <=> $p['delta']);
        usort($improved, fn (array $p, array $q): int => $p['delta'] <=> $q['delta']);

        return ['indices' => $indices, 'worsened' => $worsened, 'improved' => $improved];
    }

    /** @return array<string, int> "diente-sitio" => PS (solo sitios medidos de piezas presentes) */
    private function depthMap(PeriodontogramSnapshot $snapshot): array
    {
        $absent = $snapshot->teeth()->where('is_present', false)->pluck('tooth_number')->all();

        return $snapshot->sites()
            ->whereNotNull('probing_depth_mm')
            ->whereNotIn('tooth_number', $absent)
            ->get(['tooth_number', 'site_code', 'probing_depth_mm'])
            ->mapWithKeys(fn (PeriodontogramSite $site): array => [
                $site->tooth_number.'-'.$site->site_code => (int) $site->probing_depth_mm,
            ])
            ->all();
    }

    /** @return list<int> */
    private function findingTeeth(OdontogramFinding $finding): array
    {
        $teeth = [];

        if ($finding->tooth !== null) {
            $teeth[] = (int) $finding->tooth;
        }

        foreach ((array) ($finding->teeth ?? []) as $tooth) {
            if (is_numeric($tooth)) {
                $teeth[] = (int) $tooth;
            }
        }

        return $teeth;
    }

    /**
     * Cadena vacía de un input → null. Los checkbox llegan como bool.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' ? null : $value;
            }
        }

        return $data;
    }

    private function cleanNotes(?string $notes): ?string
    {
        $notes = trim((string) $notes);

        return $notes === '' ? null : mb_substr($notes, 0, self::NOTES_MAX);
    }

    private function assertDraft(PeriodontogramSnapshot $snapshot): void
    {
        if (! $snapshot->isDraft()) {
            throw new DomainRuleException('El examen está cerrado y no se puede modificar.');
        }
    }

    private function assertTooth(int $tooth): void
    {
        if (! in_array($tooth, self::teeth(), true)) {
            throw ValidationException::withMessages(['tooth' => 'Pieza inválida. El periodontograma usa dentición permanente (11–48).']);
        }
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException('Inicia sesión.');
        }

        return $user;
    }
}
