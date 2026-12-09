<?php

namespace App\Services;

use App\Enums\PerioFurcation;
use App\Enums\PerioPrognosis;
use App\Enums\PerioSnapshotStatus;
use App\Events\PeriodontogramSnapshotClosed;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\PeriodontogramSite;
use App\Models\PeriodontogramSnapshot;
use App\Models\PeriodontogramTooth;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Periodontograma SEPA (réplica funcional de DentalPin `periodontogram`), módulo aparte del odontograma MINSA.
 *
 * Reglas:
 * - Sesión fechada borrador → cerrada; cerrada es inmutable (correcciones = nueva sesión). Un borrador por paciente.
 * - Al abrir el borrador se crean las 32 piezas permanentes; ausentes e implantes se leen (solo lectura) del
 *   odontograma MINSA más reciente del paciente. Los sitios se crean solo al registrar un valor.
 * - Índices: denominador = 6 × piezas presentes (no los sitios rellenados). Vivos en borrador, congelados al cerrar.
 * - Historial: solo sesiones cerradas, una por día (Lima); si hay varias el mismo día gana la última.
 */
final class PeriodontogramService
{
    public const READ = 'periodontogram.read';

    public const WRITE = 'periodontogram.write';

    /** Sitios SEPA: vestibular (MV V DV) y palatino/lingual (ML L DL). */
    public const VESTIBULAR_SITES = ['MV', 'V', 'DV'];

    public const PALATAL_SITES = ['ML', 'L', 'DL'];

    public const SITE_CODES = ['MV', 'V', 'DV', 'ML', 'L', 'DL'];

    public const SITES_PER_TOOTH = 6;

    public const DEEP_POCKET_THRESHOLD_MM = 5;

    /** Campos editables por pieza y por sitio (los mismos del PATCH de la referencia). */
    public const TOOTH_FIELDS = ['is_present', 'is_implant', 'mobility', 'prognosis', 'furcation_buccal', 'furcation_lingual', 'keratinized_gingiva_mm'];

