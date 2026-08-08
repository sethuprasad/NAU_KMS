<?php

declare(strict_types=1);

namespace App\Helpers;

use League\Csv\Writer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Shared CSV / Excel / PDF export logic for the api/reports/*.php endpoints
 * (inventory.php, assignments.php, audit.php, rooms.php).
 *
 * NOTE: this depends on phpoffice/phpspreadsheet and mpdf/mpdf, both added
 * to composer.json by this module. Per this project's own precedent
 * (see COMPOSER-NOTES.md from Module 03, which added phpoffice/phpspreadsheet
 * the same way for api/keys/export.php), the sandbox this was built in has
 * no network access to packagist.org, so `composer update` must be run once
 * before these methods are reachable — see COMPOSER-NOTES_9.md.
 *
 * api/keys/export.php (Module 03) already does its own inline CSV/Excel
 * export and is left untouched; this helper is only used by the *new*
 * api/reports/*.php endpoints so the two don't have to be reconciled.
 */
class ReportExport
{
    /**
     * Version-safe CSV Writer factory. League\Csv\AbstractCsv::createFromString()
     * was deprecated in league/csv 9.27.0 in favor of fromString() — but
     * fromString() doesn't exist on older installed versions. Using
     * whichever the installed version actually provides avoids both the
     * deprecation notice (which, if display_errors is ever on, corrupts
     * the CSV/JSON output stream — see app/Config/config.php) and a fatal
     * "call to undefined method" on older installs.
     */
    public static function csvWriter(): Writer
    {
        return method_exists(Writer::class, 'fromString')
            ? Writer::fromString('')
            : Writer::createFromString('');
    }

    /** Stream a CSV file and exit. */
    public static function csv(array $header, array $rows, string $filename): void
    {
        $csv = self::csvWriter();
        $csv->insertOne($header);
        $csv->insertAll($rows);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        echo $csv->toString();
        exit;
    }

