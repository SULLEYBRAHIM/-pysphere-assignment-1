<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ReceiptService;

final class ReceiptController
{
    private function load(string $id): array
    {
        $receipt = ReceiptService::load('id', (int) $id);
        if (!$receipt) {
            throw new HttpException(404, 'Receipt not found.');
        }
        TransactionController::visible((int) $receipt['transaction_id']);
        return $receipt;
    }

    public function show(string $id): void
    {
        $receipt = $this->load($id);
        View::render('receipts/show', ['title' => 'Receipt ' . $receipt['receipt_no'], 'r' => $receipt, 'lines' => ReceiptService::lines($receipt), 'qr' => ReceiptService::qrSvg(ReceiptService::verifyUrl($receipt))]);
    }

    public function pdf(string $id): void
    {
        $receipt = $this->load($id);
        Response::download(ReceiptService::pdf($receipt), $receipt['receipt_no'] . '.pdf', 'application/pdf', Request::bool('view'));
    }

    /** Opened by scanning the QR code. Shows enough to check a paper receipt, not the member's full details. */
    public function verify(string $token): void
    {
        $receipt = strlen($token) === 32 ? ReceiptService::load('verify_token', $token) : null;
        if (!$receipt) {
            http_response_code(404);
        }
        View::render('receipts/verify', ['title' => 'Receipt check', 'r' => $receipt], 'guest');
    }
}
