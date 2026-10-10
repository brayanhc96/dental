<?php

namespace App\Support;

use App\Models\Icd10Code;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class Cie10Catalog
{
    public static function import(string $path): int
    {
        if (! File::isFile($path)) {
            throw new RuntimeException("No está el archivo CIE-10: {$path}");
        }

        $payload = json_decode(File::get($path), true);
        $rows = is_array($payload) ? ($payload['codes'] ?? null) : null;

        if (! is_array($rows)) {
            throw new RuntimeException('El JSON de CIE-10 debe traer un arreglo "codes".');
        }

        $count = 0;

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages(['codes' => 'Fila '.($index + 1).' inválida.']);
            }

            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $description = trim((string) ($row['description'] ?? ''));
            $chapter = isset($row['chapter']) ? trim((string) $row['chapter']) : null;

            if (preg_match('/^[A-Z][0-9]{2}(\.[0-9A-Z]{1,3})?$/', $code) !== 1 || strlen($code) > 7) {
                throw ValidationException::withMessages(['code' => "Código CIE-10 inválido: {$code}"]);
            }

            if ($description === '' || strlen($description) > 255) {
                throw ValidationException::withMessages(['description' => "Descripción inválida para {$code}."]);
            }

            Icd10Code::query()->updateOrCreate(
                ['code' => $code],
                [
                    'description' => $description,
                    'chapter' => $chapter === '' ? null : $chapter,
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ],
            );
            $count++;
        }

        return $count;
    }
}
