<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

/** Layout over a pinned Unicode PDF codec; no HTML, script, URL or filesystem input. */
final class Pdf
{
    public static function write(Document $document, string $target, Policy $policy): void
    {
        require_once __DIR__ . '/ThirdParty/tfpdf/font/unifont/ttfonts.php';
        require_once __DIR__ . '/ThirdParty/tfpdf/tfpdf.php';
        $pdf = new ThirdParty\tFPDF($document->landscape ? 'L' : 'P', 'mm', 'A4');
        $pdf->AddFont('Export', '', 'DejaVuSansCondensed.ttf', true);
        $pdf->AddFont('Export', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
        $pdf->SetMargins(16, 16, 16);
        $pdf->SetAutoPageBreak(false);
        $width = $document->landscape ? 265.0 : 178.0;
        $bottom = $document->landscape ? 190.0 : 277.0;
        $bytes = 0;
        $remaining = $policy->maxRows;
        $footer = static function () use ($pdf, $bottom, $width): void {
            $pdf->SetXY(16, $bottom + 4);
            $pdf->SetFont('Export', '', 8);
            $pdf->SetTextColor(100);
            $pdf->Cell($width, 5, (string) $pdf->PageNo(), 0, 0, 'R');
            $pdf->SetTextColor(0);
        };
        $page = static function () use ($pdf, $footer): void {
            if ($pdf->PageNo() > 0) {
                $footer();
            }
            if ($pdf->PageNo() >= 500) {
                throw new \LengthException('PDF page limit exceeded.');
            }
            $pdf->AddPage();
            $pdf->SetFont('Export', '', 10);
        };
        $check = static function (string $text) use (&$bytes, $policy): void {
            $bytes += strlen($text);
            if ($bytes > $policy->maxBytes) {
                throw new \LengthException('PDF input byte limit exceeded.');
            }
            if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $text) === 1) {
                throw new \InvalidArgumentException('PDF text requires characters supported by the bundled font.');
            }
        };
        $page();
        $check($document->title);
        $pdf->SetTitle($document->title, true);
        $pdf->SetFont('Export', 'B', 18);
        foreach (self::lines($pdf, $document->title, $width) as $line) {
            if ($pdf->GetY() + 9 > $bottom) {
                $page();
                $pdf->SetFont('Export', 'B', 18);
            }
            $pdf->Cell($width, 9, $line, 0, 1);
        }
        $pdf->Ln(5);
        $pdf->SetFont('Export', '', 10);
        foreach ($document->blocks as $block) {
            if (is_string($block)) {
                $check($block);
                foreach (self::lines($pdf, $block, $width) as $line) {
                    if ($pdf->GetY() + 6 > $bottom) {
                        $page();
                    }
                    $pdf->Cell($width, 6, $line, 0, 1);
                }
                $pdf->Ln(4);
                continue;
            }
            $cellWidth = $width / count($block->columns);
            $draw = static function (array $values, bool $header = false) use ($pdf, $cellWidth, $check): float {
                $pdf->SetFont('Export', $header ? 'B' : '', 9);
                $lines = [];
                foreach ($values as $value) {
                    $text = is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '');
                    $check($text);
                    $lines[] = self::lines($pdf, $text, $cellWidth - 4);
                }
                $height = max([1, ...array_map(count(...), $lines)]) * 5 + 4;
                return $height;
            };
            $render = static function (array $values, float $height, bool $header) use ($pdf, $cellWidth): void {
                $pdf->SetFont('Export', $header ? 'B' : '', 9);
                $y = $pdf->GetY();
                foreach ($values as $index => $value) {
                    $x = 16 + $index * $cellWidth;
                    $pdf->SetDrawColor(190);
                    $pdf->SetFillColor($header ? 238 : 255);
                    $pdf->Rect($x, $y, $cellWidth, $height, 'DF');
                    $text = is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '');
                    foreach (self::lines($pdf, $text, $cellWidth - 4) as $i => $line) {
                        $pdf->SetXY($x + 2, $y + 2 + $i * 5);
                        $pdf->Cell($cellWidth - 4, 5, $line);
                    }
                }
                $pdf->SetXY(16, $y + $height);
            };
            $headerHeight = $draw($block->columns, true);
            if ($headerHeight + 16 > $bottom - 16) {
                throw new \LengthException('PDF table header exceeds a page.');
            }
            $headerPending = true;
            foreach ($block->values($remaining) as $row) {
                $remaining--;
                $height = $draw($row);
                if ($height + $headerHeight > $bottom - 16) {
                    throw new \LengthException('PDF table row exceeds a page.');
                }
                if ($pdf->GetY() + $height + ($headerPending ? $headerHeight : 0) > $bottom) {
                    $page();
                    $headerPending = true;
                }
                if ($headerPending) {
                    $render($block->columns, $headerHeight, true);
                    $headerPending = false;
                }
                $render($row, $height, false);
            }
            if ($headerPending) {
                if ($pdf->GetY() + $headerHeight > $bottom) {
                    $page();
                } $render($block->columns, $headerHeight, true);
            }
            $pdf->SetFont('Export', '', 10);
            $pdf->Ln(5);
        }
        $footer();
        $pdf->Output('F', $target);
    }

    /** @return list<string> */
    private static function lines(ThirdParty\tFPDF $pdf, string $text, float $width): array
    {
        if ($width < 3) {
            throw new \LengthException('PDF columns are too narrow.');
        }
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text)) as $paragraph) {
            $line = '';
            foreach (mb_str_split($paragraph, 1, 'UTF-8') as $character) {
                if ($line !== '' && $pdf->GetStringWidth($line . $character) > $width) {
                    $break = mb_strrpos($line, ' ', 0, 'UTF-8');
                    if ($break !== false && $break > 0) {
                        $lines[] = rtrim(mb_substr($line, 0, $break, 'UTF-8'));
                        $line = ltrim(mb_substr($line, $break + 1, null, 'UTF-8'));
                    } else {
                        $lines[] = $line;
                        $line = '';
                    }
                }
                $line .= $character;
            }
            $lines[] = $line;
        }
        return $lines;
    }
}
