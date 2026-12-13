<?php
/*
 * Zero-dependency PDF 1.4 Table Report Generator for Rokunin Apparel
 * Outputs valid binary PDF files directly to Chrome without Composer/FPDF.
 */

class RokuninSimplePdf
{
    private array $pages = [];
    private string $currentStream = '';
    private float $y = 550.0;
    private float $pageWidth = 841.89;   // A4 Landscape width (pt)
    private float $pageHeight = 595.28;  // A4 Landscape height (pt)
    private float $marginX = 36.0;
    private string $title;
    private string $subtitle;
    private string $metaLine;

    public function __construct(string $title, string $subtitle, string $metaLine)
    {
        $this->title    = $title;
        $this->subtitle = $subtitle;
        $this->metaLine = $metaLine;
        $this->startNewPage();
    }

    private function esc(string $text): string
    {
        // Convert UTF-8 punctuation to WinAnsi-safe ASCII and escape PDF parentheses
        $text = str_replace(['—', '–', '•', '’', '“', '”'], ['-', '-', '*', "'", '"', '"'], $text);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function fitText(string $text, float $colWidth, float $fontSize): string
    {
        $usableWidth = max(12.0, $colWidth - 10.0);
        $avgCharWidth = $fontSize * 0.50;
        $maxChars = (int) floor($usableWidth / $avgCharWidth);
        if (mb_strlen($text) > $maxChars && $maxChars > 3) {
            return mb_substr($text, 0, $maxChars - 2) . '..';
        }
        return $text;
    }

    private function startNewPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';

        // Top Navy Banner (#1F3864 -> RGB 0.122 0.220 0.392)
        $bannerH = 54.0;
        $bannerY = $this->pageHeight - $bannerH;
        $this->currentStream .= sprintf(
            "0.122 0.220 0.392 rg 0 %.2f %.2f %.2f re f\n",
            $bannerY,
            $this->pageWidth,
            $bannerH
        );

        // Orange Accent Stripe (#BF5710 -> RGB 0.749 0.341 0.063)
        $this->currentStream .= sprintf(
            "0.749 0.341 0.063 rg 0 %.2f %.2f 4.0 re f\n",
            $bannerY - 4.0,
            $this->pageWidth
        );

        // Header Text
        $this->drawText('ROKUNIN APPAREL', $this->marginX, $this->pageHeight - 24.0, 14, true, [1, 1, 1]);
        $this->drawText('Wear the Spirit of Japan', $this->marginX, $this->pageHeight - 40.0, 9, false, [0.95, 0.75, 0.55]);

        $rightTitle = $this->esc($this->title);
        $this->currentStream .= sprintf(
            "BT /F2 13 Tf 1 1 1 rg %.2f %.2f Td (%s) Tj ET\n",
            $this->pageWidth - $this->marginX - (strlen($rightTitle) * 6.8),
            $this->pageHeight - 25.0,
            $rightTitle
        );

        $rightSub = $this->esc($this->subtitle);
        $this->currentStream .= sprintf(
            "BT /F1 9 Tf 0.88 0.91 0.96 rg %.2f %.2f Td (%s) Tj ET\n",
            $this->pageWidth - $this->marginX - (strlen($rightSub) * 4.5),
            $this->pageHeight - 40.0,
            $rightSub
        );

        // Metadata line below header
        $this->y = $bannerY - 22.0;
        $this->drawText($this->metaLine, $this->marginX, $this->y, 9, false, [0.35, 0.37, 0.42]);
        $this->y -= 18.0;
    }

    private function drawText(string $text, float $x, float $y, float $size = 9.0, bool $bold = false, array $rgb = [0.11, 0.11, 0.11]): void
    {
        $font = $bold ? '/F2' : '/F1';
        $this->currentStream .= sprintf(
            "BT %s %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET\n",
            $font,
            $size,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $this->esc($text)
        );
    }

    public function addSummaryBox(array $items): void
    {
        $boxW = ($this->pageWidth - ($this->marginX * 2) - (10.0 * (count($items) - 1))) / count($items);
        $boxH = 38.0;
        $x = $this->marginX;

        foreach ($items as $item) {
            $this->currentStream .= sprintf(
                "0.965 0.969 0.984 rg 0.85 0.86 0.89 RG 0.6 w %.2f %.2f %.2f %.2f re B\n",
                $x,
                $this->y - $boxH,
                $boxW,
                $boxH
            );
            $this->drawText($item['label'], $x + 8.0, $this->y - 13.0, 8, false, [0.35, 0.37, 0.42]);
            $this->drawText($item['value'], $x + 8.0, $this->y - 29.0, 11, true, [0.122, 0.220, 0.392]);
            $x += $boxW + 10.0;
        }
        $this->y -= ($boxH + 16.0);
    }

