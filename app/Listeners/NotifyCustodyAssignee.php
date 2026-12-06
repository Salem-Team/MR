<?php

namespace App\Listeners;

use App\Enums\NotificationPriority;
use App\Events\CustodyApproved;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Custody;
use App\Models\User;
use App\Notifications\SystemNotification;

/**
 * إشعار صاحب العهدة عند الإسناد والاعتماد دون الاعتماد على صلاحية finance.custodies.view.
 */
class NotifyCustodyAssignee
{
    public function handle(CustodyApproved $event): void
    {
        self::activated($event->custody);
    }

    public static function pendingAssignment(Custody $custody): void
    {
        $user = self::assigneeUser($custody);
        if (! $user) {
            return;
        }

        $code = (string) ($custody->code ?? $custody->id);
        $user->notify(new SystemNotification(
            'info',
            'عهدة جديدة باسمك',
            'سُجّلت لك عهدة رقم '.$code.' بمبلغ '.number_format((float) $custody->amount, 2).' ج.م. وتنتظر اعتماد الأدمن. ستتلقى إشعاراً عند التفعيل.',
            route('custodies.show', $custody),
            'عرض العهدة',
            ['custody_id' => $custody->id],
            NotificationPriority::NORMAL->value,
            'tabler-wallet',
        ));

        HandleInertiaRequests::forgetAuthUserCache((int) $user->id);
    }

    public static function activated(Custody $custody): void
    {
        $user = self::assigneeUser($custody);
        if (! $user) {
            return;
        }

        $code = (string) ($custody->code ?? $custody->id);
        $user->notify(new SystemNotification(
            'success',
            'تم اعتماد عهدتك',
            'يمكنك الآن تسجيل الرسوم والأتعاب/المصروفات وإرفاق المستندات (فواتير، صور، PDF) للعهدة '.$code.'.',
            route('custodies.show', $custody),
            'فتح العهدة',
            ['custody_id' => $custody->id],
            NotificationPriority::HIGH->value,
            'tabler-circle-check',
        ));

        HandleInertiaRequests::forgetAuthUserCache((int) $user->id);
    }

    public static function reassigned(Custody $custody, int $previousEmployeeId): void
    {
        if ($previousEmployeeId > 0) {
            HandleInertiaRequests::forgetAuthUserCache($previousEmployeeId);
        }

        $user = self::assigneeUser($custody);
        if (! $user) {
            return;
        }

        $code = (string) ($custody->code ?? $custody->id);
        $user->notify(new SystemNotification(
            'info',
            'تعيينك على عهدة',
            'تم تعيينك كصاحب عهدة '.$code.'. يمكنك متابعة السجل من صفحة العهدة.',
            route('custodies.show', $custody),
            'عرض العهدة',
            ['custody_id' => $custody->id],
            NotificationPriority::NORMAL->value,
            'tabler-user-plus',
        ));

        HandleInertiaRequests::forgetAuthUserCache((int) $user->id);
    }

    private static function assigneeUser(Custody $custody): ?User
    {
        $id = (int) ($custody->employee_id ?? 0);
        if ($id <= 0) {
            return null;
        }

        return User::query()->whereKey($id)->first();
    }
}
