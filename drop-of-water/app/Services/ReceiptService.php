<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Request;
use App\Core\Settings;
use App\Models\Transaction;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Issues receipts and renders them as a page or a PDF. */
final class ReceiptService
{
    /** Freezes what the receipt says, so later changes never alter a printed one. */
    public static function issue(int $transactionId): int
    {
        $t = Transaction::find($transactionId);
        $balance = Database::value('SELECT balance FROM member_accounts WHERE member_id=?', [$t['member_id']]);
        $w = $t['type'] === 'withdrawal' ? Database::one('SELECT * FROM withdrawals WHERE transaction_id=?', [$transactionId]) : null;
        $snapshot = [
            'type' => $t['type'], 'reference' => $t['reference'], 'member_no' => $t['member_no'], 'member_name' => $t['member_name'], 'amount' => $t['amount'],
            'method' => $t['method_name'], 'external_reference' => $t['external_reference'], 'date' => $t['transaction_date'], 'staff' => $t['staff_name'],
            'daily_rate' => $t['daily_rate'], 'days_covered' => $t['days_covered'], 'coverage_start' => $t['coverage_start'], 'coverage_end' => $t['coverage_end'],
            'expiry' => $t['new_expiry'], 'next' => $t['next_payment_date'], 'credit' => $t['remaining_credit'],
            'gross' => $w['gross_amount'] ?? null, 'fee' => $w['charge_amount'] ?? null, 'balance' => $balance,
        ];
        return Database::insert('receipts', [
            'receipt_no' => Sequence::receiptNo(), 'transaction_id' => $transactionId, 'member_id' => $t['member_id'], 'verify_token' => bin2hex(random_bytes(16)),
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'issued_by' => Auth::id(), 'issued_at' => Clock::now(),
        ]);
    }

    /** Receipt plus its decoded snapshot and the transaction's status today. */
    public static function load(string $column, $value): ?array
    {
        if (!in_array($column, ['id', 'verify_token'], true)) {
            throw new \InvalidArgumentException('Bad receipt lookup');
        }
        $receipt = Database::one("SELECT r.*, t.status, t.review_note FROM receipts r JOIN transactions t ON t.id=r.transaction_id WHERE r.$column=?", [$value]);
        if ($receipt) {
            $receipt['data'] = json_decode($receipt['snapshot'], true);
        }
        return $receipt;
    }

    /** Label => value lines, shared by the page and the PDF. */
    public static function lines(array $receipt): array
    {
        $d = $receipt['data'];
        $lines = ['Receipt number' => $receipt['receipt_no'], 'Transaction date' => fdatetime($d['date']), 'Member' => $d['member_name'], 'Member ID' => $d['member_no'], 'Payment method' => $d['method'] . ($d['external_reference'] ? " ({$d['external_reference']})" : '')];
        if ($d['type'] === 'contribution') {
            $lines += [
                'Daily contribution' => money($d['daily_rate']), 'Days covered' => plural((int) $d['days_covered'], 'day'),
                'Contribution start date' => fdate($d['coverage_start']), 'Contribution expiry date' => fdate($d['expiry']), 'Next payment date' => fdate($d['next']),
                'Credit carried forward' => money($d['credit']),
            ];
        } else {
            $lines += ['Withdrawn from savings' => money($d['gross']), 'Withdrawal fee' => money($d['fee'])];
        }
        if (Settings::on('receipt_show_balance')) {
            $lines['Savings balance after'] = money($d['balance']);
        }
        return $lines + [($d['type'] === 'contribution' ? 'Collected by' : 'Paid by') => $d['staff'], 'Reference' => $d['reference']];
    }

    public static function verifyUrl(array $receipt): string
    {
        $base = Settings::get('app_url') ?: Request::origin();
        return rtrim($base, '/') . '/verify/' . $receipt['verify_token'];
    }

