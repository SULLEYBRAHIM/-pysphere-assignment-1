<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Settings;

/** Branded PDF pages with a table that breaks cleanly across pages. */
final class PdfDocument extends \tFPDF
{
    public bool $plain = false; // receipts draw their own header
    private string $heading;
    private string $sub = '';

    public function __construct(string $orientation, $size, string $heading, string $sub = '')
    {
        parent::__construct($orientation, 'mm', $size);
        $this->heading = $heading;
        $this->sub = $sub;
        // DejaVu carries the cedi sign (₵) and Ghanaian letters such as ɛ and ɔ.
        $this->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
        $this->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
        $this->SetTitle($heading !== '' ? $heading : 'Receipt', true);
        $this->SetAutoPageBreak(true, 16);
        $this->SetMargins(12, 12, 12);
        $this->AliasNbPages();
    }

    public function ink(string $style, float $size, array $rgb = [16, 32, 51]): void
    {
        $this->SetFont('DejaVu', $style, $size);
        $this->SetTextColor(...$rgb);
    }

    /** Uploaded logo when PDF can read it, otherwise the water droplet. */
    public function logo(float $x, float $y, float $height): void
    {
        $file = Settings::get('org_logo');
        $path = BASE_PATH . '/storage/uploads/' . basename($file);
        if ($file !== '' && is_file($path)) {
            try {
                $this->Image($path, $x, $y, 0, $height);
                return;
            } catch (\Throwable $error) {
                // WebP or interlaced PNG: fall through to the default.
            }
        }
        $this->Image(BASE_PATH . '/public/assets/img/logo.png', $x, $y, 0, $height);
    }

    /** FPDF calls this when something cannot be drawn; make it catchable. */
    public function Error($msg): void
    {
        throw new \RuntimeException("PDF: $msg");
    }

    public function Header(): void
    {
        if ($this->plain) {
            return;
        }
        $this->logo(12, 9, 12);
        $this->SetXY(27, 9);
        $this->ink('B', 12, [10, 42, 79]);
        $this->Cell(0, 6, Settings::get('org_name'), 0, 2);
        $this->ink('', 8, [90, 110, 130]);
        $this->Cell(0, 5, Settings::get('org_motto'), 0, 1);
        $this->SetDrawColor(18, 115, 196);
        $this->Line(12, 24, $this->GetPageWidth() - 12, 24);
        $this->SetY(27);
        $this->ink('B', 12);
        $this->Cell(0, 6, $this->heading, 0, 1);
        if ($this->sub !== '') {
            $this->ink('', 8, [90, 110, 130]);
            $this->MultiCell(0, 4.5, $this->sub);
        }
        $this->Ln(2);
    }

