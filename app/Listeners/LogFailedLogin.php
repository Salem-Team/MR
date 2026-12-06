<?php

namespace App\Listeners;

use App\Jobs\ProcessFailedLoginSideEffects;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogFailedLogin
{
    public function handle(Failed $event): void
    {
        try {
            $email = $event->credentials['email'] ?? null;
            /** @var Request $request */
            $request = request();

            // Do not block failed-login responses on sync queue.
            ProcessFailedLoginSideEffects::dispatchAfterResponse(
                $email !== null ? (string) $email : null,
                $request->ip(),
                (string) ($request->userAgent() ?? ''),
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to enqueue failed-login side effects', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);
        }
    }
}
