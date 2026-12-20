<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Outgoing mail (SMTP) settings kept on an Admin screen, so mail works without anyone editing server files.
 * When "enabled", they override the server's mail setting for the whole application. The password is stored encrypted and never shown again.
 */
class MailSettings
{
    private const KEYS = ['enabled', 'host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name'];

    public static function all(): array
    {
        $o = [];
        foreach (self::KEYS as $k) {
            $o[$k] = AppSetting::get('mail_smtp.'.$k);
        }

        return [
            'enabled' => $o['enabled'] === '1',
            'host' => (string) $o['host'],
            'port' => (int) ($o['port'] ?: 587),
            'encryption' => in_array($o['encryption'], ['tls', 'ssl', 'none'], true) ? $o['encryption'] : 'tls',
            'username' => (string) $o['username'],
            'has_password' => (string) $o['password'] !== '',
            'from_address' => (string) $o['from_address'],
            'from_name' => (string) $o['from_name'],
        ];
    }

    /** @param array<string, mixed> $d a blank password keeps the saved one */
    public static function save(array $d): void
    {
        foreach (['host', 'port', 'encryption', 'username', 'from_address', 'from_name'] as $k) {
            AppSetting::put('mail_smtp.'.$k, (string) ($d[$k] ?? ''));
        }
        AppSetting::put('mail_smtp.enabled', ! empty($d['enabled']) ? '1' : '0');
        if (isset($d['password']) && $d['password'] !== '') {
            AppSetting::put('mail_smtp.password', Crypt::encryptString($d['password']));
        }
        if (! empty($d['clear_password'])) {
            AppSetting::put('mail_smtp.password', '');
        }
        self::apply();
    }

    private static function password(): string
    {
        $v = (string) AppSetting::get('mail_smtp.password');
        if ($v === '') {
            return '';
        }
        try {
            return Crypt::decryptString($v);
        } catch (\Throwable) {
            return '';
        }
    }

    /** Make the saved settings the live mail settings for this request. Does nothing when they are switched off or incomplete. */
    public static function apply(): void
    {
        try {
            $s = self::all();
            if (! $s['enabled'] || $s['host'] === '') {
                return;
            }
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $s['host'],
                'mail.mailers.smtp.port' => $s['port'],
                'mail.mailers.smtp.scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp',
                'mail.mailers.smtp.username' => $s['username'] ?: null,
                'mail.mailers.smtp.password' => self::password() ?: null,
                'mail.mailers.smtp.timeout' => 20,
            ]);
            if ($s['from_address'] !== '') {
                config(['mail.from.address' => $s['from_address'], 'mail.from.name' => $s['from_name'] ?: config('mail.from.name')]);
            }
            app('mail.manager')->purge('smtp');
        } catch (\Throwable) {
            // Before the settings table exists (first install, migrations) there is nothing to apply.
        }
    }
}
