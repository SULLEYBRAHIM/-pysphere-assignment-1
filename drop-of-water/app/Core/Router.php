<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Maps METHOD + path to a controller action. Each route states who may open
 * it: 'public', 'auth' (anyone signed in), 'member', or a permission slug.
 * There is no default, so a route cannot be left open by accident.
 */
final class Router
{
    private array $routes = [];

    public function get(string $path, array $action, string $access): void
    {
        $this->routes[] = ['GET', $path, $action, $access];
    }

    public function post(string $path, array $action, string $access): void
    {
        $this->routes[] = ['POST', $path, $action, $access];
    }

    public function dispatch(string $method, string $path): void
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        $otherMethod = false;
        foreach ($this->routes as [$verb, $pattern, $action, $access]) {
            $regex = '#^' . preg_replace(['/\{(\w*id)\}/i', '/\{(\w+)\}/'], ['(\d{1,18})', '([A-Za-z0-9._\-]{1,150})'], $pattern) . '$#D';
            if (!preg_match($regex, $path, $match)) {
                continue;
            }
            if ($verb !== $method) {
                $otherMethod = true;
                continue;
            }
            $this->authorize($access);
            [$class, $function] = $action;
            (new $class())->$function(...array_slice($match, 1));
            return;
        }
        throw new HttpException($otherMethod ? 405 : 404);
    }

    private function authorize(string $access): void
    {
        if ($access === 'public') {
            return;
        }
        $user = Auth::user();
        if ($user === null) {
            if (Request::wantsJson()) {
                Response::json(['error' => 'Please sign in again.'], 401);
            }
            if (!Request::isPost() && Request::$path !== '/') {
                $_SESSION['intended'] = Request::$path;
            }
            Response::redirect('/login');
        }
        // A temporary password must be replaced before anything else.
        if ($user['must_change_password'] && !in_array(Request::$path, ['/account/password', '/logout'], true)) {
            Session::flash('info', 'Choose your own password to continue.');
            Response::redirect('/account/password');
        }
        if ($access === 'member') {
            Auth::memberId();
        } elseif ($access !== 'auth') {
            Auth::require($access);
        }
    }
}
