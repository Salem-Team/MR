<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * يضمن وجود روابط التخزين المعلنة في config('filesystems.links') — أهمها public/storage.
 *
 * لماذا أمر مستقل بدل storage:link؟
 *  1) idempotent: يمرّ بسلام إن كان الرابط موجوداً وصحيحاً، فيصلح لكل نشرة دون شروط.
 *  2) يصلح الرابط المعطوب أو المتجه لمسار إصدار قديم بدل تجاهله (storage:link يرفض ويخرج بخطأ).
 *  3) يربط بالمسار الحقيقي (realpath) لا بمسار الإصدار: في النشر الذرّي يكون
 *     ‎<release>/storage‎ رابطاً إلى ‎shared/storage‎، والربط بالمسار الحقيقي يبقى صالحاً
 *     بعد أي إصدار ويظهر داخل حاويات nginx التي تُركّب مسار shared.
 *  4) ‎--check‎ للتحقق في فحوص ما بعد النشر بلا أي تعديل.
 */
class EnsureStorageLinkCommand extends Command
{
    protected $signature = 'storage:ensure-link {--check : فحص فقط بلا إنشاء أو إصلاح}';

    protected $description = 'ضمان وجود روابط التخزين العامة (public/storage) وصلاحيتها';

    public function handle(): int
    {
        /** @var array<string, string> $links */
        $links = (array) config('filesystems.links', []);

        if ($links === []) {
            $this->warn('لا توجد روابط معلنة في config/filesystems.php.');

            return self::SUCCESS;
        }

        $checkOnly = (bool) $this->option('check');
        $failed = false;

        foreach ($links as $link => $target) {
            if (! $this->handleLink((string) $link, (string) $target, $checkOnly)) {
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function handleLink(string $link, string $target, bool $checkOnly): bool
    {
        if (! is_dir($target)) {
            if ($checkOnly) {
                $this->error("مجلد الهدف غير موجود: {$target}");

                return false;
            }

            if (! @mkdir($target, 0775, true) && ! is_dir($target)) {
                $this->error("تعذّر إنشاء مجلد الهدف: {$target}");

                return false;
            }

            $this->line("  ✓ أُنشئ مجلد الهدف: {$target}");
        }

        $resolvedTarget = realpath($target) ?: $target;

        if (is_link($link)) {
            $current = readlink($link);
            $currentResolved = ($current !== false && $current !== '') ? (realpath($current) ?: $current) : '';

            if ($currentResolved === $resolvedTarget) {
                $this->line("  ✓ {$link} → {$resolvedTarget}");

                return true;
            }

            if ($checkOnly) {
                $this->error("الرابط يشير لمسار خاطئ أو معطوب: {$link} → ".($current ?: 'غير معروف'));

                return false;
            }

            @unlink($link);
        } elseif (is_dir($link)) {
            // مجلد حقيقي (قد يحتوي ملفات مستخدمين) — لا نحذفه أبداً، نكتفي بالتحذير.
            $this->warn("  ! {$link} مجلد حقيقي وليس رابطاً — تحقق منه يدوياً.");

            return true;
        } elseif (file_exists($link)) {
            if ($checkOnly) {
                $this->error("مسار الرابط مشغول بملف: {$link}");

                return false;
            }

            @unlink($link);
        }

        if ($checkOnly) {
            $this->error("الرابط مفقود: {$link} (نفّذ php artisan storage:ensure-link)");

            return false;
        }

        if (! @symlink($resolvedTarget, $link)) {
            $this->error("تعذّر إنشاء الرابط: {$link} → {$resolvedTarget}");

            return false;
        }

        $this->info("  ✓ أُنشئ الرابط: {$link} → {$resolvedTarget}");

        return true;
    }
}