    public function Footer(): void
    {
        if ($this->plain) {
            return;
        }
        $this->SetY(-12);
        $this->ink('', 7, [90, 110, 130]);
        $this->Cell(0, 5, 'Printed ' . fdatetime(Clock::now()), 0, 0, 'L');
        $this->Cell(0, 5, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
    }

    /** Type size of the table being drawn; wide tables use a smaller one. */
    private float $tableSize = 7.5;

    /**
     * Column widths follow the content. A table too wide for the page is set smaller, down
     * to 6pt, and then wraps between words. No figure or reference is ever cut short.
     *
     * @param array $columns key => ['label'=>..., 'align'=>'L|R']
     * @param array $rows    key => already formatted text
     */
    public function table(array $columns, array $rows, array $totals = []): void
    {
        $usable = $this->GetPageWidth() - 24;
        foreach ([7.5, 7, 6.5, 6] as $size) {
            $this->tableSize = $size;
            [$full, $least] = $this->measure($columns, $rows, $totals);
            if (array_sum($full) <= $usable) {
                break;
            }
        }
        $room = array_sum($full) - array_sum($least);
        $share = $room > 0 ? max(0, min(1, ($usable - array_sum($least)) / $room)) : 1;
        $widths = [];
        foreach ($full as $key => $width) {
            $widths[$key] = $least[$key] + ($width - $least[$key]) * $share;
        }
        $scale = $usable / array_sum($widths);
        $widths = array_map(static fn ($w) => $w * $scale, $widths);
        $this->headRow($columns, $widths);
        foreach ($rows as $i => $row) {
            $this->bodyRow($columns, $widths, $row, $i % 2 === 1);
        }
        if (!$rows) {
            $this->ink('', 9, [90, 110, 130]);
            $this->Cell($usable, 12, 'Nothing to show for this selection.', 0, 1, 'C');
        }
        if ($totals) {
            $this->bodyRow($columns, $widths, $totals, false, true);
        }
    }

    /** Per column: the width of its longest text, and of its longest single word. */
    private function measure(array $columns, array $rows, array $totals): array
    {
        $full = $least = [];
        $labels = array_map(static fn ($c) => $c['label'], $columns);
        foreach ($columns as $key => $column) {
            $full[$key] = $least[$key] = 0;
        }
        foreach (['B' => [$labels, $totals], '' => array_slice($rows, 0, 400)] as $style => $group) {
            $this->SetFont('DejaVu', $style, $this->tableSize);
            foreach ($group as $row) {
                foreach ($full as $key => $width) {
                    $text = (string) ($row[$key] ?? '');
                    $full[$key] = max($width, min(70, $this->GetStringWidth($text)));
                    foreach (explode(' ', $text) as $word) {
                        $least[$key] = max($least[$key], min(45, $this->GetStringWidth($word)));
                    }
                }
            }
        }
        $pad = static fn ($w) => $w + 2.6;
        return [array_map($pad, $full), array_map($pad, $least)];
    }

    private function headRow(array $columns, array $widths): void
    {
        $this->SetFillColor(10, 42, 79);
        $this->ink('B', $this->tableSize, [255, 255, 255]);
        $this->cells($columns, $widths, array_map(static fn ($c) => $c['label'], $columns), true, 1.7);
    }

    private function bodyRow(array $columns, array $widths, array $row, bool $shade, bool $bold = false): void
    {
        if ($this->GetY() > $this->GetPageHeight() - 27) {
            $this->AddPage();
            $this->headRow($columns, $widths);
        }
        $this->ink($bold ? 'B' : '', $this->tableSize);
        $this->SetFillColor(...($bold ? [215, 235, 245] : [243, 248, 252]));
        $this->cells($columns, $widths, $row, $shade || $bold, 1.4);
    }

    /** One table row, as tall as its longest cell. */
    private function cells(array $columns, array $widths, array $row, bool $fill, float $space): void
    {
        $lines = [];
        foreach ($columns as $key => $column) {
            $lines[$key] = $this->wrap((string) ($row[$key] ?? ''), $widths[$key] - 2.2);
        }
        $line = $this->tableSize * 0.43;
        $height = max(array_map('count', $lines)) * $line + 2 * $space;
        $x = $this->GetX();
        $y = $this->GetY();
        if ($fill) {
            $this->Rect($x, $y, array_sum($widths), $height, 'F');
        }
        foreach ($columns as $key => $column) {
            foreach ($lines[$key] as $n => $text) {
                $this->SetXY($x, $y + $space + $n * $line);
                $this->Cell($widths[$key], $line, $text, 0, 0, $column['align'] ?? 'L');
            }
            $x += $widths[$key];
        }
        $this->SetXY($this->lMargin, $y + $height);
    }

    /** Splits text between words; a single word wider than the column is split inside. */
    private function wrap(string $text, float $width): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $last = count($lines) - 1;
            $joined = $lines[$last] === '' ? $word : $lines[$last] . ' ' . $word;
            if ($this->GetStringWidth($joined) <= $width) {
                $lines[$last] = $joined;
                continue;
            }
            if ($lines[$last] !== '') {
                $last++;
            }
            while (mb_strlen($word) > 1 && $this->GetStringWidth($word) > $width) {
                $take = mb_strlen($word) - 1;
                while ($take > 1 && $this->GetStringWidth(mb_substr($word, 0, $take)) > $width) {
                    $take--;
                }
                $lines[$last++] = mb_substr($word, 0, $take);
                $word = mb_substr($word, $take);
            }
            $lines[$last] = $word;
        }
        return $lines;
    }
}
