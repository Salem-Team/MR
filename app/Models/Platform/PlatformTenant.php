<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Support\Platform\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** A customer company with its own database. Not App\Models\Tenant, which is a row inside one company's database. */
class PlatformTenant extends Model
{
    public const PLAN_MONTHS = ['monthly' => 1, 'yearly' => 12];

    public const PLANS = ['lifetime', 'monthly', 'yearly', 'custom'];

    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $hidden = ['owner_password', 'database'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'starts_at' => 'immutable_date', 'ends_at' => 'immutable_date', 'months' => 'integer'];
    }

    public static function monthsFor(string $plan, ?int $months): ?int
    {
        return $plan === 'lifetime' ? null : (self::PLAN_MONTHS[$plan] ?? $months);
    }

    /** Last paid day. A month bought on 31 Jan ends on the last day of February, not in March. */
    public static function endDate(CarbonImmutable $start, ?int $months): ?CarbonImmutable
    {
        return $months === null ? null : $start->addMonthsNoOverflow($months)->subDay();
    }

    /** Paid days left, today included; zero or less once the paid period is over. Null = never ends. */
    public function daysLeft(): ?int
    {
        return $this->ends_at === null ? null : (int) CarbonImmutable::today()->diffInDays($this->ends_at, false) + 1;
    }

    /** Closed: the paid period and the grace days after it are over. */
    public function expired(): bool
    {
        return $this->ends_at !== null && $this->daysLeft() + app(PlatformSettings::class)->get('grace_days') <= 0;
    }

    /** Renewing early keeps the days already paid for; renewing within the grace days does not give them for free. */
    public function renew(string $plan, ?int $months): void
    {
        $months = self::monthsFor($plan, $months);
        $today = CarbonImmutable::today();
        $from = $this->ends_at !== null && ! $this->expired() ? $this->ends_at->addDay() : $today;
        $end = self::endDate($from, $months);
        if ($end?->lt($today)) { // the grace days were longer than the period just bought
            $end = self::endDate($today, $months);
        }
        $this->update(['plan' => $plan, 'months' => $months, 'ends_at' => $end]);
    }

    public function host(): string
    {
        return $this->domain ?: $this->slug.'.'.config('platform.apex');
    }

    public function url(): string
    {
        $port = (string) config('platform.url_port');

        return config('platform.url_scheme').'://'.$this->host().($port !== '' ? ':'.$port : '');
    }

    /** @return array<string, mixed> overrides for BrandingService */
    public function brand(): array
    {
        $logo = $this->logo_path ? '/storage/'.$this->logo_path : $this->letterLogo();

        return array_filter([
            'displayName' => $this->name,
            'displayNameAr' => $this->name,
            'shortName' => mb_substr($this->name, 0, 32),
            'websiteTitle' => $this->name,
            'mobileAppName' => $this->name,
            'exportPrefix' => strtoupper($this->slug),
            'domain' => $this->host(),
            'logoLightUrl' => $logo,
            'logoDarkUrl' => $logo,
            'faviconUrl' => $logo,
            'colors' => [
                'primary_color' => $this->primary_color,
                // the whole system uses it as dark ink for titles and links
                'secondary_color' => self::panelColor($this->secondary_color),
                'accent_color' => $this->accent_color,
                'panel_color' => self::panelColor($this->secondary_color),
                'highlight_color' => $this->accent_color, // مع panel_color: للشركات فقط، وبدونهما تبقى ألوان MR
                'primary_hover' => self::darken($this->primary_color, 0.8),
                'mobile_splash_color' => $this->primary_color,
                'theme_color_light' => $this->primary_color,
                'theme_color_dark' => $this->secondary_color,
            ],
        ], static fn ($v) => $v !== null);
    }

    /** Shown until a logo is uploaded: the company's first letter on its own colour. */
    private function letterLogo(): string
    {
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="%s"/><text x="32" y="43" font-family="Cairo,Tahoma,Arial,sans-serif" font-size="32" font-weight="700" fill="#fff" text-anchor="middle">%s</text></svg>',
            $this->primary_color,
            htmlspecialchars(mb_strtoupper(mb_substr($this->name, 0, 1)), ENT_XML1)
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Sidebar and page headers carry white text, so a light choice is darkened until that text is readable. */
    public static function panelColor(string $hex): string
    {
        while (max(array_map(hexdec(...), str_split(ltrim($hex, '#'), 2))) > 0 && self::whiteContrast($hex) < 7) {
            $hex = self::darken($hex, 0.92);
        }

        return $hex;
    }

    /** WCAG contrast ratio of white text on the colour. */
    private static function whiteContrast(string $hex): float
    {
        [$r, $g, $b] = array_map(static function (string $c): float {
            $v = hexdec($c) / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }

    private static function darken(string $hex, float $factor): string
    {
        return '#'.implode('', array_map(
            static fn (string $c) => sprintf('%02x', (int) round(hexdec($c) * $factor)),
            str_split(ltrim($hex, '#'), 2)
        ));
    }
}
