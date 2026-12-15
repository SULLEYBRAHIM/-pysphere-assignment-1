<?php
declare(strict_types=1);

/*
 * Command-line tools. Run from the application folder, e.g. on XAMPP for Windows:
 *   C:\xampp\php\php.exe bin\console.php migrate
 */

use Ayu\Core\Auth;
use Ayu\Core\Migrator;
use Ayu\Services\DemoSeeder;
use Ayu\Services\UserService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/** @var Ayu\Core\App $app */
$app = require dirname(__DIR__) . '/src/bootstrap.php';
$command = $argv[1] ?? 'help';

function ask(string $prompt, bool $hidden = false): string
{
    echo $prompt;
    if ($hidden && DIRECTORY_SEPARATOR === '/' && posix_isatty(STDIN)) {
        system('stty -echo');
        $value = trim((string) fgets(STDIN));
        system('stty echo');
        echo "\n";
        return $value;
    }
    return trim((string) fgets(STDIN));
}

try {
    switch ($command) {
        case 'migrate':
            Migrator::createDatabase($app->config['db']);
            $app->boot();
            $applied = (new Migrator($app->db))->migrate();
            echo $applied ? 'Applied: ' . implode(', ', $applied) . "\n" : "Database is up to date.\n";
            break;

        case 'status':
            $app->boot();
            foreach ((new Migrator($app->db))->status() as $m) {
                printf("  [%s] %s\n", $m['applied'] ? 'x' : ' ', $m['version']);
            }
            printf("Users: %d\n", (int) $app->db->value('SELECT COUNT(*) FROM users'));
            break;

        case 'create-admin':
            $app->boot();
            $username = strtolower($argv[2] ?? ask('Administrator username: '));
            $name = $argv[3] ?? ask('Full name: ');
            $password = ask('Password (10+ chars, upper, lower, number): ', true);
            if ($password !== ask('Repeat password: ', true)) {
                throw new RuntimeException('Passwords do not match.');
            }
            $app->service(UserService::class)->createInitialAdmin($username, $name, $password);
            echo "Administrator '$username' created. Sign in at public/index.php\n";
            break;

        case 'seed-demo':
            $app->boot();
            if (($argv[2] ?? '') !== '--yes') {
                echo "This adds demo officers, members and transactions. Never run it on real data.\nRun again with: seed-demo --yes\n";
                break;
            }
            $accounts = $app->service(DemoSeeder::class)->run();
            echo "Demo data created. Accounts (all must change password on first sign-in except admin):\n";
            foreach ($accounts as $u => $p) {
                printf("  %-12s %s\n", $u, $p);
            }
            break;

        case 'unlock':
            $app->boot();
            $n = $app->db->update('users', ['failed_attempts' => 0, 'locked_until' => null], 'username = ?', [strtolower($argv[2] ?? '')]);
            echo $n ? "Unlocked.\n" : "No such user.\n";
            break;

        case 'reset-password':
            $app->boot();
            $temp = Auth::temporaryPassword();
            $n = $app->db->update('users', [
                'password_hash' => password_hash($temp, PASSWORD_DEFAULT), 'must_change_password' => 1,
                'failed_attempts' => 0, 'locked_until' => null,
            ], 'username = ?', [strtolower($argv[2] ?? '')]);
            if ($n) {
                $app->audit->log(null, 'user.password_reset_cli', 'user', (int) $app->db->value('SELECT id FROM users WHERE username = ?', [strtolower($argv[2])]));
            }
            echo $n ? "Temporary password: $temp\n" : "No such user.\n";
            break;

        default:
            echo <<<TXT
Adiebo Yass Union management system v2 — console

  migrate                  Create the database (if needed) and apply pending migrations
  status                   Show applied migrations
  create-admin [user] [name]  Create the first administrator account
  reset-password <user>    Issue a temporary password (recovery when locked out)
  unlock <user>            Clear a sign-in lockout
  seed-demo --yes          Load demonstration data (test machines only)

TXT;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
