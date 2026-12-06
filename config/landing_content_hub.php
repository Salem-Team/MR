<?php

declare(strict_types=1);

/**
 * صلاحيات «أيّها يكفي» لفتح مركز محتوى الموقع (/landing/content).
 * يُستخدم في Gate::define('landing.content.hub') — يُزامن مع permissionsAny في السايدبار (resources/js).
 *
 * @var list<string>
 */
return [
    'access_slugs' => [
        'landing.content.view',
        'site.contact_infos.view',
        'site.services.view',
        'site.resource_articles.view',
        'site.blog_settings.edit',
        'site.article_leads.view',
        'landing.contacts.view',
        'landing.trusted.view',
        'landing.stats.view',
        'landing.about.view',
        'landing.footer.view',
    ],
];
