<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ActionLogService;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\UserSecurityActivityService;
use App\Services\UserSessionRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Offloads login side effects from the HTTP request so concurrent logins do not pile up
 * on the same PHP-FPM workers (audit, security row, optional in-app notification, geo lookup via security service).
 *
 * Unique per user + web session id: double-submit / rapid duplicate events enqueue once within the window.
 */
class ProcessSuccessfulLoginSideEffects implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var int Seconds a duplicate job for the same user+session is ignored (web login only). */
    public int $uniqueFor = 8;

    /**
     * Exponential backoff (seconds) under Redis/DB pressure — avoids thundering herd on workers.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function __construct(
        public int $userId,
        public ?string $ip,
        public string $userAgent,
        public string $sessionId,
    ) {}

    public function uniqueId(): string
    {
        return 'login-sidefx:'.$this->userId.':'.($this->sessionId !== '' ? $this->sessionId : 'nosession');
    }

    public function handle(): void
    {
        $user = User::query()->find($this->userId);
        if (! $user instanceof User) {
            return;
        }

        try {
            AuditService::logLogin($user, true);
        } catch (Throwable) {
            // never break job
        }

        try {
            UserSecurityActivityService::recordLoginWithContext(
                $user,
                $this->sessionId,
                $this->ip,
                $this->userAgent
            );
        } catch (Throwable) {
        }

        if ($this->sessionId !== '') {
            try {
                UserSessionRegistry::touchWebSession(
                    $user->id,
                    $this->sessionId,
                    $this->ip,
                    $this->userAgent
                );
                if (random_int(1, 100) <= 5) {
                    UserSessionRegistry::pruneExpired();
                }
            } catch (Throwable) {
            }
        }

        try {
            ActionLogService::securityFromContext(
                $user->id,
                'login',
                'success',
                ['email' => $user->email],
                $this->ip,
                $this->userAgent
            );
        } catch (Throwable) {
        }

        if (config('features.notify_user_on_login_success')
            && ! $user->isSuperAdmin()) {
            try {
                NotificationService::notify(
                    $user,
                    'info',
                    'تسجيل دخول ناجح',
                    'تم تسجيل الدخول إلى حسابك. إذا لم تكن أنت، غيّر كلمة المرور فوراً.',
                    null,
                    null,
                    [
                        'event' => 'login_success',
                        'ip' => $this->ip,
                    ],
                );
            } catch (Throwable) {
            }
        }
    }
}
