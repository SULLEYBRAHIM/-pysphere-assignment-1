<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Settings;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Talks to the outside world. Providers and credentials come from
 * Settings > Messaging. The "log" provider writes to storage/logs/messages.log
 * so everything can be tried without an account anywhere.
 */
final class MessageSender
{
    public const SMS = ['log' => 'Test log (no sending)', 'arkesel' => 'Arkesel (Ghana)', 'twilio' => 'Twilio', 'http' => 'Other HTTP gateway'];
    public const WHATSAPP = ['log' => 'Test log (no sending)', 'meta' => 'WhatsApp Cloud API (Meta)', 'twilio' => 'Twilio'];
    public const EMAIL = ['log' => 'Test log (no sending)', 'smtp' => 'SMTP server'];

    public static function send(string $channel, string $to, string $subject, string $body): void
    {
        if ($channel === 'sms') {
            self::sms($to, $body);
        } elseif ($channel === 'whatsapp') {
            self::whatsapp($to, $body);
        } elseif ($channel === 'email') {
            self::email($to, $subject, $body);
        } else {
            throw new \InvalidArgumentException("Unknown channel $channel");
        }
    }

    public static function sms(string $to, string $body): void
    {
        $sender = Settings::get('sms_sender');
        $secret = Settings::get('sms_secret');
        switch (Settings::get('sms_provider')) {
            case 'log':
                self::log('sms', $to, $body);
                return;
            case 'arkesel':
                $reply = self::post('https://sms.arkesel.com/api/v2/sms/send', ["api-key: $secret", 'Content-Type: application/json'],
                    json_encode(['sender' => $sender, 'message' => $body, 'recipients' => [ltrim($to, '+')]], JSON_UNESCAPED_UNICODE));
                if (($reply['status'] ?? '') !== 'success') {
                    throw new \RuntimeException('Arkesel: ' . ($reply['message'] ?? 'the message was not accepted'));
                }
                return;
            case 'twilio':
                self::twilio(Settings::get('sms_account'), $secret, $sender, $to, $body);
                return;
            case 'http':
                $url = Settings::get('sms_url');
                if (stripos($url, 'https://') !== 0) {
                    throw new \RuntimeException('The SMS gateway address must start with https://');
                }
                // Placeholders are JSON-escaped because they sit inside JSON strings.
                $escape = static fn (string $v) => substr((string) json_encode($v, JSON_UNESCAPED_UNICODE), 1, -1);
                self::post($url, [Settings::get('sms_auth_header') . ': ' . $secret, 'Content-Type: application/json'],
                    strtr(Settings::get('sms_body'), ['{to}' => $escape(ltrim($to, '+')), '{sender}' => $escape($sender), '{message}' => $escape($body)]));
                return;
        }
        throw new \RuntimeException('No SMS provider is configured.');
    }

    public static function whatsapp(string $to, string $body): void
    {
        $sender = Settings::get('whatsapp_sender');
        $secret = Settings::get('whatsapp_secret');
        switch (Settings::get('whatsapp_provider')) {
            case 'log':
                self::log('whatsapp', $to, $body);
                return;
            case 'twilio':
                self::twilio(Settings::get('whatsapp_account'), $secret, 'whatsapp:' . $sender, 'whatsapp:' . $to, $body);
                return;
            case 'meta':
                // Outside a 24-hour chat window WhatsApp only accepts an approved template.
                // The template needs one body variable, {{1}}, which receives the whole message.
                $template = Settings::get('whatsapp_template');
                $payload = ['messaging_product' => 'whatsapp', 'to' => ltrim($to, '+')] + ($template === ''
                    ? ['type' => 'text', 'text' => ['body' => $body]]
                    : ['type' => 'template', 'template' => ['name' => $template, 'language' => ['code' => 'en'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $body]]]]]]);
                self::post('https://graph.facebook.com/v21.0/' . rawurlencode($sender) . '/messages', ["Authorization: Bearer $secret", 'Content-Type: application/json'], json_encode($payload, JSON_UNESCAPED_UNICODE));
                return;
        }
        throw new \RuntimeException('No WhatsApp provider is configured.');
    }

    public static function email(string $to, string $subject, string $body): void
    {
        if (Settings::get('email_provider') === 'log') {
            self::log('email', $to, "$subject\n$body");
            return;
        }
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = Settings::get('email_host');
        $mail->Port = Settings::int('email_port', 587);
        $mail->SMTPSecure = Settings::get('email_encryption') === 'none' ? '' : Settings::get('email_encryption');
        $mail->SMTPAutoTLS = Settings::get('email_encryption') !== 'none';
        $mail->SMTPAuth = Settings::get('email_username') !== '';
        $mail->Username = Settings::get('email_username');
        $mail->Password = Settings::get('email_password');
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(Settings::get('email_from'), Settings::get('email_from_name'));
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto"><div style="background:#0A2A4F;color:#fff;padding:16px 20px;font-weight:bold">' . e(Settings::get('org_name'))
            . '</div><div style="padding:20px;border:1px solid #D7E3EE;line-height:1.6">' . nl2br(e($body)) . '</div></div>';
        $mail->AltBody = $body;
        $mail->send();
    }

    private static function twilio(string $account, string $secret, string $from, string $to, string $body): void
    {
        if ($account === '') {
            throw new \RuntimeException('Enter the Twilio Account SID in Settings.');
        }
        self::post('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($account) . '/Messages.json',
            ['Content-Type: application/x-www-form-urlencoded', 'Authorization: Basic ' . base64_encode("$account:$secret")],
            http_build_query(['From' => $from, 'To' => $to, 'Body' => $body]));
    }

    /** POSTs and returns the decoded reply. Throws on any non-2xx answer. */
    private static function post(string $url, array $headers, string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Turn on the curl extension in php.ini to send messages.');
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
        ]);
        $reply = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($reply === false) {
            throw new \RuntimeException("Connection failed: $error");
        }
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException("Provider answered $status: " . mb_substr(strip_tags(mb_scrub($reply)), 0, 150));
        }
        return (array) json_decode($reply, true);
    }

    private static function log(string $channel, string $to, string $body): void
    {
        file_put_contents(BASE_PATH . '/storage/logs/messages.log', sprintf("[%s] %s to %s\n%s\n\n", Clock::now(), strtoupper($channel), $to, $body), FILE_APPEND | LOCK_EX);
    }
}
