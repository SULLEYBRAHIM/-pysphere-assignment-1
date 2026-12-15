<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Permissions;
use Ayu\Core\Request;
use Ayu\Core\Session;
use Ayu\Core\Validator;
use Ayu\Services\UserService;

final class UserController extends Controller
{
    public function index(Request $req): string
    {
        $users = $this->db->all('SELECT u.*, m.full_name member_name FROM users u LEFT JOIN members m ON m.id = u.member_id ORDER BY u.active DESC, u.role = \'member\', u.full_name');
        $members = $this->db->pairs("SELECT m.id, CONCAT(m.full_name, ' (', m.membership_no, ')') FROM members m ORDER BY m.full_name");
        $edit = $req->int('edit', true) ? $this->db->one('SELECT * FROM users WHERE id = ?', [$req->int('edit', true)]) : null;
        $secret = $_SESSION['_one_time_secret'] ?? null;
        unset($_SESSION['_one_time_secret']);
        return $this->view('users/index', ['title' => 'User accounts', 'roles' => Permissions::ROLES, 'matrix' => Permissions::matrix()] + compact('users', 'members', 'edit', 'secret'));
    }

    private function validated(Request $req, bool $new): array
    {
        $v = new Validator($req);
        if ($new) {
            $v->required('username', 'Username', 60);
        }
        return $v->required('full_name', 'Full name', 150)->email('email', 'Email')
            ->in('role', 'role', array_keys(Permissions::ROLES))->id('member_id', 'member', false)->validate();
    }

    private function showSecret(string $username, string $password): void
    {
        $_SESSION['_one_time_secret'] = ['username' => $username, 'password' => $password];
    }

    public function store(Request $req): never
    {
        $d = $this->validated($req, true);
        $password = $this->app->service(UserService::class)->create($d, $this->userId());
        $this->showSecret(strtolower($d['username']), $password);
        $this->redirect('users', [], 'Account created.');
    }

    public function update(Request $req): never
    {
        $id = $req->int('id');
        $this->findOr404('SELECT id FROM users WHERE id = ?', [$id]);
        $this->app->service(UserService::class)->update($id, $this->validated($req, false), $this->userId());
        $this->redirect('users', [], 'Account updated.');
    }

    public function reset(Request $req): never
    {
        $id = $req->int('id');
        $username = (string) $this->db->value('SELECT username FROM users WHERE id = ?', [$id]);
        $password = $this->app->service(UserService::class)->resetPassword($id, $this->userId());
        $this->showSecret($username, $password);
        $this->redirect('users', [], 'Temporary password issued.');
    }

    public function toggle(Request $req): never
    {
        $id = $req->int('id');
        $active = (bool) $this->db->value('SELECT active FROM users WHERE id = ?', [$id]);
        $this->app->service(UserService::class)->setActive($id, !$active, $this->userId());
        $this->redirect('users', [], $active ? 'Account deactivated.' : 'Account reactivated.', 'info');
    }

    public function unlock(Request $req): never
    {
        $this->app->service(UserService::class)->unlock($req->int('id'), $this->userId());
        $this->redirect('users', [], 'Account unlocked.');
    }
}
