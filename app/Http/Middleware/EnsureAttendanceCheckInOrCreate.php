<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسمح بتسجيل الحضور/الانصراف لمن لديه checkin أو create (الميدلوير can:create كان يستبعد موظف checkin فقط).
 */
class EnsureAttendanceCheckInOrCreate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }
        if (method_exists($user, 'hasPermission')
            && ($user->hasPermission('hr.attendance.create') || $user->hasPermission('hr.attendance.checkin'))) {
            return $next($request);
        }

        abort(403, 'ليس لديك صلاحية تسجيل الحضور أو الانصراف.');
    }
}
