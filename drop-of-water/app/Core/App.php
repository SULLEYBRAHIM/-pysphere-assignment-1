<?php
declare(strict_types=1);

namespace App\Core;

/** Runs one web request from start to finish. */
final class App
{
    public static function run(): void
    {
        ob_start();
        Request::boot();
        self::headers();
        Session::start(Request::$base);
        try {
            self::handle();
        } catch (\Throwable $error) {
            self::fail($error);
        }
    }

    private static function headers(): void
    {
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        // Scripts only from our own files: injected <script> tags do not run.
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        header('Cache-Control: no-store, private');
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    private static function handle(): void
    {
        try {
            date_default_timezone_set(Settings::get('timezone', 'Africa/Accra') ?: 'Africa/Accra');
        } catch (\PDOException $error) {
            error_log('Database: ' . $error->getMessage());
            http_response_code(503);
            View::render('errors/database', ['detail' => Config::get('debug') ? $error->getMessage() : ''], 'guest');
            return;
        }

        if (Session::expireIfStale(max(5, Settings::int('session_timeout', 20)), (int) Config::get('session_absolute_hours'))) {
            Session::flash('info', 'You were signed out after a period without activity.');
        }
        Auth::load();
        // Form state from a failed submission, shown once.
        $GLOBALS['old_input'] = Session::pull('old_input', []);
        $GLOBALS['form_errors'] = Session::pull('form_errors', []);

        // A new installation has no Super Administrator yet: only /setup works.
        if (Auth::user() === null && Request::$path !== '/setup' && self::needsSetup()) {
            Response::redirect('/setup');
        }
        if (Request::isPost()) {
            // When an upload exceeds post_max_size PHP hands us an empty form.
            if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                throw new RuleException('The upload is too large. Choose a smaller file.');
            }
            Csrf::check();
        }
        $router = new Router();
        require BASE_PATH . '/app/routes.php';
        $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', Request::$path);
    }

    public static function needsSetup(): bool
    {
        return !Database::value("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='super_admin' LIMIT 1");
    }

    private static function fail(\Throwable $error): void
    {
        while (ob_get_level() > 1) {
            ob_end_clean();
        }
        ob_clean();
        if ($error instanceof RuleException) {
            if (Request::wantsJson()) {
                Response::json(['error' => $error->getMessage(), 'errors' => $error->errors], 422);
            }
            if (Request::isPost()) {
                Session::flash('error', $error->getMessage());
                $_SESSION['form_errors'] = $error->errors;
                $_SESSION['old_input'] = array_filter($_POST, static function ($value, $key) {
                    return is_string($value) && $key[0] !== '_' && stripos((string) $key, 'password') === false && stripos((string) $key, 'secret') === false;
                }, ARRAY_FILTER_USE_BOTH);
                Response::back();
            }
            self::page(422, $error->getMessage());
            return;
        }
        if ($error instanceof HttpException) {
            self::page($error->status, $error->getMessage());
            return;
        }
        // Full detail goes to the log; the browser gets a reference to quote.
        $reference = strtoupper(bin2hex(random_bytes(3)));
        error_log("[$reference] " . $error);
        self::page(500, Config::get('debug') ? (string) $error : "Something went wrong on our side. Quote reference $reference to your administrator.");
    }

    private static function page(int $status, string $message): void
    {
        // Apache turns the unofficial status 419 into a 500, so it goes out as 403.
        $code = $status === 419 ? 403 : $status;
        $titles = [403 => 'No access', 404 => 'Page not found', 405 => 'That link needs a form', 419 => 'Form expired', 422 => 'That did not work', 500 => 'System error'];
        if (Request::wantsJson()) {
            Response::json(['error' => $message !== '' ? $message : ($titles[$status] ?? 'Error')], $code);
        }
        http_response_code($code);
        View::render('errors/page', ['title' => $titles[$status] ?? 'Error', 'status' => $status, 'message' => $message !== '' ? $message : 'Check the address, or go back to the start page.'], Auth::user() ? 'app' : 'guest');
    }
}
