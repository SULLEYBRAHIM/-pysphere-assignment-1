<?php
declare(strict_types=1);

namespace App\Controllers;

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
use App\Services\NotificationService;
use App\Services\ReminderService;

final class NotificationController
{
    public function inbox(): void
    {
        View::render('notifications/inbox', ['title' => 'Notifications', 'inbox' => NotificationService::inbox(Auth::user(), 100)]);
    }

    public function read(): void
    {
        NotificationService::markRead(Auth::user(), Request::int('id'));
        if (Request::wantsJson()) {
            Response::json(['ok' => true]);
        }
        Response::back();
    }

    public function manage(): void
    {
        $status = Request::str('status');
        $where = "n.member_id IS NOT NULL" . (in_array($status, ['pending', 'sent', 'failed'], true) ? " AND n.status='$status'" : '');
        $total = (int) Database::value("SELECT COUNT(*) FROM notifications n WHERE $where");
        $pages = max(1, (int) ceil($total / 25));
        $page = min(max(1, Request::int('page', 1)), $pages);
        View::render('notifications/manage', [
            'title' => 'Reminders', 'templates' => Database::all('SELECT * FROM notification_templates ORDER BY id'), 'status' => $status,
            'log' => ['rows' => Database::all("SELECT n.*, m.full_name, m.member_no FROM notifications n JOIN members m ON m.id=n.member_id WHERE $where ORDER BY n.id DESC LIMIT 25 OFFSET " . ($page - 1) * 25), 'total' => $total, 'pages' => $pages, 'page' => $page],
            'counts' => Database::pairs("SELECT status, COUNT(*) FROM notifications WHERE channel<>'in_app' GROUP BY status"),
        ]);
    }

    public function run(): void
    {
        $queued = array_sum(ReminderService::run(true));
        $sent = NotificationService::deliver();
        Audit::log('reminders.run', "Ran reminders by hand: $queued queued, {$sent['sent']} sent, {$sent['failed']} failed", 'notification');
        Session::flash($sent['failed'] ? 'error' : 'success', "$queued new, {$sent['sent']} sent outside the app, {$sent['failed']} failed.");
        Response::redirect('/reminders');
    }

    public function retry(): void
    {
        $count = Database::run("UPDATE notifications SET status='pending', attempts=0 WHERE status='failed'")->rowCount();
        Audit::log('reminders.retry', "Put $count failed messages back in the queue", 'notification');
        Session::flash('success', plural($count, 'message') . ' back in the queue.');
        Response::redirect('/reminders');
    }

    public function schedule(): void
    {
        $in = (new Validator())->text('reminder_time', 'Time', 5)->number('overdue_repeat_days', 'Repeat', 0, 60)->number('overdue_max_reminders', 'Maximum', 1, 60)->done();
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in['reminder_time'])) {
            throw new \App\Core\RuleException('Enter a time such as 07:00.', ['reminder_time' => 'Use HH:MM.']);
        }
        foreach (['remind_day_before', 'remind_expiry_day', 'remind_due_day', 'remind_overdue'] as $key) {
            $in[$key] = Request::bool($key) ? '1' : '0';
        }
        foreach ($in as $key => $value) {
            Settings::set($key, (string) $value);
        }
        Audit::log('settings.updated', 'Changed the reminder schedule', 'settings', null, null, $in);
        Session::flash('success', 'Reminder schedule saved.');
        Response::redirect('/reminders');
    }

    private function find(string $id): array
    {
        $template = Database::one('SELECT * FROM notification_templates WHERE id=?', [(int) $id]);
        if (!$template) {
            throw new HttpException(404, 'Template not found.');
        }
        return $template;
    }

    public function template(string $id): void
    {
        View::render('notifications/template', ['title' => 'Edit message', 't' => $this->find($id)]);
    }

    public function saveTemplate(string $id): void
    {
        $template = $this->find($id);
        $in = (new Validator())->text('subject', 'Subject', 150)->text('body', 'Message', 1000)->done();
        $channels = array_filter(array_keys(NotificationService::CHANNELS), static fn ($c) => Request::bool("channel_$c"));
        $data = $in + ['channels' => implode(',', $channels), 'enabled' => (int) Request::bool('enabled')];
        Database::update('notification_templates', $data + ['updated_at' => Clock::now()], 'id=?', [$template['id']]);
        [$old, $new] = Audit::diff($template, $data);
        Audit::log('template.updated', "Changed the message \"{$template['name']}\"", 'template', (int) $template['id'], $old, $new);
        Session::flash('success', 'Message saved.');
        Response::redirect('/reminders');
    }
}
