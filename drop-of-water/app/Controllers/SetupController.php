<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Validator;
use App\Core\View;
use App\Services\Audit;
use App\Services\DemoSeeder;

/**
 * First-administrator registration. It works only while no Super Administrator
 * exists, and asks for a code written to a file on the server, so someone who
 * merely finds the address first cannot claim the system.
 */
final class SetupController
{
    private static function codeFile(): string
    {
        return BASE_PATH . '/storage/setup-code.txt';
    }

    private static function code(): string
    {
        $file = self::codeFile();
        if (!is_file($file)) {
            $code = strtoupper(implode('-', str_split(bin2hex(random_bytes(6)), 4)));
            if (@file_put_contents($file, $code, LOCK_EX) === false) {
                throw new HttpException(500, 'The storage folder is not writable. Give the web server write access to it and reload.');
            }
        }
        return trim((string) file_get_contents($file));
    }

    public function form(): void
    {
        $this->guard();
        self::code();
        View::render('auth/setup', ['title' => 'Set up the system'], 'guest');
    }

    public function store(): void
    {
        $this->guard();
        $check = (new Validator())->text('full_name', 'Full name', 120)->text('username', 'Username', 60, true, 3)->email('email', 'Email address', true)
            ->phone('phone', 'Phone number')->password('password', 'password_confirm');
        if (!preg_match('/^[A-Za-z0-9._\-]*$/', Request::str('username'))) {
            $check->fail('username', 'Use letters, numbers, dots and dashes only.');
        }
        // Slow down guessing; the code itself has 48 random bits.
        if (!hash_equals(self::code(), strtoupper(Request::str('setup_code')))) {
            usleep(500000);
            $check->fail('setup_code', 'This does not match storage/setup-code.txt.');
        }
        $in = $check->done();
        // The lock stops two people registering at the same moment.
        if ((int) Database::value("SELECT GET_LOCK('dow_setup', 5)") !== 1) {
            throw new HttpException(422, 'Setup is already running in another window.');
        }
        $this->guard();
        $id = Database::insert('users', [
            'role_id' => Database::value("SELECT id FROM roles WHERE slug='super_admin'"), 'username' => $in['username'], 'full_name' => $in['full_name'],
            'email' => $in['email'], 'phone' => $in['phone'], 'password_hash' => password_hash($in['password'], PASSWORD_DEFAULT), 'created_at' => Clock::now(),
        ]);
        @unlink(self::codeFile());
        Auth::signIn(Database::one('SELECT * FROM users WHERE id=?', [$id]));
        Settings::set('app_url', Request::origin()); // used in reset links and receipt QR codes
        Audit::log('system.setup', "Registered the first Super Administrator, {$in['full_name']}", 'user', $id);
        if (Request::bool('demo')) {
            DemoSeeder::run($id);
            Session::flash('info', 'Demonstration members and payments were added.');
        }
        Session::flash('success', 'The system is ready. Start with Settings, then register your first member.');
        Response::redirect('/');
    }

    private function guard(): void
    {
        if (!App::needsSetup()) {
            throw new HttpException(404);
        }
    }
}
