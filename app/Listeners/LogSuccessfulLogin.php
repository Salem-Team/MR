<?php

namespace App\Listeners;

use App\Jobs\ProcessSuccessfulLoginSideEffects;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogSuccessfulLogin
{
    public function handle(Login $event): void
    {
        try {
            $user = $event->user;
            if (! $user instanceof User) {
                return;
            }

            /** @var Request $request */
            $request = request();
            $sessionId = $request->hasSession() ? (string) $request->session()->getId() : '';

            // Do not block POST /login even when QUEUE_CONNECTION=sync.
            ProcessSuccessfulLoginSideEffects::dispatchAfterResponse(
                $user->id,
                $request->ip(),
                (string) ($request->userAgent() ?? ''),
                $sessionId,
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to enqueue successful-login side effects', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);
        }
    }
}
