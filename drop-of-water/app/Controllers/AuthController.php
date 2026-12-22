<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Validator;
use App\Core\View;
use App\Services\Audit;
use App\Services\UserService;

final class AuthController
{
    public function loginForm(): void
    {
        if (Auth::user()) {
            Response::redirect('/');
        }
        View::render('auth/login', ['title' => 'Sign in'], 'guest');
    }

    public function login(): void
    {
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $login = Request::str('login');
        if ($login === '' || $password === '') {
            throw new RuleException('Enter your sign-in name and password.');
        }
        $intended = Session::pull('intended', '/');
        UserService::attempt($login, $password);
        Response::redirect(is_string($intended) ? $intended : '/');
    }

    public function logout(): void
    {
        Audit::log('auth.logout', 'Signed out', 'user', Auth::id());
        Session::reset();
        Session::flash('success', 'You are signed out.');
        Response::redirect('/login');
    }

    /** The idle warning calls this when the person chooses to stay. */
    public function keepAlive(): void
    {
        Response::json(['ok' => true]);
    }

    public function forgotForm(): void
    {
        View::render('auth/forgot', ['title' => 'Reset your password', 'ready' => Settings::on('email_enabled') && Settings::get('app_url') !== ''], 'guest');
    }

    public function forgot(): void
    {
        $in = (new Validator())->email('email', 'Email address', true)->done();
        if (Settings::on('email_enabled') && Settings::get('app_url') !== '') {
            UserService::requestReset($in['email']);
        }
        Session::flash('success', 'If that address belongs to an account, a reset link is on its way. It works for one hour.');
        Response::redirect('/login');
    }

    public function resetForm(string $token): void
    {
        if (!UserService::resetUser($token)) {
            Session::flash('error', 'That reset link has expired or was already used. Ask for a new one.');
            Response::redirect('/forgot');
        }
        View::render('auth/reset', ['title' => 'Choose a new password', 'token' => $token], 'guest');
    }

    public function reset(string $token): void
    {
        $user = UserService::resetUser($token);
        if (!$user) {
            Session::flash('error', 'That reset link has expired or was already used. Ask for a new one.');
            Response::redirect('/forgot');
        }
        $in = (new Validator())->password('password', 'password_confirm')->done();
        UserService::setPassword((int) $user['id'], $in['password']);
        Audit::log('auth.reset', 'Set a new password with a reset link', 'user', (int) $user['id'], null, null, (int) $user['id']);
        Session::flash('success', 'Your password is changed. Sign in with the new one.');
        Response::redirect('/login');
    }

    public function passwordForm(): void
    {
        View::render('auth/password', ['title' => 'Change password']);
    }

    public function password(): void
    {
        $user = Auth::user();
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $check = (new Validator())->password('password', 'password_confirm');
        if (!password_verify($current, $user['password_hash'])) {
            $check->fail('current_password', 'This is not your current password.');
        } elseif (($_POST['password'] ?? '') === $current) {
            $check->fail('password', 'Choose a password you have not just used.');
        }
        $in = $check->done();
        $fresh = UserService::setPassword((int) $user['id'], $in['password']);
        Auth::signIn($fresh); // other devices are signed out, this one stays
        Audit::log('auth.password_changed', 'Changed own password', 'user', Auth::id());
        Session::flash('success', 'Password changed. Other devices have been signed out.');
        Response::redirect('/');
    }
}
