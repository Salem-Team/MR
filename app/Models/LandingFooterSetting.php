<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class LandingFooterSetting extends Model
{
    protected $table = 'landing_footer_settings';

    protected $fillable = [
        'map_enabled',
        'map_height_px',
        'map_embed_url',
        'map_external_url',
        'footer_tagline',
        'footer_intro',
        'heading_about',
        'heading_services',
        'heading_quick_links',
        'heading_contact',
        'show_vendor_credit',
    ];

    protected function casts(): array
    {
        return [
            'map_enabled' => 'boolean',
            'map_height_px' => 'integer',
            'show_vendor_credit' => 'boolean',
        ];
    }

    /** Single row for admin + public site (id = 1). */
    public static function instance(): self
    {
        return static::firstOrCreate(
            ['id' => 1],
            [
                'map_enabled' => true,
                'map_height_px' => 360,
                'map_embed_url' => null,
                'map_external_url' => null,
                'footer_tagline' => null,
                'footer_intro' => null,
                'heading_about' => null,
                'heading_services' => null,
                'heading_quick_links' => null,
                'heading_contact' => null,
                'show_vendor_credit' => true,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function publicPayload(): array
    {
        if (! Schema::hasTable('landing_footer_settings')) {
            return self::defaultPublicPayload();
        }
        $row = static::query()->find(1);
        if ($row === null) {
            return self::defaultPublicPayload();
        }

        return [
            'map_enabled' => (bool) $row->map_enabled,
            'map_height_px' => max(200, min(900, (int) $row->map_height_px)),
            'map_embed_url' => $row->map_embed_url,
            'map_external_url' => $row->map_external_url,
            'footer_tagline' => $row->footer_tagline,
            'footer_intro' => $row->footer_intro,
            'heading_about' => $row->heading_about,
            'heading_services' => $row->heading_services,
            'heading_quick_links' => $row->heading_quick_links,
            'heading_contact' => $row->heading_contact,
            'show_vendor_credit' => (bool) $row->show_vendor_credit,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultPublicPayload(): array
    {
        return [
            'map_enabled' => true,
            'map_height_px' => 360,
            'map_embed_url' => null,
            'map_external_url' => null,
            'footer_tagline' => null,
            'footer_intro' => null,
            'heading_about' => null,
            'heading_services' => null,
            'heading_quick_links' => null,
            'heading_contact' => null,
            'show_vendor_credit' => true,
        ];
    }
}
