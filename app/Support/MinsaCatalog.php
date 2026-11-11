<?php

namespace App\Support;

use App\Models\MinsaFinding;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Catálogo MINSA en memoria (global, sin clinic_id). */
final class MinsaCatalog
{
    public const CACHE_KEY = 'minsa_findings.catalog.v1';

    public static function clear(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return Collection<int, MinsaFinding> */
    public static function active(): Collection
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return MinsaFinding::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get();
        });
    }

    public static function find(?string $code): ?MinsaFinding
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::active()->firstWhere('code', $code);
    }

    /**
     * @param  list<string>  $codes
     * @return Collection<int, MinsaFinding>
     */
    public static function byCodes(array $codes): Collection
    {
        if ($codes === []) {
            return collect();
        }

        $keyed = self::active()->keyBy('code');

        return collect($codes)
            ->map(fn (string $code) => $keyed->get($code))
            ->filter()
            ->values();
    }

    /** @return Collection<int, MinsaFinding> */
    public static function filter(string $specialty = 'todos', string $search = '', int $limit = 80): Collection
    {
        $items = self::active();

        if ($specialty !== 'todos') {
            $codes = OdontogramSpecialties::codes($specialty);
            $items = $items->whereIn('code', $codes)->values();
        }

        $search = trim($search);

        if ($search !== '') {
            $term = mb_strtolower($search);
            $items = $items->filter(function (MinsaFinding $finding) use ($term): bool {
                return str_contains(mb_strtolower($finding->name), $term)
                    || str_contains(mb_strtolower($finding->code), $term);
            })->values();
        }

        return $items->take($limit)->values();
    }
}
