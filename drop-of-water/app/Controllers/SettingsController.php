<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Validator;
use App\Core\View;
use App\Services\Audit;
use App\Services\MemberService;
use App\Services\MessageSender;
use App\Services\PlanService;

final class SettingsController
{
    public const SECTIONS = ['organization' => 'Organization', 'contributions' => 'Contributions', 'withdrawals' => 'Withdrawals', 'receipts' => 'Receipts', 'messaging' => 'SMS, WhatsApp and email', 'system' => 'System'];

    /** Keys whose values never appear in the audit log or on the page. */
    private const SECRETS = ['sms_secret', 'whatsapp_secret', 'email_password'];

    public function index(): void
    {
        $tab = Request::str('tab', 'organization');
        View::render('settings/index', [
            'title' => 'Settings', 'tab' => isset(self::SECTIONS[$tab]) ? $tab : 'organization', 'plan' => PlanService::defaultPlan(),
            'policy' => Database::one('SELECT * FROM contribution_policies WHERE effective_from<=? ORDER BY effective_from DESC, id DESC LIMIT 1', [Clock::today()]),
            'next_policy' => Database::one('SELECT * FROM contribution_policies WHERE effective_from>? ORDER BY effective_from LIMIT 1', [Clock::today()]),
            'holidays' => Database::all('SELECT * FROM public_holidays WHERE holiday_date>=? ORDER BY holiday_date', [Clock::today()]),
        ]);
    }

