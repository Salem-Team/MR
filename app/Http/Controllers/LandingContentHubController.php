<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * لوحة توجيه لإدارة كل ما يظهر على الصفحة الرئيسية للموقع العام — كل رابط يحميه Gate الخاص به.
 */
class LandingContentHubController extends Controller
{
    public function index(): Response
    {
        $this->authorize('landing.content.hub');

        return Inertia::render('LandingContent/Index', [
            'accessSlugs' => config('landing_content_hub.access_slugs', []),
        ]);
    }
}
