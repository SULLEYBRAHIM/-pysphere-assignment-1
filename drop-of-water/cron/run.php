<?php
/**
 * The scheduled task. Run it every 15 minutes with Windows Task Scheduler
 * (cron/run.bat) or cron; it decides for itself what is due:
 *   1. queue today's reminders (after the hour set on the Reminders page)
 *   2. send waiting SMS, WhatsApp and e-mail messages
 *   3. make the daily automatic backup
 * Running it more often, or twice at once, never sends a reminder twice.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Core\Settings;
use App\Services\BackupService;
use App\Services\NotificationService;
use App\Services\ReminderService;

date_default_timezone_set(Settings::get('timezone', 'Africa/Accra') ?: 'Africa/Accra');
if ((int) Database::value("SELECT GET_LOCK('dow_cron', 0)") !== 1) {
    echo "Another run is still working.\n";
    exit(0);
}
$failed = false;
$tasks = [
    'Reminders queued' => static fn () => json_encode(ReminderService::run()),
    'Messages'         => static fn () => json_encode(NotificationService::deliver()),
    'Automatic backup' => static fn () => BackupService::automatic() ?? 'not due',
];
// One failing step must not stop the others.
foreach ($tasks as $name => $task) {
    try {
        echo '[' . Clock::now() . "] $name: " . $task() . "\n";
    } catch (Throwable $error) {
        $failed = true;
        error_log("Scheduled task, $name: $error");
        fwrite(STDERR, "$name failed: {$error->getMessage()}\n");
    }
}
Settings::set('last_cron_at', Clock::now());
Database::value("SELECT RELEASE_LOCK('dow_cron')");
exit($failed ? 1 : 0);
