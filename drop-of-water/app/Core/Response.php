<?php
declare(strict_types=1);

namespace App\Core;

/** Redirects, JSON and file downloads. Each one ends the request. */
final class Response
{
    public static function redirect(string $path): void
    {
        header('Location: ' . url($path), true, 303);
        exit;
    }

    /** Back to the page the form was on, if it is one of ours. */
    public static function back(): void
    {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $origin = Request::origin();
        if ($referer !== '' && strpos($referer, $origin . '/') === 0) {
            header('Location: ' . $referer, true, 303);
            exit;
        }
        self::redirect('/');
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function download(string $content, string $filename, string $type, bool $inline = false): void
    {
        header('Content-Type: ' . $type);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    }

    /** CSV with a UTF-8 mark so Excel shows GH₵, and formula cells neutralised. */
    public static function csv(array $rows, string $filename): void
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static function ($cell) {
                $cell = (string) $cell;
                // =, +, -, @ at the start would run as a formula in Excel.
                return preg_match('/^[=+\-@\t\r]/', $cell) && !is_numeric($cell) ? "'" . $cell : $cell;
            }, $row), ',', '"', '');
        }
        rewind($handle);
        self::download((string) stream_get_contents($handle), $filename, 'text/csv; charset=utf-8');
    }
}
