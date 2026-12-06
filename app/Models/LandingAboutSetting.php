<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class LandingAboutSetting extends Model
{
    protected $table = 'landing_about_settings';

    protected $fillable = [
        'is_visible',
        'why_is_visible',
        'eyebrow',
        'title',
        'subtitle',
        'body',
        'cta_label',
        'cta_href',
        'visual_brand_label',
        'visual_tagline',
        'highlights',
        'why_eyebrow',
        'why_title',
        'why_subtitle',
        'hero_title',
        'hero_subtitle',
        'hero_cta_primary_label',
        'hero_cta_primary_href',
        'hero_cta_secondary_label',
        'hero_cta_secondary_href',
        'services_eyebrow',
        'services_title',
        'services_subtitle',
        'services_cta_label',
        'process_eyebrow',
        'process_title',
        'process_subtitle',
        'cta_title',
        'cta_subtitle',
        'cta_button_label',
        'cta_button_href',
        'contact_eyebrow',
        'contact_title',
        'contact_subtitle',
        'contact_form_intro',
        'sticky_cta_text',
        'articles_eyebrow',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
        'why_is_visible' => 'boolean',
        'highlights' => 'array',
    ];

    /**
     * @return list<array{icon: string, label: string}>
     */
    public static function defaultHighlights(): array
    {
        return [
            ['icon' => 'tabler-award', 'label' => 'خبرة عملية'],
            ['icon' => 'tabler-chart-arrows', 'label' => 'دقة عالية'],
            ['icon' => 'tabler-shield-lock', 'label' => 'سرية تامة'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultAttributes(): array
    {
        return [
            'is_visible' => true,
            'why_is_visible' => true,
            'eyebrow' => 'عن الشركة',
            'title' => 'من نحن',
            'subtitle' => 'شريكك الموثوق في إدارة الأعمال',
            'body' => 'نقدم حلولاً احترافية لإدارة العمليات والخدمات تساعد الشركات والمؤسسات على النمو بثقة ووضوح.',
            'cta_label' => 'استكشف خدماتنا',
            'cta_href' => '#services',
            'visual_brand_label' => null,
            'visual_tagline' => 'عمليات · استشارات · دعم',
            'highlights' => self::defaultHighlights(),
            'why_eyebrow' => 'لماذا نحن',
            'why_title' => 'لماذا تختارنا',
            'why_subtitle' => 'قيمنا ومزايا نلتزم بها في كل تعامل',
            'hero_title' => 'شريكك للنمو بثقة',
            'hero_subtitle' => 'منصة إدارة أعمال بمعايير مؤسسية تدعم قرارك.',
            'hero_cta_primary_label' => 'احجز استشارة مجانية',
            'hero_cta_primary_href' => '#contact',
            'hero_cta_secondary_label' => 'استكشف خدماتنا',
            'hero_cta_secondary_href' => '#services',
            'services_eyebrow' => 'ما نقدّمه',
            'services_title' => 'خدماتنا',
            'services_subtitle' => 'حلول شاملة تلبي احتياجات عملك',
            'services_cta_label' => 'احجز استشارة مجانية',
            'process_eyebrow' => 'منهجيتنا',
            'process_title' => 'خطوات العمل',
            'process_subtitle' => 'مسار واضح من الاستشارة حتى التوصيات — بمعايير مهنية عالية',
            'cta_title' => 'ابدأ الآن في تطوير أعمالك',
            'cta_subtitle' => 'استشارة مهنية من خبراء يفهمون نمو أعمالك',
            'cta_button_label' => 'احجز استشارة الآن',
            'cta_button_href' => '#contact',
            'contact_eyebrow' => 'تواصل معنا',
            'contact_title' => 'ابدأ محادثة مهنية معنا',
            'contact_subtitle' => 'أرسل استفسارك وسنعود إليك بسرعة وسرية تامة',
            'contact_form_intro' => 'املأ الحقول أدناه وسنتواصل معك في أسرع وقت ممكن.',
            'sticky_cta_text' => 'احصل على استشارة مجانية',
            'articles_eyebrow' => 'معرفة عملية',
        ];
    }

    public static function instance(): static
    {
        return static::firstOrCreate(
            ['id' => 1],
            self::defaultAttributes()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicPayload(): array
    {
        $defaults = self::defaultAttributes();
        $highlights = is_array($this->highlights) ? $this->highlights : [];
        $normalized = [];
        foreach ($highlights as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $normalized[] = [
                'icon' => trim((string) ($row['icon'] ?? '')) ?: 'tabler-circle-check',
                'label' => $label,
            ];
        }

        $str = function (string $key) use ($defaults): ?string {
            if (! Schema::hasColumn($this->getTable(), $key)) {
                return $defaults[$key] ?? null;
            }
            $value = $this->getAttribute($key);
            if ($value === null) {
                return $defaults[$key] ?? null;
            }
            $trimmed = trim((string) $value);

            return $trimmed !== '' ? $trimmed : ($defaults[$key] ?? null);
        };

        $bool = function (string $key, bool $fallback = true): bool {
            if (! Schema::hasColumn($this->getTable(), $key)) {
                return $fallback;
            }
            $value = $this->getAttribute($key);

            return $value === null ? $fallback : (bool) $value;
        };

        return [
            'is_visible' => $bool('is_visible', true),
            'why_is_visible' => $bool('why_is_visible', true),
            'eyebrow' => (string) ($str('eyebrow') ?? $defaults['eyebrow']),
            'title' => (string) ($str('title') ?? $defaults['title']),
            'subtitle' => $str('subtitle'),
            'body' => $str('body'),
            'cta_label' => $str('cta_label'),
            'cta_href' => $str('cta_href'),
            'visual_brand_label' => $this->visual_brand_label,
            'visual_tagline' => $str('visual_tagline'),
            'highlights' => $normalized !== [] ? $normalized : self::defaultHighlights(),
            'why_eyebrow' => (string) ($str('why_eyebrow') ?? $defaults['why_eyebrow']),
            'why_title' => (string) ($str('why_title') ?? $defaults['why_title']),
            'why_subtitle' => $str('why_subtitle'),
            'hero_title' => $str('hero_title'),
            'hero_subtitle' => $str('hero_subtitle'),
            'hero_cta_primary_label' => $str('hero_cta_primary_label'),
            'hero_cta_primary_href' => $str('hero_cta_primary_href'),
            'hero_cta_secondary_label' => $str('hero_cta_secondary_label'),
            'hero_cta_secondary_href' => $str('hero_cta_secondary_href'),
            'services_eyebrow' => $str('services_eyebrow'),
            'services_title' => $str('services_title'),
            'services_subtitle' => $str('services_subtitle'),
            'services_cta_label' => $str('services_cta_label'),
            'process_eyebrow' => $str('process_eyebrow'),
            'process_title' => $str('process_title'),
            'process_subtitle' => $str('process_subtitle'),
            'cta_title' => $str('cta_title'),
            'cta_subtitle' => $str('cta_subtitle'),
            'cta_button_label' => $str('cta_button_label'),
            'cta_button_href' => $str('cta_button_href'),
            'contact_eyebrow' => $str('contact_eyebrow'),
            'contact_title' => $str('contact_title'),
            'contact_subtitle' => $str('contact_subtitle'),
            'contact_form_intro' => $str('contact_form_intro'),
            'sticky_cta_text' => $str('sticky_cta_text'),
            'articles_eyebrow' => $str('articles_eyebrow'),
        ];
    }
}
