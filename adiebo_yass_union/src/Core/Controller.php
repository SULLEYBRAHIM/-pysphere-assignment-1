<?php
declare(strict_types=1);

namespace Ayu\Core;

abstract class Controller
{
    protected Database $db;
    protected Auth $auth;

    public function __construct(protected readonly App $app)
    {
        $this->db = $app->db;
        $this->auth = $app->auth;
    }

    protected function view(string $template, array $data = []): string
    {
        return $this->app->view->render($template, $data);
    }

    protected function redirect(string $route, array $params = [], ?string $message = null, string $type = 'success'): never
    {
        if ($message !== null) {
            Session::flash($type, $message);
        }
        Session::clearInput();
        header('Location: ' . url($route, $params), true, 303);
        exit;
    }

    protected function userId(): int
    {
        return (int) $this->auth->id();
    }

    protected function audit(string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        $this->app->audit->log($this->auth->id(), $action, $entityType, $entityId, $details);
    }

    protected function findOr404(string $sql, array $params): array
    {
        $row = $this->db->one($sql, $params);
        if ($row === null) {
            throw new HttpException(404);
        }
        return $row;
    }

    protected function paginate(string $countSql, array $params, Request $req, int $perPage = 25): Paginator
    {
        return new Paginator((int) $this->db->value($countSql, $params), $req->int('page', true), $perPage);
    }

    /** Send rows as a CSV download with spreadsheet formula injection neutralised. */
    protected function csv(string $filename, array $headers, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '-', $filename) . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            $line = [];
            foreach (array_values($row) as $value) {
                $value = (string) ($value ?? '');
                $line[] = preg_match('/^[=+\-@\t\r]/', $value) && !is_numeric($value) ? "'" . $value : $value;
            }
            fputcsv($out, $line);
        }
        fclose($out);
        exit;
    }
}
