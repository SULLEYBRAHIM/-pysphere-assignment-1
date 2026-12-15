<?php
declare(strict_types=1);

namespace Ayu\Core;

use PDOException;
use Throwable;

/**
 * Application container and front controller. Owns the shared services and
 * turns a Request into a response by looking up the route table.
 */
final class App
{
    public Database $db;
    public Auth $auth;
    public View $view;
    public Audit $audit;
    public Settings $settings;
    private array $services = [];

    public function __construct(public readonly array $config)
    {
    }

    public function boot(): void
    {
        $this->db = new Database($this->config['db']);
        $this->auth = new Auth($this->db);
        $this->view = new View($this);
        $this->audit = new Audit($this->db);
        $this->settings = new Settings($this->db);
    }

    /**
     * Lazily created domain service, e.g. $app->service(PaymentService::class).
     * @template T
     * @param class-string<T> $class
     * @return T
     */
    public function service(string $class): object
    {
        return $this->services[$class] ??= new $class($this);
    }

    public function debug(): bool
    {
        return (bool) ($this->config['app']['debug'] ?? false);
    }

    public function handle(Request $req): void
    {
        $this->sendSecurityHeaders();
        Session::start((int) ($this->config['app']['session_idle_minutes'] ?? 30));

        try {
            try {
                try {
                    $this->boot();
                } catch (PDOException $e) {
                    // Fresh XAMPP install: let the local setup wizard create the database.
                    if (str_contains($e->getMessage(), 'Unknown database') && $this->webSetupAllowed()) {
                        Migrator::createDatabase($this->config['db']);
                        $this->boot();
                    } else {
                        throw $e;
                    }
                }
            } catch (PDOException $e) {
                $this->logError($e);
                http_response_code(503);
                echo $this->standalonePage(
                    'Database unavailable',
                    'The application could not connect to MySQL. Start MySQL in the XAMPP control panel and check the database settings in config.php.'
                        . ($this->debug() ? '<pre>' . e($e->getMessage()) . '</pre>' : '')
                );
                return;
            }

            $routes = require AYU_ROOT . '/src/routes.php';

            if (!$this->isInstalled() && !str_starts_with($req->route, 'setup')) {
                header('Location: ' . url('setup'), true, 303);
                return;
            }

            $route = $routes[$req->route] ?? null;
            if ($route === null) {
                throw new HttpException(404);
            }
            [$method, $controllerClass, $action, $permission] = $route;

            if ($req->method !== $method) {
                throw new HttpException(405);
            }
            if ($req->isPost()) {
                Csrf::verify($_POST['_token'] ?? null);
            }

            $user = $this->auth->user();
            if ($permission === 'guest') {
                if ($user !== null) {
                    $this->redirectHome();
                }
            } elseif ($permission !== 'public') {
                if ($user === null) {
                    if ($req->method === 'GET' && $req->route !== 'dashboard') {
                        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
                    }
                    header('Location: ' . url('login'), true, 303);
                    return;
                }
                if ($user['must_change_password'] && !in_array($req->route, ['account/password', 'account/password/update', 'logout'], true)) {
                    header('Location: ' . url('account/password'), true, 303);
                    return;
                }
                if ($req->route === 'dashboard' && $user['role'] === 'member') {
                    header('Location: ' . url('portal'), true, 303);
                    return;
                }
                if ($permission !== 'auth' && !$this->auth->can($permission)) {
                    throw new HttpException(403);
                }
            }

            $controller = new $controllerClass($this);
            $output = $controller->$action($req);
            if (is_string($output)) {
                echo $output;
            }
        } catch (ValidationException|DomainException $e) {
            $this->bounceBack($req, $e->getMessage());
        } catch (PDOException $e) {
            if ($req->isPost() && $e->getCode() === '23000') {
                $this->logError($e);
                $this->bounceBack($req, $this->constraintMessage($e));
            }
            $this->renderError($e);
        } catch (HttpException $e) {
            http_response_code($e->status);
            echo $this->errorPage($e->status, $e->getMessage());
        } catch (Throwable $e) {
            $this->renderError($e);
        }
    }

    private function redirectHome(): never
    {
        header('Location: ' . url('dashboard'), true, 303);
        exit;
    }

    private function bounceBack(Request $req, string $message): never
    {
        Session::flash('error', $message);
        if ($req->isPost()) {
            Session::rememberInput($req->all());
        }
        $back = $req->input('_back');
        $target = $back !== '' && preg_match('/^index\.php(\?[^\s"<>]*)?$/', $back) ? $back : $this->safeReferer();
        header('Location: ' . $target, true, 303);
        exit;
    }

    private function safeReferer(): string
    {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $parts = parse_url($ref);
        if ($ref !== '' && ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '') === $host) {
            return 'index.php' . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
        return url('dashboard');
    }

    private function constraintMessage(PDOException $e): string
    {
        $msg = $e->getMessage();
        return match (true) {
            str_contains($msg, 'Duplicate entry') => 'That record already exists. Check unique values such as reference numbers, usernames and membership numbers.',
            str_contains($msg, 'foreign key') => 'This record is linked to other records and cannot be changed that way.',
            default => 'The database rejected this change. Check the values and try again.',
        };
    }

    private function renderError(Throwable $e): void
    {
        $this->logError($e);
        http_response_code(500);
        $detail = $this->debug() ? $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() : null;
        echo $this->errorPage(500, 'An unexpected error occurred. It has been logged for the administrator.', $detail);
    }

    private function errorPage(int $status, string $message, ?string $detail = null): string
    {
        try {
            return $this->view->render('errors/error', compact('status', 'message', 'detail'), isset($this->auth) && $this->auth->user() ? 'layouts/app' : 'layouts/guest');
        } catch (Throwable) {
            return $this->standalonePage('Error ' . $status, e($message));
        }
    }

    private function standalonePage(string $title, string $html): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . e($title)
            . '</title><link rel="stylesheet" href="assets/app.css"></head><body class="guest"><main class="guest-card"><h1>'
            . e($title) . '</h1><p>' . $html . '</p></main></body></html>';
    }

    public function logError(Throwable $e): void
    {
        $dir = AYU_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $line = sprintf("[%s] %s: %s in %s:%d\n", date('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
        @file_put_contents($dir . '/app-' . date('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** The browser setup wizard is only offered on this computer and when enabled in config. */
    public function webSetupAllowed(): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return (bool) ($this->config['app']['allow_web_setup'] ?? false) && in_array($ip, ['127.0.0.1', '::1'], true);
    }

    public function isInstalled(): bool
    {
        try {
            return (int) $this->db->value('SELECT COUNT(*) FROM users') > 0;
        } catch (PDOException) {
            return false;
        }
    }

    private function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
        header('Cache-Control: no-store, private');
    }
}