    /** Stream an .xlsx file (NAU-blue header row) and exit. */
    public static function excel(array $header, array $rows, string $filename, string $sheetTitle = 'Report'): void
    {
        if (!class_exists(Spreadsheet::class)) {
            self::unavailable('Excel export requires phpoffice/phpspreadsheet — run "composer install" to enable it. Use CSV export in the meantime.');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($sheetTitle, 0, 31)); // Excel sheet-name length limit

        $sheet->fromArray($header, null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $lastCol = self::columnLetter(count($header));
        foreach (self::columnRange($lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A1:{$lastCol}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('003865');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    /**
     * Stream a one-page(ish) PDF summary and exit. Per the spec, PDF export
     * is "summary reports only" — a title/date header, a small key/value
     * stats block, and (optionally) a capped preview table, not a full raw
     * data dump. Use csv()/excel() for the complete dataset.
     */
    public static function pdfSummary(
        string $title,
        string $subtitle,
        array $summaryPairs,
        array $tableHeader,
        array $tableRows,
        string $filename,
        int $maxRows = 50
    ): void {
        if (!class_exists(\Mpdf\Mpdf::class)) {
            self::unavailable('PDF export requires mpdf/mpdf — run "composer install" to enable it. Use CSV or Excel export in the meantime.');
        }

        $rows      = array_slice($tableRows, 0, $maxRows);
        $truncated = count($tableRows) > $maxRows;

        $html = '<html><head><meta charset="UTF-8"><style>
            body{font-family:sans-serif;font-size:11px;color:#1a2533;}
            h1{color:#003865;font-size:18px;margin:0 0 2px;}
            .sub{color:#64748b;font-size:11px;margin-bottom:4px;}
            table.data{width:100%;border-collapse:collapse;margin-top:14px;}
            table.data th{background:#003865;color:#fff;padding:6px 8px;text-align:left;font-size:10px;}
            table.data td{padding:5px 8px;border-bottom:1px solid #e2e8f0;font-size:10px;}
            table.summary{margin:14px 0;}
            table.summary td{border:none;padding:3px 14px 3px 0;font-size:11px;}
            .note{color:#94a3b8;font-size:9px;margin-top:8px;}
        </style></head><body>';

        $html .= '<h1>NAU Key Management System</h1>';
        $html .= '<div class="sub">' . htmlspecialchars($title) . ' &middot; Generated ' . date('M j, Y g:ia') . '</div>';
        if ($subtitle !== '') {
            $html .= '<div class="sub">' . htmlspecialchars($subtitle) . '</div>';
        }

        if ($summaryPairs) {
            $html .= '<table class="summary">';
            foreach ($summaryPairs as $label => $value) {
                $html .= '<tr><td><strong>' . htmlspecialchars((string) $label) . ':</strong></td><td>' . htmlspecialchars((string) $value) . '</td></tr>';
            }
            $html .= '</table>';
        }

        if ($tableHeader && $rows) {
            $html .= '<table class="data"><thead><tr>';
            foreach ($tableHeader as $h) {
                $html .= '<th>' . htmlspecialchars($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . htmlspecialchars((string) $cell) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            if ($truncated) {
                $html .= '<p class="note">Showing the first ' . $maxRows . ' of ' . count($tableRows)
                    . ' rows — export as CSV or Excel for the complete dataset.</p>';
            }
        }
        $html .= '</body></html>';

        // ── BUG FIX: Reports & Analytics — PDF Summary export ────────────
        // Ensure mPDF's temp directory exists and is writable BEFORE
        // instantiating Mpdf (which would otherwise throw its own
        // MpdfException the moment it tries to write there). This is the
        // permanent fix for: "Temporary files directory ... is not
        // writable" — previously mPDF fell back to its default
        // vendor/mpdf/mpdf/tmp path, which isn't reliably writable across
        // environments (see the long comment on MPDF_TEMP_DIR in
        // app/Config/config.php for why).
        self::ensureMpdfTempDir();

        try {
            $mpdf = new \Mpdf\Mpdf([
                'format'      => 'A4',
                'margin_top'  => 16,
                'margin_bottom' => 16,
                'tempDir'     => MPDF_TEMP_DIR, // <-- the actual fix: explicit, app-level, non-vendor path
            ]);
            $mpdf->WriteHTML($html);

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
            $mpdf->Output($filename . '.pdf', \Mpdf\Output\Destination::INLINE);
            exit;
        } catch (\Throwable $e) {
            // Graceful error handling per the bug-fix requirements: never
            // let an mPDF failure (bad tempDir, out of disk space, a
            // malformed HTML fragment, etc.) surface as a raw PHP fatal —
            // log the real reason server-side and return the same clean
            // JSON error shape every other export failure in this app uses.
            error_log('[KMS PDF Export] ' . $e->getMessage());
            self::unavailable(
                APP_DEBUG
                    ? ('PDF generation failed: ' . $e->getMessage())
                    : 'PDF generation failed. Please try again, or use CSV/Excel export in the meantime.'
            );
        }
    }

    /**
     * Create MPDF_TEMP_DIR if it doesn't exist yet, and confirm it's
     * writable — called once per PDF export, right before mPDF needs it.
     * Cheap (a couple of filesystem stat calls) and self-healing: if the
     * directory is ever deleted (e.g. a server temp-cleanup job), the next
     * PDF export just recreates it instead of failing forever.
     *
     * @throws \RuntimeException if the directory can't be created or made writable
     */
    private static function ensureMpdfTempDir(): void
    {
        if (!is_dir(MPDF_TEMP_DIR)) {
            // Recursive create (true) so storage/ and storage/tmp/ are
            // created too if this is a fresh checkout. 0775 matches this
            // project's other runtime-writable directories (see
            // app/Helpers/FileUpload.php's upload destination).
            if (!mkdir(MPDF_TEMP_DIR, 0775, true) && !is_dir(MPDF_TEMP_DIR)) {
                throw new \RuntimeException("Could not create the PDF temp directory: " . MPDF_TEMP_DIR);
            }

            // Deny direct web access to this directory, same convention as
            // uploads/.htaccess — these are internal working files, never
            // meant to be fetched by URL.
            $htaccess = MPDF_TEMP_DIR . '/.htaccess';
            if (!file_exists($htaccess)) {
                @file_put_contents($htaccess, "Order allow,deny\nDeny from all\n");
            }
        }

        if (!is_writable(MPDF_TEMP_DIR)) {
            throw new \RuntimeException(
                "The PDF temp directory exists but is not writable by the web server: " . MPDF_TEMP_DIR
                . '. On Windows/XAMPP, grant the running user (or Everyone, for local dev only) write '
                . 'permission on this folder. On Linux, `chmod 775` (or chown to the web server user).'
            );
        }
    }

    /** Emit a clean JSON error (instead of a fatal class-not-found) and exit. */
    private static function unavailable(string $message): void
    {
        header('Content-Type: application/json');
        http_response_code(501);
        echo json_encode(['success' => false, 'data' => null, 'message' => $message, 'errors' => []]);
        exit;
    }

    private static function columnLetter(int $count): string
    {
        $index = max(0, min(25, $count - 1));
        return chr(65 + $index); // A–Z — every report in this module has well under 26 columns
    }

    /** @return string[] */
    private static function columnRange(string $lastCol): array
    {
        $range = [];
        for ($i = 0; $i <= (ord($lastCol) - 65); $i++) {
            $range[] = chr(65 + $i);
        }
        return $range;
    }
}
