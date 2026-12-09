<?php

namespace App\Services\Import;

use RuntimeException;
use ZipArchive;

/**
 * Lee la primera hoja de un .xlsx o un .csv como filas de texto, sin dependencias nuevas
 * (DentalPin tampoco añade librerías: CSV con stdlib).
 *
 * - CSV: separador «;», «,» o tabulador (se detecta en la cabecera); UTF-8 con o sin BOM o ANSI (Windows-1252).
 * - XLSX: textos compartidos, texto en línea y celdas dispersas (la posición sale de la referencia «B7», no del orden).
 *   Las fechas de Excel llegan como número de serie; quien interpreta la columna decide si es fecha.
 */
final class SpreadsheetReader
{
    /** Tope del XML descomprimido de la hoja y de los textos compartidos (defensa ante archivos inflados). */
    private const MAX_XML_BYTES = 25 * 1024 * 1024;

    /**
     * @return list<list<string>>
     */
    public function read(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx' => $this->readXlsx($path),
            'csv', 'txt' => $this->readCsv($path),
            default => throw new RuntimeException('Formato no admitido. Usa un archivo .xlsx o .csv.'),
        };
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $path): array
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException('No se pudo leer el archivo.');
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = collect([';', ',', "\t"])
            ->sortByDesc(fn (string $d) => substr_count($firstLine, $d))
            ->first();

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('No se pudo leer el archivo.');
        }

        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($cell) => (string) $cell, $cells);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('El archivo Excel está dañado o no es .xlsx.');
        }

        try {
            $sheetPath = $this->firstSheetPath($zip);
            $shared = $this->sharedStrings($zip);
            $sheet = $this->xml($zip, $sheetPath);

            if ($sheet === null) {
                throw new RuntimeException('El archivo Excel no tiene hojas legibles.');
            }

            $rows = [];
            foreach ($sheet->sheetData->row ?? [] as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $ref = (string) $cell['r'];
                    $column = $ref !== '' ? $this->columnIndex($ref) : count($cells);
                    $cells[$column] = $this->cellValue($cell, $shared);
                }

                if ($cells === []) {
                    $rows[] = [];

                    continue;
                }

                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $index => $value) {
                    $line[$index] = $value;
                }

                $rowNumber = (int) $row['r'];
                if ($rowNumber > 0) {
                    // Filas vacías omitidas por Excel: se rellenan para conservar el n.º de fila del archivo.
                    while (count($rows) < $rowNumber - 1) {
                        $rows[] = [];
                    }
                }

                $rows[] = $line;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbook !== null && $rels !== null && isset($workbook->sheets->sheet[0])) {
            $relId = (string) $workbook->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $relId) {
                    $target = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $this->xml($zip, 'xl/sharedStrings.xml');

        if ($xml === null) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $item) {
            $strings[] = $this->inlineText($item);
        }

        return $strings;
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellValue(\SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];

        if ($type === 'inlineStr') {
            return $this->inlineText($cell->is);
        }

        $value = (string) $cell->v;

        if ($type === 's') {
            return $shared[(int) $value] ?? '';
        }

        if ($type === 'b') {
            return $value === '1' ? 'TRUE' : 'FALSE';
        }

        // Número grande en notación científica (p. ej. 9.87654321E8): se escribe entero, sin redondear.
        if ($type === '' && preg_match('/^-?\d+(\.\d+)?E\+?\d+$/i', $value)) {
            return sprintf('%.0f', (float) $value);
        }

        return $value;
    }

    private function inlineText(?\SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function columnIndex(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', strtoupper($ref)) ?? 'A';
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(ZipArchive $zip, string $name): ?\SimpleXMLElement
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('El archivo Excel es demasiado grande para importarlo.');
        }

        $content = $zip->getFromName($name);

        if ($content === false) {
            return null;
        }

        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml === false ? null : $xml;
    }
}
