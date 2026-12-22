<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\View;
use App\Services\Audit;
use App\Services\BackupService;

final class BackupController
{
    public function index(): void
    {
        View::render('backups/index', ['title' => 'Backups', 'backups' => BackupService::sync()]);
    }

    public function create(): void
    {
        BackupService::create();
        Session::flash('success', 'Backup saved.');
        Response::redirect('/backups');
    }

    public function download(string $name): void
    {
        $path = BackupService::path($name);
        Audit::log('backup.downloaded', "Downloaded backup $name", 'backup');
        Response::download((string) file_get_contents($path), $name, 'application/gzip');
    }

    /** Destructive, so the password is asked for again. */
    private function confirmPassword(): void
    {
        if (!password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '', Auth::user()['password_hash'])) {
            throw new RuleException('That is not your password. Nothing was changed.');
        }
    }

    public function restore(string $name): void
    {
        $this->confirmPassword();
        if (Request::str('confirm') !== 'RESTORE') {
            throw new RuleException('Type RESTORE to confirm. Nothing was changed.');
        }
        $safety = BackupService::restore($name);
        Session::flash('success', "Restored. The data from before is saved as $safety.");
        Response::redirect('/backups');
    }

    public function delete(string $name): void
    {
        $this->confirmPassword();
        BackupService::delete($name);
        Session::flash('success', 'Backup deleted.');
        Response::redirect('/backups');
    }
}
