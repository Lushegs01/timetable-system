<?php
declare(strict_types=1);

namespace App\Export;

/**
 * Small native PDF 1.4 writer for tabular reports (A4 landscape, built-in Helvetica,
 * WinAnsi encoding). No external library: it produces text and lines only, which is
 * all a printable timetable listing needs. Characters outside Windows-1252 are
 * transliterated.
 */
final class PdfExporter
{
    private const W = 842.0;  // A4 landscape, points
    private const H = 595.0;
    private const M = 36.0;
    private const FONT = 8.0;
    private const LINE = 12.0;

    /** @param list<string> $headers @param list<list<scalar>> $rows @param list<float> $widths relative column widths */
    public function render(string $title, string $subtitle, array $headers, array $rows, array $widths): string
    {
        $usable = self::W - 2 * self::M;
        $sum = array_sum($widths) ?: 1;
        $cols = array_map(static fn($w) => $usable * $w / $sum, $widths);
        $perPage = (int) floor((self::H - 2 * self::M - 50) / self::LINE) - 1;
        $chunks = $rows ? array_chunk($rows, max(1, $perPage)) : [[]];
        $pages = [];
        foreach ($chunks as $pi => $chunk) {
            $y = self::H - self::M;
            $s = 'BT /F2 13 Tf ' . self::n(self::M) . ' ' . self::n($y - 13) . ' Td (' . self::t($title) . ') Tj ET' . "\n";
            $s .= 'BT /F1 8 Tf ' . self::n(self::M) . ' ' . self::n($y - 27) . ' Td (' . self::t($subtitle . '   Page ' . ($pi + 1) . ' of ' . count($chunks)) . ') Tj ET' . "\n";
            $y -= 46;
            $s .= $this->line($headers, $cols, $y, true);
            $s .= '0.6 w ' . self::n(self::M) . ' ' . self::n($y - 3) . ' m ' . self::n(self::W - self::M) . ' ' . self::n($y - 3) . " l S\n";
            foreach ($chunk as $i => $r) {
                $y -= self::LINE;
                if ($i % 2 === 1) {
                    $s .= '0.94 g ' . self::n(self::M) . ' ' . self::n($y - 3) . ' ' . self::n($usable) . ' ' . self::n(self::LINE) . " re f 0 g\n";
                }
                $s .= $this->line($r, $cols, $y, false);
            }
            $pages[] = $s;
        }
        return $this->assemble($pages);
    }

    private function line(array $cells, array $cols, float $y, bool $bold): string
    {
        $x = self::M;
        $s = '';
        foreach (array_values($cells) as $i => $v) {
            $w = $cols[$i] ?? 60.0;
            $max = max(1, (int) floor(($w - 4) / (self::FONT * ($bold ? 0.56 : 0.5))));
            $text = (string) $v;
            if (mb_strlen($text) > $max) {
                $text = mb_substr($text, 0, max(1, $max - 1)) . '…';
            }
            $s .= 'BT /' . ($bold ? 'F2' : 'F1') . ' ' . self::n(self::FONT) . ' Tf ' . self::n($x + 2) . ' ' . self::n($y) . ' Td (' . self::t($text) . ') Tj ET' . "\n";
            $x += $w;
        }
        return $s;
    }

    private function assemble(array $pages): string
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $next = 5;
        $pageObjs = [];
        foreach ($pages as $content) {
            $pid = $next++;
            $cid = $next++;
            $kids[] = $pid . ' 0 R';
            $pageObjs[$pid] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::n(self::W) . ' ' . self::n(self::H) . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>';
            $pageObjs[$cid] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs += $pageObjs;
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $n = max(array_keys($objs)) + 1;
        $out .= "xref\n0 " . $n . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $n; $i++) {
            $out .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        return $out . "trailer\n<< /Size " . $n . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** Encode for a PDF literal string in WinAnsi. */
    private static function t(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '';
        $enc = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($enc === false) {
            $enc = preg_replace('/[^\x20-\x7E]/', '?', $s) ?? '';
        }
        return strtr($enc, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
