<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Auth;
use Ayu\Core\Controller;
use Ayu\Core\DomainException;
use Ayu\Core\HttpException;
use Ayu\Core\Migrator;
use Ayu\Core\Request;
use Ayu\Core\Session;
use Ayu\Services\UserService;

/** One-time browser installer: applies migrations and creates the first administrator. */
final class SetupController extends Controller
{
    private function guard(): void
    {
        if ($this->app->isInstalled()) {
            $this->redirect('login', [], 'The system is already installed.', 'info');
        }
        if (!$this->app->webSetupAllowed()) {
            throw new HttpException(403, 'Browser setup is disabled or you are not on the server computer. Run "php bin/console.php migrate" and "php bin/console.php create-admin" instead.');
        }
    }

    public function show(Request $req): string
    {
        $this->guard();
        $status = (new Migrator($this->db))->status();
        return $this->app->view->render('setup/index', ['title' => 'First-time setup', 'migrations' => $status, 'wide' => true], 'layouts/guest');
    }

    public function run(Request $req): never
    {
        $this->guard();
        $org = $req->input('org_name');
        $username = strtolower($req->input('username'));
        $name = $req->input('full_name');
        $password = $req->input('password');
        if ($org === '' || $name === '') {
            throw new DomainException('Enter the organisation name and your full name.');
        }
        if ($password !== $req->input('confirm_password')) {
            throw new DomainException('The passwords do not match.');
        }
        if ($problem = Auth::passwordProblem($password, $username)) {
            throw new DomainException($problem);
        }
        (new Migrator($this->db))->migrate();
        $id = $this->app->service(UserService::class)->createInitialAdmin($username, $name, $password);
        $this->app->settings->set('org_name', mb_substr($org, 0, 120), $id);
        if ($req->input('org_motto') !== '') {
            $this->app->settings->set('org_motto', mb_substr($req->input('org_motto'), 0, 120), $id);
        }
        $this->auth->login(['id' => $id]);
        Session::flash('success', 'Setup complete. Next: set allow_web_setup to false in config.php, then add officers under User accounts and set the monthly savings rate under Settings.');
        header('Location: ' . url('dashboard'), true, 303);
        exit;
    }
}
