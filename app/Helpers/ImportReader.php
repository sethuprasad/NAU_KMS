<?php

declare(strict_types=1);

namespace App\Helpers;

use League\Csv\Reader;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads a bulk-import upload (Rooms/Keys) into a uniform
 * ['headers' => string[], 'rows' => array<int, array<string,string>>]
 * shape, regardless of whether the file is CSV or Excel.
 *
 * Bug fix: the import endpoints previously only ever parsed the upload as
 * CSV (League\Csv\Reader::createFromPath()), even though the "Download
 * Template" file, the module spec, and the accept=".csv,.xlsx,.xls" file
 * picker all imply Excel files are a supported input. Uploading an actual
 * .xlsx file silently produced garbled/binary "rows" and, depending on the
 * server's error-display setting, could surface a raw PHP warning ahead of
 * the JSON response (the "Unexpected token '<' ... is not valid JSON"
 * error on the frontend). This class fixes that by actually detecting the
 * file type and using the matching reader.
 */
class ImportReader
{
    /**
     * @return array{headers: string[], rows: array<int, array<string,string>>}
     * @throws \RuntimeException on an unreadable or unsupported file
     */
    public static function read(string $tmpPath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($ext === 'xlsx' || $ext === 'xls') {
            return self::readSpreadsheet($tmpPath);
        }

        // Default to CSV for .csv and for anything without a recognized
        // extension (e.g. some browsers omit it on drag-and-drop) — this
        // preserves all pre-existing CSV-import behavior exactly.
        return self::readCsv($tmpPath);
    }

    private static function readCsv(string $tmpPath): array
    {
        $csv = Reader::createFromPath($tmpPath);
        $csv->setHeaderOffset(0);

        $headers = $csv->getHeader();
        $rows    = [];
        foreach ($csv->getRecords() as $record) {
            $rows[] = $record;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function readSpreadsheet(string $tmpPath): array
    {
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            throw new \RuntimeException('Excel import requires phpoffice/phpspreadsheet — run "composer install" to enable it, or upload a .csv file instead.');
        }

        // read-only + no-formatting keeps this fast and avoids style-related
        // deprecation notices from older spreadsheet files.
        $reader = IOFactory::createReaderForFile($tmpPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($tmpPath);
        $sheet       = $spreadsheet->getActiveSheet();

        $allRows = $sheet->toArray(null, true, false, false);
        if (empty($allRows)) {
            return ['headers' => [], 'rows' => []];
        }

        $headers = array_map(static fn ($h) => trim((string) ($h ?? '')), array_shift($allRows));
        $rows    = [];
        foreach ($allRows as $rawRow) {
            // Skip fully blank trailing rows Excel sometimes leaves behind.
            if (implode('', array_map(static fn ($v) => trim((string) ($v ?? '')), $rawRow)) === '') {
                continue;
            }
            $row = [];
            foreach ($headers as $i => $header) {
                if ($header === '') {
                    continue;
                }
                $row[$header] = trim((string) ($rawRow[$i] ?? ''));
            }
            $rows[] = $row;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }
}
