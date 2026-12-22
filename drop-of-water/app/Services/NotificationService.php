<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Core\Settings;

/**
 * Builds messages from templates and puts them in the queue. In-app messages
 * are delivered at once; SMS, WhatsApp and e-mail wait for the scheduled task,
 * so recording a payment never hangs on a slow provider.
 */
final class NotificationService
{
    public const CHANNELS = ['in_app' => 'In-app', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Email'];

    /**
     * Queues one event for a member on every enabled channel.
     * $dedupe plus the channel is unique in the database: asking twice is harmless.
     *
     * @param array<string,string> $values placeholders beyond the standard ones
     * @return int messages queued now
     */
    public static function member(int $memberId, string $event, array $values, string $dedupe, ?string $link = null): int
    {
        $template = Database::one('SELECT * FROM notification_templates WHERE event_key=? AND enabled=1', [$event]);
        if (!$template) {
            return 0;
        }
        $member = Database::one('SELECT m.*, a.balance, a.covered_until, a.next_payment_date FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.id=?', [$memberId]);
        $values += [
            'first_name' => first_name($member['full_name']), 'full_name' => $member['full_name'], 'member_no' => $member['member_no'],
            'organization' => Settings::get('org_name'), 'balance' => Money::format(Money::minor($member['balance'])),
            'expiry_date' => fdate($member['covered_until'], 'j F Y'), 'next_payment_date' => fdate($member['next_payment_date'], 'j F Y'),
        ];
        $subject = self::fill($template['subject'], $values);
        $body = self::fill($template['body'], $values);
        $queued = 0;
        foreach (explode(',', $template['channels']) as $channel) {
            $recipient = ['in_app' => 'app', 'sms' => $member['phone'], 'whatsapp' => $member['phone'], 'email' => $member['email']][$channel] ?? null;
            if ($recipient === null || $recipient === '' || ($channel !== 'in_app' && !Settings::on($channel . '_enabled'))) {
                continue;
            }
            $queued += self::insert(['member_id' => $memberId, 'event_key' => $event, 'channel' => $channel, 'recipient' => $recipient, 'subject' => $subject, 'body' => $body, 'link' => $link, 'dedupe_key' => "$dedupe:$channel"]);
        }
        return $queued;
    }

    /** In-app alert for every active staff member holding $permission. */
    public static function alertStaff(string $permission, string $event, string $subject, string $body, string $link, string $dedupe): void
    {
        $users = Database::column("SELECT DISTINCT u.id FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
            WHERE u.status='active' AND r.slug<>'member' AND (r.slug='super_admin' OR p.slug=?)", [$permission]);
        foreach ($users as $id) {
            self::insert(['user_id' => $id, 'event_key' => $event, 'channel' => 'in_app', 'recipient' => 'app', 'subject' => $subject, 'body' => $body, 'link' => $link, 'dedupe_key' => "$dedupe:u$id"]);
        }
    }

    private static function insert(array $row): int
    {
        $now = Clock::now();
        $inApp = $row['channel'] === 'in_app';
        $row += ['status' => $inApp ? 'sent' : 'pending', 'sent_at' => $inApp ? $now : null, 'created_at' => $now];
        // INSERT IGNORE would also hide bad data, so only a duplicate key is tolerated.
        try {
            Database::insert('notifications', $row);
            return 1;
        } catch (\PDOException $error) {
            if (Database::isDuplicate($error)) {
                return 0;
            }
            throw $error;
        }
    }

    public static function fill(string $text, array $values): string
    {
        $map = [];
        foreach ($values as $key => $value) {
            $map['{' . $key . '}'] = (string) $value;
        }
        return strtr($text, $map);
    }

    /** The bell menu: staff see their alerts, members their own messages. */
    public static function inbox(array $user, int $limit = 8): array
    {
        [$column, $id] = $user['role'] === 'member' ? ['member_id', $user['member_id']] : ['user_id', $user['id']];
        return [
            'items'  => Database::all("SELECT * FROM notifications WHERE $column=? AND channel='in_app' ORDER BY id DESC LIMIT $limit", [$id]),
            'unread' => (int) Database::value("SELECT COUNT(*) FROM notifications WHERE $column=? AND channel='in_app' AND read_at IS NULL", [$id]),
        ];
    }

    public static function markRead(array $user, int $id = 0): void
    {
        [$column, $owner] = $user['role'] === 'member' ? ['member_id', $user['member_id']] : ['user_id', $user['id']];
        Database::run("UPDATE notifications SET read_at=? WHERE $column=? AND channel='in_app' AND read_at IS NULL" . ($id ? ' AND id=?' : ''), $id ? [Clock::now(), $owner, $id] : [Clock::now(), $owner]);
    }

    /**
     * Sends queued external messages. Each row is claimed before sending, so
     * two overlapping runs cannot send the same message twice.
     *
     * @return array{sent:int,failed:int}
     */
    public static function deliver(int $limit = 100): array
    {
        $count = ['sent' => 0, 'failed' => 0];
        // A run that died mid-send leaves rows as 'sending'. Mark them failed: resending could duplicate.
        Database::run("UPDATE notifications SET status='failed', last_error='Interrupted while sending; delivery unknown' WHERE status='sending' AND sent_at<?", [Clock::shift('-30 minutes')]);
        $rows = Database::all("SELECT * FROM notifications WHERE status='pending' AND channel<>'in_app' ORDER BY id LIMIT $limit");
        foreach ($rows as $row) {
            if (Database::run("UPDATE notifications SET status='sending', attempts=attempts+1, sent_at=? WHERE id=? AND status='pending'", [Clock::now(), $row['id']])->rowCount() !== 1) {
                continue;
            }
            try {
                MessageSender::send($row['channel'], $row['recipient'], $row['subject'], $row['body']);
                Database::update('notifications', ['status' => 'sent', 'sent_at' => Clock::now(), 'last_error' => null], 'id=?', [$row['id']]);
                $count['sent']++;
            } catch (\Throwable $error) {
                // Up to three tries, one per scheduled run.
                Database::update('notifications', ['status' => $row['attempts'] + 1 >= 3 ? 'failed' : 'pending', 'last_error' => mb_substr($error->getMessage(), 0, 255)], 'id=?', [$row['id']]);
                $count['failed']++;
            }
        }
        return $count;
    }
}
