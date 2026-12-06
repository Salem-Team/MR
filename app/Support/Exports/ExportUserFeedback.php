<?php

declare(strict_types=1);

namespace App\Support\Exports;

use App\Enums\NotificationPriority;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * إشعار مستخدم + فلاش Inertia عند فشل تصدير متزامن (لا بيانات، صيغة غير صالحة، إلخ).
 */
final class ExportUserFeedback
{
    /**
     * @return array<string, string>
     */
    public static function failedMeta(): array
    {
        return [
            'category' => 'export',
            'event' => 'export_failed',
            'preference_key' => 'export_failed',
        ];
    }

    public static function redirectBackWithExportFailure(Request $request, string $message, string $title = 'فشل التصدير'): RedirectResponse
    {
        $user = $request->user();
        if ($user instanceof User) {
            NotificationService::error(
                $user,
                $title,
                $message,
                null,
                null,
                NotificationPriority::HIGH->value,
                self::failedMeta(),
            );
        }

        return redirect()->back()
            ->with('error', $message)
            ->with('export_feedback', true)
            ->with('export_dialog_title', $title);
    }
}
