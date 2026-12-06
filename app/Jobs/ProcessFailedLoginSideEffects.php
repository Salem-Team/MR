<?php

namespace App\Jobs;

use App\Services\AuditService;
use App\Services\UserSecurityActivityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Failed-login audit + security row off the hot POST /login path (geo lookup can block workers).
 */
class ProcessFailedLoginSideEffects implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var int Seconds duplicate burst events are dropped for same login fingerprint. */
    public int $uniqueFor = 5;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function __construct(
        public ?string $email,
        public ?string $ip,
        public string $userAgent,
    ) {}

    public function uniqueId(): string
    {
        return 'failed-login:'.sha1(
            strtolower(trim((string) ($this->email ?? ''))).'|'
            .strtolower(trim((string) ($this->ip ?? ''))).'|'
            .substr((string) $this->userAgent, 0, 160)
        );
    }

    public function handle(): void
    {
        try {
            Log::channel('security')->info('security', [
                'timestamp' => now()->toIso8601String(),
                'user_id' => null,
                'action' => 'login_failed',
                'module' => 'security',
                'status' => 'failure',
                'ip_address' => $this->ip,
                'user_agent' => $this->userAgent,
                'extra' => ['email' => $this->email],
            ]);
        } catch (Throwable) {
        }

        try {
            AuditService::logFailedLoginAttempt($this->email);
        } catch (Throwable) {
        }

        try {
            UserSecurityActivityService::recordLoginFailedWithContext(
                $this->email,
                $this->ip,
                $this->userAgent
            );
        } catch (Throwable) {
        }
    }
}