    /** @return bool[][] true = dark module */
    public static function qr(string $text): array
    {
        $code = new QRCode(new QROptions(['eccLevel' => QRCode::ECC_M, 'addQuietzone' => false]));
        $matrix = $code->getMatrix($text);
        $rows = [];
        for ($y = 0, $size = $matrix->size(); $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $rows[$y][$x] = $matrix->check($x, $y);
            }
        }
        return $rows;
    }

    /** Vector QR code: sharp on any printer and needs no GD extension. */
    public static function qrSvg(string $text): string
    {
        $rows = self::qr($text);
        $path = '';
        foreach ($rows as $y => $row) {
            foreach ($row as $x => $dark) {
                $path .= $dark ? "M$x {$y}h1v1h-1z" : '';
            }
        }
        $size = count($rows) + 8;
        return "<svg class=\"qr\" viewBox=\"-4 -4 $size $size\" role=\"img\" aria-label=\"QR code to verify this receipt\" shape-rendering=\"crispEdges\"><rect x=\"-4\" y=\"-4\" width=\"$size\" height=\"$size\" fill=\"#fff\"/><path d=\"$path\" fill=\"#000\"/></svg>";
    }

    public static function pdf(array $receipt): string
    {
        $slip = Settings::get('receipt_size', 'a5') === '80mm';
        $lines = self::lines($receipt);
        $d = $receipt['data'];
        $width = $slip ? 80 : 148;
        $margin = $slip ? 5 : 14;
        $pdf = new PdfDocument('P', $slip ? [80, 90 + count($lines) * 9] : 'A5', '');
        $pdf->plain = true;
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins($margin, $margin, $margin);
        $pdf->AddPage();
        $inner = $width - 2 * $margin;
        $pdf->logo($width / 2 - 7, $margin, 14);
        $pdf->SetY($margin + 16);
        $pdf->ink('B', $slip ? 11 : 15);
        $pdf->Cell($inner, 7, Settings::get('org_name'), 0, 1, 'C');
        $pdf->ink('', $slip ? 7 : 8, [90, 110, 130]);
        $contact = implode('  ·  ', array_filter([Settings::get('org_address'), Settings::get('org_phone')]));
        $pdf->Cell($inner, 4, Settings::get('org_motto'), 0, 1, 'C');
        if ($contact !== '') {
            $pdf->MultiCell($inner, 4, $contact, 0, 'C');
        }
        $pdf->Ln(3);
        $pdf->SetFillColor(10, 42, 79);
        $pdf->ink('B', $slip ? 9 : 11, [255, 255, 255]);
        $pdf->Cell($inner, 8, $d['type'] === 'contribution' ? 'CONTRIBUTION RECEIPT' : 'WITHDRAWAL RECEIPT', 0, 1, 'C', true);
        $pdf->ink('B', $slip ? 16 : 22, [10, 42, 79]);
        $pdf->Cell($inner, $slip ? 12 : 15, money($d['amount']), 0, 1, 'C');
        if ($receipt['status'] === 'reversed') {
            $pdf->ink('B', 10, [185, 28, 28]);
            $pdf->Cell($inner, 7, 'REVERSED – NOT VALID', 0, 1, 'C');
        }
        foreach ($lines as $label => $value) {
            $y = $pdf->GetY();
            $pdf->ink('', $slip ? 7 : 8.5, [90, 110, 130]);
            $pdf->Cell($inner * 0.42, $slip ? 5 : 6, $label);
            $pdf->ink('B', $slip ? 7 : 8.5, [16, 32, 51]);
            $pdf->MultiCell($inner * 0.58, $slip ? 5 : 6, (string) $value, 0, 'R');
            $pdf->SetDrawColor(215, 227, 238);
            $pdf->Line($margin, $pdf->GetY(), $width - $margin, $pdf->GetY());
        }
        $qr = self::qr(self::verifyUrl($receipt));
        $side = $slip ? 24 : 28;
        $cell = $side / count($qr);
        $top = $pdf->GetY() + 5;
        $left = ($width - $side) / 2;
        $pdf->SetFillColor(0, 0, 0);
        foreach ($qr as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $pdf->Rect($left + $x * $cell, $top + $y * $cell, $cell + 0.02, $cell + 0.02, 'F');
                }
            }
        }
        $pdf->SetY($top + $side + 2);
        $pdf->ink('', 7, [90, 110, 130]);
        $pdf->Cell($inner, 4, 'Scan to check this receipt', 0, 1, 'C');
        $pdf->MultiCell($inner, 4, Settings::get('receipt_footer'), 0, 'C');
        return $pdf->Output('S');
    }
}
