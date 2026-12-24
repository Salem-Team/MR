<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Mail\SecurityAdaptiveRiskMail;
use App\Models\User;
use App\Services\Security\Adaptive\RiskAssessment;
use App\Services\Security\Adaptive\RiskBand;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

final class SecurityAlertDispatcher
{
    public static function dispatchIfConfigured(User $user, RiskAssessment $assessment, string $context): void
    {
        if (! (bool) config('security_adaptive.enabled', false)) {
            return;
        }

        $high = $assessment->band === RiskBand::High;
        $medium = $assessment->band === RiskBand::Medium;
        $alertMedium = (bool) config('security_adaptive.alert_on_medium', false);

        $interesting = $high || ($medium && $alertMedium);
        if (! $interesting) {
            return;
        }

        $mailAlerts = (bool) config('security_adaptive.alert_email_enabled', false);
        $sendForHigh = $high && ($mailAlerts || (bool) config('security_adaptive.notify_user_on_high', false));
        $sendForMedium = $medium && $mailAlerts && $alertMedium;

        if (($sendForHigh || $sendForMedium) && str_contains((string) $user->email, '@')) {
            try {
                Mail::to($user->email)->send(new SecurityAdaptiveRiskMail($user, $assessment, $context));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $url = config('security_adaptive.alert_webhook_url');
        if ((bool) config('security_adaptive.alert_webhook_enabled', false) && is_string($url) && $url !== '' && $interesting) {
            try {
                Http::timeout(3)->asJson()->post($url, [
                    'event' => 'security_adaptive_risk',
                    'context' => $context,
                    'user_id' => $user->id,
                    'risk' => $assessment->toArray(),
                    'timestamp' => now()->toIso8601String(),
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
