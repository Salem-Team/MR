<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\SidebarNavHttpVerifier;
use App\Support\SidebarNavRouteVerifier;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;

/**
 * تشغيل على السيرفر بعد النشر: تسجيل المسارات، أو — مع --http — تمرير كامل عبر الـ kernel (200 + غلاف Inertia).
 */
class VerifySidebarRoutesCommand extends Command
{
    protected $signature = 'sidebar:verify-routes
                            {--http : Full HTTP dispatch as authenticated user (200 + Inertia HTML shell)}
                            {--user= : User email (default: sidebar_nav_paths.verify_user_email / SIDEBAR_VERIFY_USER_EMAIL)}';

    protected $description = 'Verify sidebar GET URIs: route registration, or with --http full stack (Inertia page) as a user';

    public function handle(Router $router, Kernel $kernel): int
    {
        if ($this->option('http')) {
            return $this->verifyHttp($kernel);
        }

        $uris = config('sidebar_nav_paths.get_uris', []);

        if ($uris === []) {
            $this->error('config sidebar_nav_paths.get_uris is empty');

            return self::FAILURE;
        }

        $failures = SidebarNavRouteVerifier::unresolvedUris($router);

        if ($failures !== []) {
            foreach ($failures as $line) {
                $this->error($line);
            }
            $this->error('Sidebar route verification FAILED: '.count($failures).' URI(s) do not match any route.');

            return self::FAILURE;
        }

        $this->info('All '.count($uris).' sidebar GET URIs resolve to registered routes.');

        return self::SUCCESS;
    }

    private function verifyHttp(Kernel $kernel): int
    {
        $uris = config('sidebar_nav_paths.get_uris', []);
        if ($uris === []) {
            $this->error('config sidebar_nav_paths.get_uris is empty');

            return self::FAILURE;
        }

        $email = (string) ($this->option('user') ?: config('sidebar_nav_paths.verify_user_email'));
        if ($email === '') {
            $this->error('HTTP verification needs --user=email or SIDEBAR_VERIFY_USER_EMAIL in .env');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if ($user === null) {
            $this->error("No user found with email: {$email}");

            return self::FAILURE;
        }

        if (! $user->isSuperAdmin()) {
            $this->warn('User is not superadmin; some sidebar links may return 403 — use a superadmin for a full pass.');
        }

        $this->info('Full-stack sidebar check (HTTP 200 + Inertia shell) as '.$email.' — '.count($uris).' URIs…');

        $failures = SidebarNavHttpVerifier::failedFullStackResponses($kernel, $user);

        if ($failures !== []) {
            foreach ($failures as $line) {
                $this->error($line);
            }
            $this->error('Sidebar HTTP verification FAILED: '.count($failures).' URI(s).');

            return self::FAILURE;
        }

        $this->info('All '.count($uris).' sidebar URIs returned HTTP 200 with an Inertia page document.');

        return self::SUCCESS;
    }
}