    public const SITE_FIELDS = ['probing_depth_mm', 'gingival_margin_mm', 'bleeding_on_probing', 'plaque', 'suppuration'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Dentición permanente FDI 11–48 (los cuatro cuadrantes, posiciones 1–8).
     *
     * @return list<int>
     */
    public static function teeth(): array
    {
        $out = [];
        foreach ([1, 2, 3, 4] as $quadrant) {
            foreach (range(1, 8) as $position) {
                $out[] = $quadrant * 10 + $position;
            }
        }

        return $out;
    }

    /**
     * Orden de columnas del gráfico: superior 18→11 · 21→28; inferior 48→41 · 31→38.
     *
     * @return list<int>
     */
    public static function archOrder(string $arch): array
    {
        return $arch === 'upper'
            ? [...range(18, 11), ...range(21, 28)]
            : [...range(48, 41), ...range(31, 38)];
    }

    // ----- Lectura ---------------------------------------------------------

    /**
     * @return Collection<int, PeriodontogramSnapshot>
     */
    public function snapshots(Patient $patient): Collection
    {
        return PeriodontogramSnapshot::query()
            ->where('patient_id', $patient->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get();
    }

    public function activeDraft(Patient $patient): ?PeriodontogramSnapshot
    {
        return PeriodontogramSnapshot::query()
            ->where('patient_id', $patient->id)
            ->where('status', PerioSnapshotStatus::Draft->value)
            ->first();
    }

    public function find(Patient $patient, int $snapshotId): PeriodontogramSnapshot
    {
        return PeriodontogramSnapshot::query()
            ->where('patient_id', $patient->id)
            ->with(['teeth.sites'])
            ->findOrFail($snapshotId);
    }

    /**
     * Sesiones cerradas, una por día de Lima (gana la última cerrada ese día), en orden cronológico.
     * `change_count` = sitios con sondaje registrado en esa sesión.
     *
     * @return list<array{snapshot_id: int, date: string, change_count: int}>
     */
    public function timeline(Patient $patient): array
    {
        $rows = PeriodontogramSnapshot::query()
            ->where('patient_id', $patient->id)
            ->where('status', PerioSnapshotStatus::Closed->value)
            ->withCount(['sites as change_count' => fn ($q) => $q->whereNotNull('probing_depth_mm')])
            ->orderBy('closed_at')
            ->orderBy('id')
            ->get();

        $byDate = [];
        foreach ($rows as $row) {
            $date = ClinicClock::localDate($row->closed_at);
            $byDate[$date] = ['snapshot_id' => (int) $row->id, 'date' => $date, 'change_count' => (int) $row->getAttribute('change_count')];
        }

        return array_values($byDate);
    }

    /**
     * Índices congelados si la sesión está cerrada; si es borrador, calculados en vivo.
     *
     * @return array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int}
     */
    public function indices(PeriodontogramSnapshot $snapshot): array
    {
        if (! $snapshot->isDraft() && is_array($snapshot->indices)) {
            return $snapshot->indices;
        }

        return self::computeIndices($snapshot->teeth()->with('sites')->get());
    }

    /**
     * BoP % y placa % = sitios marcados / (6 × piezas presentes). CAL medio = Σ(sondaje + margen) de los sitios
     * con ambos datos / (6 × piezas presentes). Bolsas ≥ 5 mm = piezas presentes con algún sitio ≥ 5 mm.
     * Los implantes cuentan como presentes; las piezas ausentes no cuentan ni arriba ni abajo.
     *
     * @param  iterable<PeriodontogramTooth>  $teeth  con `sites` cargado
     * @return array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int}
     */
    public static function computeIndices(iterable $teeth): array
    {
        $present = collect($teeth)->filter(fn (PeriodontogramTooth $t) => $t->is_present);
        $total = self::SITES_PER_TOOTH * $present->count();
        $sites = $present->flatMap(fn (PeriodontogramTooth $t) => $t->sites);

        $bleeding = $sites->filter(fn (PeriodontogramSite $s) => $s->bleeding_on_probing)->count();
        $plaque = $sites->filter(fn (PeriodontogramSite $s) => $s->plaque)->count();
        $calSum = $sites->sum(fn (PeriodontogramSite $s) => $s->cal() ?? 0);
        $deep = $present->filter(fn (PeriodontogramTooth $t) => $t->sites->contains(
            fn (PeriodontogramSite $s) => $s->probing_depth_mm !== null && $s->probing_depth_mm >= self::DEEP_POCKET_THRESHOLD_MM
        ))->count();

        return [
            'bop_pct' => $total === 0 ? 0.0 : round(100 * $bleeding / $total, 2),
            'pi_pct' => $total === 0 ? 0.0 : round(100 * $plaque / $total, 2),
            'cal_mean_mm' => $total === 0 ? 0.0 : round($calSum / $total, 2),
            'deep_pockets_count' => $deep,
        ];
    }

    /**
     * Comparación entre dos sesiones (pedido del dueño; DentalPin solo deja ver sesiones pasadas):
     * índices de ambas con su diferencia (B − A) y los sitios cuyo sondaje cambió.
     *
     * @return array{
     *     a: array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int},
     *     b: array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int},
     *     delta: array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int},
     *     sites: list<array{tooth: int, site: string, before: int|null, after: int|null, diff: int|null}>
     * }
     */
    public function compare(PeriodontogramSnapshot $a, PeriodontogramSnapshot $b): array
    {
        abort_unless($a->patient_id === $b->patient_id, 404);

        $ia = $this->indices($a);
        $ib = $this->indices($b);
        $delta = [];
        foreach ($ia as $key => $value) {
            $delta[$key] = $key === 'deep_pockets_count' ? (int) $ib[$key] - (int) $value : round((float) $ib[$key] - (float) $value, 2);
        }

        $pdA = $a->sites()->get()->mapWithKeys(fn (PeriodontogramSite $s) => [$s->tooth_number.'-'.$s->site_code => $s->probing_depth_mm]);
        $pdB = $b->sites()->get()->mapWithKeys(fn (PeriodontogramSite $s) => [$s->tooth_number.'-'.$s->site_code => $s->probing_depth_mm]);

        $sites = [];
        foreach ([...self::archOrder('upper'), ...self::archOrder('lower')] as $tooth) {
            foreach (self::SITE_CODES as $code) {
                $key = $tooth.'-'.$code;
                $before = $pdA[$key] ?? null;
                $after = $pdB[$key] ?? null;
                if ($before !== $after) {
                    $sites[] = [
                        'tooth' => $tooth,
                        'site' => $code,
                        'before' => $before,
                        'after' => $after,
                        'diff' => $before !== null && $after !== null ? $after - $before : null,
                    ];
                }
            }
        }

        /** @var array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int} $delta */
        return ['a' => $ia, 'b' => $ib, 'delta' => $delta, 'sites' => $sites];
    }

    // ----- Escritura -------------------------------------------------------

    /**
     * Idempotente: devuelve el borrador activo o abre uno nuevo con las 32 piezas permanentes.
     *
     * @return array{0: PeriodontogramSnapshot, 1: bool} [sesión, creada]
     */
    public function openDraft(Patient $patient, User $user): array
    {
        return DB::transaction(function () use ($patient, $user) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            $existing = $this->activeDraft($patient);
            if ($existing !== null) {
                return [$existing, false];
            }

            $snapshot = PeriodontogramSnapshot::query()->create([
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'status' => PerioSnapshotStatus::Draft,
                'draft_marker' => 1,
                'recorded_at' => now(),
                'recorded_by' => $user->id,
            ]);

            $flags = $this->odontogramFlags($patient);
            $now = now();
            $rows = [];
            foreach (self::teeth() as $tooth) {
                $rows[] = [
                    'snapshot_id' => $snapshot->id,
                    'tooth_number' => $tooth,
                    'is_present' => $flags[$tooth]['is_present'] ?? true,
                    'is_implant' => $flags[$tooth]['is_implant'] ?? false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            PeriodontogramTooth::query()->insert($rows);

            $this->audit->log('periodontogram.draft_opened', $snapshot, [], ['patient_id' => $patient->id]);

            return [$snapshot, true];
        });
    }

    /**
     * Lee (sin modificar) los odontogramas MINSA del paciente: pieza ausente → no presente; implante dental →
     * implante (y presente). Se recorren todas las versiones en orden (inicial y evoluciones, que empiezan
     * vacías) y gana el último hallazgo de cada pieza. Solo dentición permanente; anulados no cuentan.
     *
     * @return array<int, array{is_present: bool, is_implant: bool}>
     */
    private function odontogramFlags(Patient $patient): array
    {
        $chartIds = Odontogram::query()->where('patient_id', $patient->id)->orderBy('version')->pluck('id')->all();
        if ($chartIds === []) {
            return [];
        }
        $order = array_flip($chartIds);

        $findings = OdontogramFinding::query()
            ->whereIn('odontogram_id', $chartIds)
            ->whereNull('voided_at')
            ->whereIn('finding_code', ['pieza_ausente', 'implante_dental'])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (OdontogramFinding $f) => $order[$f->odontogram_id], SORT_REGULAR)
            ->values();

        $valid = self::teeth();
        $flags = [];
        foreach ($findings as $finding) {
            if ($finding->finding_code === 'pieza_ausente' && $finding->resolved_at !== null) {
                continue;
            }
            $numbers = array_filter([$finding->tooth, ...((array) ($finding->teeth ?? []))], fn ($n) => is_numeric($n));
            foreach ($numbers as $number) {
                $number = (int) $number;
                if (in_array($number, $valid, true)) {
                    $implant = $finding->finding_code === 'implante_dental';
                    $flags[$number] = ['is_present' => $implant, 'is_implant' => $implant];
                }
            }
        }

        return $flags;
    }

    /**
     * @param  array<string, mixed>  $patch  solo las claves presentes se actualizan
     */
    public function updateTooth(PeriodontogramSnapshot $snapshot, int $toothNumber, array $patch): PeriodontogramTooth
    {
        $patch = array_intersect_key($patch, array_flip(self::TOOTH_FIELDS));

        $data = Validator::make($patch, [
            'is_present' => ['sometimes', 'boolean'],
            'is_implant' => ['sometimes', 'boolean'],
            'mobility' => ['sometimes', 'nullable', 'integer', 'between:0,3'],
            'prognosis' => ['sometimes', 'nullable', Rule::enum(PerioPrognosis::class)],
            'furcation_buccal' => ['sometimes', 'nullable', Rule::enum(PerioFurcation::class)],
            'furcation_lingual' => ['sometimes', 'nullable', Rule::enum(PerioFurcation::class)],
            'keratinized_gingiva_mm' => ['sometimes', 'nullable', 'integer', 'between:0,20'],
        ], [], [
            'mobility' => 'movilidad',
            'prognosis' => 'pronóstico',
            'furcation_buccal' => 'furca vestibular',
            'furcation_lingual' => 'furca lingual/palatina',
            'keratinized_gingiva_mm' => 'anchura de encía',
        ])->validate();

        return DB::transaction(function () use ($snapshot, $toothNumber, $data) {
            $this->lockDraft($snapshot);
            $tooth = $this->tooth($snapshot, $toothNumber);
            // En una pieza ausente solo se puede cambiar si está presente o es implante.
            if (! $tooth->is_present && ! ($data['is_present'] ?? false) && array_diff(array_keys($data), ['is_present', 'is_implant']) !== []) {
                throw ValidationException::withMessages(['tooth' => 'La pieza '.$toothNumber.' está marcada como ausente.']);
            }
            $tooth->fill($data)->save();

            return $tooth;
        });
    }

    /**
     * @param  array<string, mixed>  $patch  solo las claves presentes se actualizan
     */
    public function updateSite(PeriodontogramSnapshot $snapshot, int $toothNumber, string $siteCode, array $patch): PeriodontogramSite
    {
        if (! in_array($siteCode, self::SITE_CODES, true)) {
            throw ValidationException::withMessages(['site_code' => 'Sitio de sondaje no válido: '.$siteCode.'.']);
        }
        $patch = array_intersect_key($patch, array_flip(self::SITE_FIELDS));

        $data = Validator::make($patch, [
            'probing_depth_mm' => ['sometimes', 'nullable', 'integer', 'between:0,15'],
            'gingival_margin_mm' => ['sometimes', 'nullable', 'integer', 'between:-5,10'],
            'bleeding_on_probing' => ['sometimes', 'boolean'],
            'plaque' => ['sometimes', 'boolean'],
            'suppuration' => ['sometimes', 'boolean'],
        ], [], [
            'probing_depth_mm' => 'sondaje',
            'gingival_margin_mm' => 'margen gingival',
        ])->validate();

        // El bloqueo de la sesión serializa las escrituras: sin choques con el índice único ni con el cierre.
        return DB::transaction(function () use ($snapshot, $toothNumber, $siteCode, $data) {
            $this->lockDraft($snapshot);
            $tooth = $this->tooth($snapshot, $toothNumber);
            if (! $tooth->is_present) {
                throw ValidationException::withMessages(['tooth' => 'La pieza '.$toothNumber.' está marcada como ausente.']);
            }

            $site = PeriodontogramSite::query()->firstOrNew([
                'snapshot_id' => $snapshot->id,
                'tooth_number' => $toothNumber,
                'site_code' => $siteCode,
            ], ['tooth_id' => $tooth->id]);
            $site->fill($data)->save();

            return $site;
        });
    }

    public function close(PeriodontogramSnapshot $snapshot, User $user, ?string $notes = null): PeriodontogramSnapshot
    {
        $notes = $notes !== null ? trim($notes) : null;
        if ($notes !== null && mb_strlen($notes) > 5000) {
            throw ValidationException::withMessages(['notes' => 'La nota no puede superar 5000 caracteres.']);
        }

        $closed = DB::transaction(function () use ($snapshot, $user, $notes) {
            $locked = $this->lockDraft($snapshot, 'La sesión ya está cerrada.');
            $locked->forceFill([
                'indices' => self::computeIndices($locked->teeth()->with('sites')->get()),
                'status' => PerioSnapshotStatus::Closed,
                'draft_marker' => null,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'notes' => $notes !== null && $notes !== '' ? $notes : $locked->notes,
            ])->save();

            $this->audit->log('periodontogram.closed', $locked, [], ['indices' => $locked->indices]);

            return $locked;
        });

        $snapshot->setRawAttributes($closed->getAttributes(), true);

        /** @var array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int} $indices */
        $indices = $closed->indices;
        PeriodontogramSnapshotClosed::dispatch(
            (int) $closed->clinic_id,
            $closed->patient_id,
            $closed->id,
            $user->id,
            $closed->closed_at?->toIso8601String() ?? '',
            $indices,
        );

        return $closed;
    }

    /** Solo un borrador se puede descartar (borra la sesión con sus piezas y sitios). */
    public function discard(PeriodontogramSnapshot $snapshot): void
    {
        DB::transaction(function () use ($snapshot) {
            $locked = $this->lockDraft($snapshot, 'Solo se puede descartar un borrador; las sesiones cerradas se conservan.');
            $patient = Patient::query()->findOrFail($locked->patient_id);
            $locked->delete();
            $this->audit->log('periodontogram.draft_discarded', $patient, [], ['snapshot_id' => $locked->id]);
        });
    }

    /** Relee la sesión con bloqueo de fila (dentro de una transacción) y exige que siga en borrador. */
    private function lockDraft(PeriodontogramSnapshot $snapshot, string $message = 'La sesión está cerrada y no se puede modificar. Para corregir, abre una nueva sesión.'): PeriodontogramSnapshot
    {
        $locked = PeriodontogramSnapshot::query()->whereKey($snapshot->id)->lockForUpdate()->first();
        if ($locked === null || ! $locked->isDraft()) {
            throw ValidationException::withMessages(['snapshot' => $message]);
        }

        return $locked;
    }

    private function tooth(PeriodontogramSnapshot $snapshot, int $toothNumber): PeriodontogramTooth
    {
        $tooth = PeriodontogramTooth::query()
            ->where('snapshot_id', $snapshot->id)
            ->where('tooth_number', $toothNumber)
            ->first();

        if ($tooth === null) {
            throw ValidationException::withMessages(['tooth' => 'La pieza '.$toothNumber.' no forma parte de esta sesión.']);
        }

        return $tooth;
    }
}
