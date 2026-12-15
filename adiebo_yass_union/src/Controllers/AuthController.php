<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Session;
use Ayu\Services\UserService;

final class AuthController extends Controller
{
    public function showLogin(Request $req): string
    {
        return $this->app->view->render('auth/login', ['title' => 'Sign in'], 'layouts/guest');
    }

    public function login(Request $req): never
    {
        $username = strtolower($req->input('username'));
        $result = $this->auth->attempt($username, (string) ($_POST['password'] ?? ''), $req->ip);
        if (is_string($result)) {
            usleep(300000);
            $this->app->audit->log(null, 'auth.login_failed', null, null, ['username' => mb_substr($username, 0, 60)]);
            Session::rememberInput(['username' => $username]);
            Session::flash('error', $result);
            header('Location: ' . url('login'), true, 303);
            exit;
        }
        $this->auth->login($result);
        $this->app->audit->log((int) $result['id'], 'auth.login');
        $intended = $_SESSION['_intended'] ?? null;
        unset($_SESSION['_intended']);
        Session::clearInput();
        $target = is_string($intended) && preg_match('#/index\.php\?r=[a-z0-9/_-]+[^"<>\s]*$#', $intended) ? 'index.php' . strstr($intended, '?') : url('dashboard');
        header('Location: ' . $target, true, 303);
        exit;
    }

    public function logout(Request $req): never
    {
        $this->audit('auth.logout');
        $this->auth->logout();
        Session::flash('info', 'You have signed out.');
        header('Location: ' . url('login'), true, 303);
        exit;
    }

    public function showPassword(Request $req): string
    {
        $forced = (bool) $this->auth->user()['must_change_password'];
        return $this->app->view->render('auth/password', ['title' => 'Change password', 'forced' => $forced], $forced ? 'layouts/guest' : 'layouts/app');
    }

    public function updatePassword(Request $req): never
    {
        $this->app->service(UserService::class)->changeOwnPassword(
            $this->userId(),
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['confirm_password'] ?? '')
        );
        session_regenerate_id(true);
        $this->redirect('dashboard', [], 'Your password has been changed.');
    }
}
