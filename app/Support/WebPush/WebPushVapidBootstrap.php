<?php

namespace App\Support\WebPush;

use Illuminate\Support\Facades\File;

/**
 * يحمّل مفاتيح VAPID من ملف تخزين عندما تكون متغيرات .env فارغة — مناسب للنشر دون لصق مفاتيح طويلة في البيئة.
 */
final class WebPushVapidBootstrap
{
    public static function storagePath(): string
    {
        return storage_path('app/private/webpush_vapid.json');
    }

    /**
     * يُستدعى مبكراً في AppServiceProvider::boot() بعد تحميل الإعدادات.
     */
    public static function mergeStorageKeysIfEnvEmpty(): void
    {
        $public = config('webpush.vapid.public_key');
        if (is_string($public) && trim($public) !== '') {
            return;
        }

        $path = self::storagePath();
        if (! is_readable($path)) {
            return;
        }

        try {
            $raw = File::get($path);
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return;
        }

        if (! is_array($data)) {
            return;
        }

        $pub = isset($data['public_key']) ? trim((string) $data['public_key']) : '';
        $priv = isset($data['private_key']) ? trim((string) $data['private_key']) : '';
        $sub = isset($data['subject']) ? trim((string) $data['subject']) : '';

        if ($pub === '' || $priv === '') {
            return;
        }

        if ($sub === '' || (! str_starts_with($sub, 'mailto:') && ! str_starts_with($sub, 'https://'))) {
            $sub = self::defaultSubject();
        }

        config([
            'webpush.vapid.public_key' => $pub,
            'webpush.vapid.private_key' => $priv,
            'webpush.vapid.subject' => $sub,
        ]);
    }

    public static function defaultSubject(): string
    {
        $e = env('VAPID_SUBJECT');
        if (is_string($e) && trim($e) !== '') {
            $e = trim($e);
            if (str_starts_with($e, 'mailto:') || str_starts_with($e, 'https://')) {
                return $e;
            }

            return 'mailto:'.$e;
        }

        $mail = config('mail.from.address', 'hello@example.com');
        if (is_string($mail) && $mail !== '' && $mail !== 'hello@example.com') {
            return 'mailto:'.$mail;
        }

        $host = parse_url((string) config('app.url', 'https://localhost'), PHP_URL_HOST);

        return 'mailto:webpush@'.($host ?: 'localhost');
    }
}