    public function save(string $section): void
    {
        if (!isset(self::SECTIONS[$section])) {
            throw new HttpException(404);
        }
        $v = new Validator();
        $toggles = [];
        switch ($section) {
            case 'organization':
                $v->text('org_name', 'Organization name', 80)->text('org_motto', 'Motto', 120, false)->phone('org_phone', 'Phone number', false)->email('org_email')->text('org_address', 'Address', 200, false)
                    ->text('currency_symbol', 'Currency symbol', 5)->text('currency_code', 'Currency code', 3, true, 3)->choice('timezone', 'a timezone', \DateTimeZone::listIdentifiers());
                break;
            case 'contributions':
                $v->choice('approval_mode', 'an approval rule', ['none', 'non_cash', 'all']);
                $toggles = ['member_portal_auto'];
                break;
            case 'withdrawals':
                $v->money('wd_min_amount', 'Smallest withdrawal', 0)->money('wd_min_balance', 'Balance to keep', 0)->money('wd_fee_flat', 'Flat fee', 0)->money('wd_fee_percent', 'Percentage fee', 0, true, 5000)
                    ->number('wd_min_membership_days', 'Waiting period', 0, 3650)->number('wd_min_days_between', 'Days between withdrawals', 0, 365);
                $toggles = ['wd_allow_full', 'wd_allow_self_approval'];
                break;
            case 'receipts':
                $v->text('receipt_prefix', 'Prefix', 8)->choice('receipt_size', 'a size', ['a5', '80mm'])->text('receipt_footer', 'Footer', 200, false);
                if (!preg_match('/^[A-Za-z0-9]{1,8}$/', Request::str('receipt_prefix'))) {
                    $v->fail('receipt_prefix', 'Use letters and numbers only.');
                }
                $toggles = ['receipt_show_balance'];
                break;
            case 'messaging':
                $v->choice('sms_provider', 'an SMS provider', array_keys(MessageSender::SMS))->text('sms_sender', 'Sender ID', 30, false)->text('sms_account', 'Account SID', 80, false)->text('sms_url', 'Gateway address', 250, false)->text('sms_auth_header', 'Header name', 40, false)->text('sms_body', 'Request body', 500, false)->text('sms_secret', 'API key', 500, false)
                    ->choice('whatsapp_provider', 'a WhatsApp provider', array_keys(MessageSender::WHATSAPP))->text('whatsapp_sender', 'Sender', 40, false)->text('whatsapp_account', 'Account SID', 80, false)->text('whatsapp_template', 'Template', 80, false)->text('whatsapp_secret', 'Access token', 500, false)
                    ->choice('email_provider', 'an email provider', array_keys(MessageSender::EMAIL))->text('email_host', 'Server', 150, false)->number('email_port', 'Port', 1, 65535)->choice('email_encryption', 'an encryption', ['tls', 'ssl', 'none'])->text('email_username', 'Username', 150, false)->email('email_from', 'From address')->text('email_from_name', 'From name', 80, false)->text('email_password', 'Password', 500, false);
                if (Request::str('sms_provider') === 'http') {
                    if (stripos(Request::str('sms_url'), 'https://') !== 0) {
                        $v->fail('sms_url', 'The address must start with https://');
                    }
                    if (!preg_match('/^[A-Za-z0-9\-]+$/', Request::str('sms_auth_header'))) {
                        $v->fail('sms_auth_header', 'Use letters, numbers and dashes only.');
                    }
                    if (json_decode(Request::str('sms_body')) === null) {
                        $v->fail('sms_body', 'This must be valid JSON.');
                    }
                }
                $toggles = ['sms_enabled', 'whatsapp_enabled', 'email_enabled'];
                break;
            case 'system':
                $v->number('session_timeout', 'Automatic sign-out', 5, 240)->text('app_url', 'System address', 150)->text('backup_time', 'Backup time', 5)->number('backup_keep', 'Backups to keep', 1, 365);
                if (!preg_match('#^https?://[^\s/]+#', Request::str('app_url'))) {
                    $v->fail('app_url', 'Start with http:// or https://');
                }
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', Request::str('backup_time'))) {
                    $v->fail('backup_time', 'Use HH:MM.');
                }
                $toggles = ['backup_auto'];
                break;
        }
        $in = $v->done();
        $moneyKeys = ['wd_min_amount', 'wd_min_balance', 'wd_fee_flat', 'wd_fee_percent'];
        $before = $after = [];
        foreach ($in as $key => $value) {
            $value = in_array($key, $moneyKeys, true) ? Money::decimal((int) $value) : (string) $value;
            $secret = in_array($key, self::SECRETS, true);
            if ($secret && $value === '') {
                continue; // blank keeps the saved credential
            }
            if (Settings::get($key) !== $value) {
                $before[$key] = $secret ? '(hidden)' : Settings::get($key);
                $after[$key] = $secret ? '(changed)' : $value;
                Settings::set($key, $value, $secret);
            }
        }
        foreach ($toggles as $key) {
            $value = Request::bool($key) ? '1' : '0';
            if (Settings::get($key) !== $value) {
                $before[$key] = Settings::get($key);
                $after[$key] = $value;
                Settings::set($key, $value);
            }
        }
        if ($section === 'organization' && ($logo = MemberService::upload('logo'))) {
            Settings::set('org_logo', MemberService::savePhoto($logo));
            $after['org_logo'] = 'replaced';
        }
        if ($after) {
            Audit::log('settings.updated', 'Changed settings: ' . self::SECTIONS[$section], 'settings', null, $before, $after);
        }
        Session::flash('success', $after ? 'Settings saved.' : 'Nothing changed.');
        Response::redirect("/settings?tab=$section");
    }

    public function days(): void
    {
        $in = (new Validator())->date('policy_from', 'Start date', Clock::today())->done();
        PlanService::changePolicy(Request::ints('days'), Request::bool('count_holidays'), $in['policy_from']);
        Session::flash('success', 'Contribution days change from ' . fdate($in['policy_from']) . '.');
        Response::redirect('/settings?tab=contributions');
    }

    public function addHoliday(): void
    {
        $in = (new Validator())->date('holiday_date', 'Date')->text('holiday_name', 'Holiday', 100)->done();
        PlanService::addHoliday($in['holiday_date'], $in['holiday_name']);
        Session::flash('success', 'Holiday added.');
        Response::redirect('/settings?tab=contributions');
    }

    public function removeHoliday(string $id): void
    {
        PlanService::removeHoliday((int) $id);
        Session::flash('success', 'Holiday removed.');
        Response::redirect('/settings?tab=contributions');
    }

    /** Sends one real message with the saved settings. */
    public function test(): void
    {
        $channel = (new Validator())->choice('channel', 'a channel', ['sms', 'whatsapp', 'email'])->done()['channel'];
        $v = new Validator();
        $to = $channel === 'email' ? $v->email('to', 'Address', true)->done()['to'] : $v->phone('to', 'Phone number')->done()['to'];
        try {
            MessageSender::send($channel, $to, 'Test message', 'Test message from ' . Settings::get('org_name') . '. Your message settings work.');
        } catch (\Throwable $error) {
            throw new RuleException('Not sent. ' . mb_substr($error->getMessage(), 0, 200));
        }
        Audit::log('settings.test_message', "Sent a test $channel message", 'settings');
        Session::flash('success', Settings::get($channel . '_provider') === 'log' ? 'Written to storage/logs/messages.log (test provider).' : "The provider accepted the message to $to.");
        Response::redirect('/settings?tab=messaging');
    }

    public function logo(): void
    {
        $path = BASE_PATH . '/storage/uploads/' . basename(Settings::get('org_logo'));
        if (Settings::get('org_logo') === '' || !is_file($path)) {
            $path = BASE_PATH . '/public/assets/img/logo.png';
        }
        MemberController::image($path);
    }
}
