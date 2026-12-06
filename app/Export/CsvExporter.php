<?php
declare(strict_types=1);

namespace App\Export;

/** RFC 4180 CSV with a UTF-8 BOM (so Excel shows accents correctly) and formula-injection guarding. */
final class CsvExporter
{
    /** @param list<string> $headers @param list<list<scalar>> $rows */
    public function render(array $headers, array $rows): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, array_map([self::class, 'cell'], $headers), ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($h, array_map([self::class, 'cell'], $r), ',', '"', '');
        }
        rewind($h);
        $csv = (string) stream_get_contents($h);
        fclose($h);
        return $csv;
    }

    /**
     * Spreadsheet apps execute cells starting with = + - @ (and tab/CR) as formulas
     * (CSV injection). Text cells starting with those characters are prefixed with '.
     */
    public static function cell(mixed $v): string
    {
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = (string) $v;
        return $s !== '' && strpbrk($s[0], "=+-@\t\r") !== false ? "'" . $s : $s;
    }
}
