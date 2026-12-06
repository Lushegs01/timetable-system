<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Export\CsvExporter;
use App\Export\PdfExporter;
use App\Export\TimetableTable;
use App\Export\XlsxExporter;
use App\Services\AuditLogger;
use App\Support\HttpException;
use App\Support\Kernel;

/** Timetable downloads. Uses the same access rules and filters as the viewer. */
final class ExportController extends Controller
{
    public function handle(): void
    {
        Kernel::page('timetable.export');
        $format = str_param($_GET, 'format');
        if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
            throw new HttpException(400, 'Unknown export format.');
        }
        $sel = TimetableSelection::fromRequest($this->db, $_GET);
        if (!$sel->generation) {
            throw new HttpException(404, 'There is no timetable to export for this term.');
        }
        $rows = TimetableTable::rows($sel->entries($this->db));
        $termLabel = (string) ($sel->term['label'] ?? 'term');
        $base = 'timetable-' . trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $termLabel), '-') . '-v' . (int) $sel->generation['id'];
        AuditLogger::record($this->db, $this->userId(), 'timetable.export', 'timetable_generation', (int) $sel->generation['id'],
            ['format' => $format, 'rows' => count($rows)]);

        [$body, $type] = match ($format) {
            'csv' => [(new CsvExporter())->render(TimetableTable::HEADERS, $rows), 'text/csv; charset=UTF-8'],
            'xlsx' => [(new XlsxExporter())->render(TimetableTable::HEADERS, $rows), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'pdf' => [(new PdfExporter())->render(
                'Timetable - ' . $termLabel,
                ($sel->isPublished ? 'Published' : 'DRAFT (not published)') . ' version #' . (int) $sel->generation['id']
                    . ($sel->filters ? ' - filtered' : '') . ' - generated ' . gmdate('Y-m-d H:i') . ' UTC',
                TimetableTable::HEADERS, $rows, [6, 4, 4, 9, 18, 8, 10, 7, 15, 13, 6]), 'application/pdf'],
        };
        self::download($body, $type, $base . '.' . $format);
    }

    public static function download(string $body, string $type, string $filename): never
    {
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . strlen($body));
        header('Cache-Control: private, no-store');
        echo $body;
        exit;
    }
}