    public function addTable(array $headers, array $widths, array $alignments, array $rows, ?array $totalRow = null): void
    {
        $rowH = 20.0;
        $drawHeader = function () use ($headers, $widths, $alignments, $rowH) {
            $x = $this->marginX;
            $totalW = array_sum($widths);
            $this->currentStream .= sprintf(
                "0.122 0.220 0.392 rg %.2f %.2f %.2f %.2f re f\n",
                $x,
                $this->y - $rowH,
                $totalW,
                $rowH
            );
            foreach ($headers as $i => $h) {
                $w = $widths[$i];
                $txt = $this->fitText($h, $w, 8.5);
                $tx = ($alignments[$i] ?? 'L') === 'R'
                    ? ($x + $w - 6.0 - (strlen($txt) * 4.5))
                    : ($x + 5.0);
                $this->drawText($txt, $tx, $this->y - 13.5, 8.5, true, [1, 1, 1]);
                $x += $w;
            }
            $this->y -= $rowH;
        };

        $drawHeader();

        if (empty($rows)) {
            $totalW = array_sum($widths);
            $this->currentStream .= sprintf(
                "0.85 0.86 0.89 RG 0.5 w %.2f %.2f %.2f %.2f re S\n",
                $this->marginX,
                $this->y - $rowH,
                $totalW,
                $rowH
            );
            $this->drawText('No records found for this report.', $this->marginX + 6.0, $this->y - 13.5, 8.5);
            $this->y -= $rowH;
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            if ($this->y - $rowH < 48.0) {
                $this->startNewPage();
                $drawHeader();
            }

            $x = $this->marginX;
            $totalW = array_sum($widths);
            if ($rowIndex % 2 === 1) {
                $this->currentStream .= sprintf(
                    "0.965 0.969 0.984 rg %.2f %.2f %.2f %.2f re f\n",
                    $x,
                    $this->y - $rowH,
                    $totalW,
                    $rowH
                );
            }
            $this->currentStream .= sprintf(
                "0.85 0.86 0.89 RG 0.4 w %.2f %.2f %.2f %.2f re S\n",
                $x,
                $this->y - $rowH,
                $totalW,
                $rowH
            );

            foreach ($row as $i => $cell) {
                $w = $widths[$i];
                $txt = $this->fitText((string) $cell, $w, 8.2);
                $tx = ($alignments[$i] ?? 'L') === 'R'
                    ? ($x + $w - 6.0 - (strlen($txt) * 4.3))
                    : ($x + 5.0);
                $this->drawText($txt, $tx, $this->y - 13.5, 8.2, false, [0.11, 0.11, 0.11]);
                $x += $w;
            }
            $this->y -= $rowH;
        }

        if ($totalRow !== null) {
            if ($this->y - $rowH < 48.0) {
                $this->startNewPage();
            }
            $x = $this->marginX;
            $totalW = array_sum($widths);
            $this->currentStream .= sprintf(
                "0.91 0.93 0.96 rg 0.122 0.220 0.392 RG 0.8 w %.2f %.2f %.2f %.2f re B\n",
                $x,
                $this->y - $rowH,
                $totalW,
                $rowH
            );
            foreach ($totalRow as $i => $cell) {
                $w = $widths[$i];
                $txt = $this->fitText((string) $cell, $w, 8.8);
                $tx = ($alignments[$i] ?? 'L') === 'R'
                    ? ($x + $w - 6.0 - (strlen($txt) * 4.7))
                    : ($x + 5.0);
                $this->drawText($txt, $tx, $this->y - 13.5, 8.8, true, [0.122, 0.220, 0.392]);
                $x += $w;
            }
            $this->y -= $rowH;
        }
    }

    public function outputDownload(string $filename): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }

        $totalPages = count($this->pages);
        foreach ($this->pages as $idx => &$stream) {
            $footer = sprintf(
                'Rokunin Apparel Admin Report  |  Confidential  |  Page %d of %d',
                $idx + 1,
                $totalPages
            );
            $stream .= sprintf(
                "BT /F1 8 Tf 0.45 0.47 0.52 rg %.2f 22.0 Td (%s) Tj ET\n",
                $this->marginX,
                $this->esc($footer)
            );
        }
        unset($stream);

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $pageRefs = [];
        $objId = 5;
        foreach ($this->pages as $pageStream) {
            $pageObjId = $objId++;
            $contentObjId = $objId++;
            $pageRefs[] = "$pageObjId 0 R";

            $objects[$pageObjId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
                $this->pageWidth,
                $this->pageHeight,
                $contentObjId
            );
            $objects[$contentObjId] = "<< /Length " . strlen($pageStream) . " >>\nstream\n" . $pageStream . "endstream";
        }

        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageRefs) . "] /Count $totalPages >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n$xrefOffset\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdf;
        exit;
    }
}