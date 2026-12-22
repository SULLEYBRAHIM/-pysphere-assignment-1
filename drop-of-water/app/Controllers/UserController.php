<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\User;
use App\Services\Audit;
use App\Services\UserService;

final class UserController
{
    public function index(): void
    {
        View::render('users/index', ['title' => 'Staff', 'users' => User::staff(), 'new_login' => Session::pull('new_login')]);
    }

    private function roleOptions(): array
    {
        return Database::pairs("SELECT id, name FROM roles WHERE slug<>'member'" . (Auth::isSuper() ? '' : " AND slug<>'super_admin'") . ' ORDER BY id');
    }

    public function create(): void
    {
        View::render('users/form', ['title' => 'Add staff', 'u' => null, 'roles' => $this->roleOptions()]);
    }

    private function input(): array
    {
        $check = (new Validator())->text('full_name', 'Full name', 120, true, 3)->text('username', 'Username', 60, true, 3)->email('email')->phone('phone', 'Phone number', false)->number('role_id', 'Role', 1, 999);
        if (!preg_match('/^[A-Za-z0-9._\-]*$/', Request::str('username'))) {
            $check->fail('username', 'Use letters, numbers, dots and dashes only.');
        }
        return $check->done();
    }

    public function store(): void
    {
        $in = $this->input();
        $password = UserService::createStaff($in);
        $_SESSION['new_login'] = ['name' => $in['full_name'], 'username' => $in['username'], 'password' => $password];
        Session::flash('success', 'Staff account created.');
        Response::redirect('/users');
    }

    public function edit(string $id): void
    {
        View::render('users/form', ['title' => 'Edit staff', 'u' => UserService::staffMember((int) $id), 'roles' => $this->roleOptions()]);
    }

    public function update(string $id): void
    {
        UserService::updateStaff((int) $id, $this->input());
        Session::flash('success', 'Staff account saved.');
        Response::redirect('/users');
    }

    public function status(string $id): void
    {
        $in = (new Validator())->choice('status', 'a status', ['active', 'disabled'])->done();
        UserService::setStatus((int) $id, $in['status']);
        Session::flash('success', $in['status'] === 'active' ? 'Account enabled.' : 'Account disabled and signed out everywhere.');
        Response::redirect('/users');
    }

    public function password(string $id): void
    {
        $user = UserService::staffMember((int) $id);
        $_SESSION['new_login'] = ['name' => $user['full_name'], 'username' => $user['username'], 'password' => UserService::resetStaffPassword((int) $id)];
        Response::redirect('/users');
    }

    public function roles(): void
    {
        $this->superOnly();
        $held = [];
        foreach (Database::all('SELECT * FROM role_permissions') as $row) {
            $held[$row['role_id']][$row['permission_id']] = true;
        }
        View::render('users/roles', ['title' => 'Roles and access', 'roles' => Database::all("SELECT * FROM roles WHERE slug IN ('administrator','collector') ORDER BY id"), 'permissions' => Database::all('SELECT * FROM permissions ORDER BY FIELD(module,\'Administration\'), id'), 'held' => $held]);
    }

    public function saveRoles(): void
    {
        $this->superOnly();
        Database::transaction(static function () {
            $valid = array_map('intval', Database::column('SELECT id FROM permissions'));
            foreach (Database::all("SELECT * FROM roles WHERE slug IN ('administrator','collector')") as $role) {
                $ids = array_intersect(Request::ints('role_' . $role['id']), $valid);
                Database::run('DELETE FROM role_permissions WHERE role_id=?', [$role['id']]);
                foreach (array_unique($ids) as $permission) {
                    Database::insert('role_permissions', ['role_id' => $role['id'], 'permission_id' => $permission]);
                }
                Audit::log('role.updated', "Changed what {$role['name']} can do", 'role', (int) $role['id'], null, ['permissions' => array_values($ids)]);
            }
        });
        Session::flash('success', 'Access saved. It applies from the next click.');
        Response::redirect('/roles');
    }

    /** Otherwise an administrator could grant themselves more access. */
    private function superOnly(): void
    {
        if (!Auth::isSuper()) {
            throw new HttpException(403, 'Only a Super Administrator can change roles.');
        }
    }
}
