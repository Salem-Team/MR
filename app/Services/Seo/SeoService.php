<?php

namespace App\Services\Seo;

use App\Models\ResourceArticle;
use App\Models\SiteContactInfo;
use App\Models\SiteService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SeoService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function branches(): array
    {
        $configured = config('seo.branches', []);
        $fromDb = $this->branchesFromDatabase();

        if ($fromDb !== []) {
            return $this->sanitizeUtf8($this->mergeBranches($configured, $fromDb));
        }

        return $this->sanitizeUtf8($this->normalizeBranches($configured));
    }

    public function branchBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        foreach ($this->branches() as $branch) {
            if (($branch['slug'] ?? '') === $slug) {
                return $branch;
            }
        }

        return null;
    }

    /**
     * @return array{title: string, description: string, keywords: string, canonicalPath: string}
     */
    public function landingMeta(): array
    {
        $name = branding()->displayName();
        $title = branding()->websiteTitle() ?: $name;
        $description = branding()->websiteDescription()
            ?: (string) config('seo.default_description', 'Business management platform.');
        $suffix = trim((string) config('seo.title_suffix', ''));

        return $this->sanitizeUtf8([
            'title' => $suffix !== '' ? $name.' | '.$suffix : $title,
            'description' => Str::limit($description, 160, ''),
            'keywords' => $this->defaultKeywords(),
            'canonicalPath' => '/',
        ]);
    }

    /**
     * @return array{title: string, description: string, keywords: string, canonicalPath: string}
     */
    public function locationsIndexMeta(): array
    {
        $areas = collect($this->branches())
            ->map(fn (array $b) => trim(($b['locality'] ?? '').'، '.($b['governorate'] ?? ''), '، '))
            ->filter()
            ->implode(' و');

        $name = branding()->displayName();
        $description = branding()->websiteDescription()
            ?: (string) config('seo.default_description', 'Business management platform.');

        return $this->sanitizeUtf8([
            'title' => 'فروع '.$name.($areas !== '' ? ' | '.$areas : ''),
            'description' => Str::limit(
                'تعرّف على فروع '.$name.($areas !== '' ? ' في: '.$areas : '').'. '.$description,
                160,
                ''
            ),
            'keywords' => $this->locationKeywords(),
            'canonicalPath' => '/locations',
        ]);
    }

    /**
     * @return array{title: string, description: string, keywords: string, canonicalPath: string}
     */
    public function locationMeta(array $branch): array
    {
        $locality = (string) ($branch['locality'] ?? '');
        $governorate = (string) ($branch['governorate'] ?? '');
        $area = trim($locality.'، '.$governorate, '، ');

        $name = branding()->displayName();
        $description = branding()->websiteDescription()
            ?: (string) config('seo.default_description', 'Business management platform.');

        return $this->sanitizeUtf8([
            'title' => $name.' في '.$area,
            'description' => Str::limit(
                $name.($area !== '' ? ' في '.$area.'. ' : '. ').$description,
                160,
                ''
            ),
            'keywords' => $this->branchKeywords($branch),
            'canonicalPath' => '/locations/'.($branch['slug'] ?? ''),
        ]);
    }

    /**
     * @return array{title: string, description: string, keywords: string, canonicalPath: string}
     */
    public function locationServiceMeta(array $branch, SiteService $service, string $plainDesc): array
    {
        $locality = (string) ($branch['locality'] ?? '');
        $governorate = (string) ($branch['governorate'] ?? '');
        $area = trim($locality.'، '.$governorate, '، ');

        $name = branding()->displayName();
        $title = $service->title.' في '.$area.' | '.$name;
        $desc = $service->meta_description ?: Str::limit(
            $service->title.' من '.$name.' في '.$area.'. '.$plainDesc,
            158,
            ''
        );

        return $this->sanitizeUtf8([
            'title' => Str::limit($title, 255, ''),
            'description' => Str::limit($desc, 160, ''),
            'keywords' => $this->branchKeywords($branch).', '.$service->title,
            'canonicalPath' => '/locations/'.($branch['slug'] ?? '').'/'.$service->slug,
        ]);
    }

    public function defaultKeywords(): string
    {
        return (string) config('seo.default_keywords', '');
    }

    public function locationKeywords(): string
    {
        $parts = [(string) config('seo.location_keywords', '')];
        foreach ($this->branches() as $branch) {
            $parts[] = $this->branchKeywords($branch);
        }

        return collect($parts)
            ->flatMap(fn (string $s) => preg_split('/\s*,\s*/u', $s) ?: [])
            ->map(fn (string $k) => trim($k))
            ->filter()
            ->unique()
            ->implode('، ');
    }

    public function branchKeywords(array $branch): string
    {
        $preset = $branch['search_keywords'] ?? [];
        if (is_array($preset) && $preset !== []) {
            return implode('، ', $preset);
        }

        $locality = (string) ($branch['locality'] ?? '');
        $governorate = (string) ($branch['governorate'] ?? '');

        $name = branding()->displayName();

        $industryTerms = config('seo.location_keyword_templates', [
            '{name} {locality}',
            '{name} {governorate}',
        ]);
        if (! is_array($industryTerms)) {
            $industryTerms = ['{name} {locality}'];
        }

        $keywords = [];
        foreach ($industryTerms as $template) {
            $keywords[] = trim(str_replace(
                ['{name}', '{locality}', '{governorate}'],
                [$name, $locality, $governorate],
                (string) $template
            ));
        }

        return collect($keywords)
            ->filter()
            ->unique()
            ->implode('، ');
    }

    /**
     * @return array<string, mixed>
     */
    public function landingJsonLdGraph(): array
    {
        return $this->sanitizeUtf8([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $this->organizationNode(),
                $this->websiteNode(),
                ...$this->localBusinessNodes(),
            ])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function locationsIndexJsonLdGraph(): array
    {
        return $this->sanitizeUtf8([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $this->organizationNode(),
                $this->breadcrumbNode([
                    ['name' => 'الرئيسية', 'path' => '/'],
                    ['name' => 'الفروع', 'path' => '/locations'],
                ]),
                ...$this->localBusinessNodes(),
            ])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function locationJsonLdGraph(array $branch): array
    {
        return $this->sanitizeUtf8([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $this->organizationNode(),
                $this->localBusinessNode($branch),
                $this->breadcrumbNode([
                    ['name' => 'الرئيسية', 'path' => '/'],
                    ['name' => 'الفروع', 'path' => '/locations'],
                    ['name' => (string) ($branch['label'] ?? $branch['locality'] ?? ''), 'path' => '/locations/'.($branch['slug'] ?? '')],
                ]),
                $this->locationFaqNode($branch),
            ])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function locationServiceJsonLdGraph(array $branch, SiteService $service, string $description): array
    {
        $base = $this->baseUrl();
        $url = $base.'/locations/'.($branch['slug'] ?? '').'/'.$service->slug;

        return $this->sanitizeUtf8([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $this->organizationNode(),
                $this->localBusinessNode($branch),
                [
                    '@type' => 'Service',
                    'name' => $service->title,
                    'description' => $description,
                    'url' => $url,
                    'serviceType' => $service->category ?: (string) config('seo.default_service_type', 'ProfessionalService'),
                    'provider' => [
                        '@type' => $this->primarySchemaType(),
                        'name' => branding()->displayName(),
                        'url' => $base ? $base.'/' : null,
                    ],
                    'areaServed' => [
                        '@type' => 'Place',
                        'name' => trim(($branch['locality'] ?? '').'، '.($branch['governorate'] ?? ''), '، '),
                    ],
                ],
                $this->breadcrumbNode([
                    ['name' => 'الرئيسية', 'path' => '/'],
                    ['name' => 'الفروع', 'path' => '/locations'],
                    ['name' => (string) ($branch['label'] ?? ''), 'path' => '/locations/'.($branch['slug'] ?? '')],
                    ['name' => $service->title, 'path' => '/locations/'.($branch['slug'] ?? '').'/'.$service->slug],
                ]),
            ])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function organizationNode(): array
    {
        return $this->organizationSchemaNode();
    }

    /**
     * @deprecated Prefer organizationNode()
     *
     * @return array<string, mixed>
     */
    public function organizationAccountingNode(): array
    {
        return $this->organizationNode();
    }

    /**
     * @param  array<int, array{name: string, path: string}>  $items
     * @return array<string, mixed>
     */
    public function breadcrumbNode(array $items): array
    {
        $base = $this->baseUrl();
        $elements = [];
        foreach ($items as $i => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item['name'],
                'item' => $base ? $base.$item['path'] : null,
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function localBusinessNodes(): array
    {
        return array_map(fn (array $branch) => $this->localBusinessNode($branch), $this->branches());
    }

    /**
     * @return array<string, mixed>
     */
    public function localBusinessNode(array $branch): array
    {
        $base = $this->baseUrl();
        $slug = (string) ($branch['slug'] ?? '');
        $org = config('seo.organization', []);

        $node = [
            '@type' => $this->localBusinessSchemaTypes(),
            '@id' => $base.'/locations/'.$slug.'#localbusiness',
            'name' => branding()->displayName().' — '.((string) ($branch['label'] ?? $branch['locality'] ?? '')),
            'alternateName' => config('seo.organization.alternate_names', []),
            'description' => $this->branchDescription($branch),
            'url' => $base.'/locations/'.$slug,
            'image' => branding()->logoLightAbsoluteUrl(),
            'telephone' => $branch['telephone'] ?? ($org['telephone'] ?? null),
            'email' => $org['email'] ?? null,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => (string) ($branch['address'] ?? ''),
                'addressLocality' => (string) ($branch['locality'] ?? ''),
                'addressRegion' => (string) ($branch['governorate'] ?? ''),
                'addressCountry' => 'EG',
            ],
            'geo' => isset($branch['latitude'], $branch['longitude']) ? [
                '@type' => 'GeoCoordinates',
                'latitude' => $branch['latitude'],
                'longitude' => $branch['longitude'],
            ] : null,
            'areaServed' => [
                '@type' => 'City',
                'name' => trim(($branch['locality'] ?? '').'، '.($branch['governorate'] ?? ''), '، '),
            ],
            'priceRange' => '$$',
            'openingHoursSpecification' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
                'opens' => '09:00',
                'closes' => '17:00',
            ],
            'parentOrganization' => [
                '@type' => $this->primarySchemaType(),
                'name' => branding()->displayName(),
                'url' => $base ? $base.'/' : null,
            ],
        ];

        if (! empty($branch['map_url'])) {
            $node['hasMap'] = $branch['map_url'];
        }

        return array_filter($node, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationSchemaNode(): array
    {
        $org = config('seo.organization', []);
        $base = $this->baseUrl();
        $branches = $this->branches();
        $primary = $branches[0] ?? null;

        $node = [
            '@type' => $this->organizationSchemaTypes(),
            '@id' => $base.'/#organization',
            'name' => branding()->displayName(),
            'alternateName' => config('seo.organization.alternate_names', []),
            'description' => branding()->websiteDescription()
                ?: (string) config('seo.default_description', 'Business management platform.'),
            'url' => $base ? $base.'/' : null,
            'logo' => branding()->logoLightAbsoluteUrl(),
            'image' => branding()->logoLightAbsoluteUrl(),
            'telephone' => $org['telephone'] ?? null,
            'email' => $org['email'] ?? null,
            'sameAs' => array_values(array_filter((array) ($org['same_as'] ?? []))),
            'areaServed' => [
                '@type' => 'Country',
                'name' => (string) config('seo.area_served_country', 'Egypt'),
            ],
            'knowsAbout' => config('seo.knows_about', []),
            'hasOfferCatalog' => [
                '@type' => 'OfferCatalog',
                'name' => (string) config('seo.offer_catalog_name', 'Services'),
                'itemListElement' => array_map(
                    static fn (string $name): array => [
                        '@type' => 'Offer',
                        'itemOffered' => [
                            '@type' => 'Service',
                            'name' => $name,
                        ],
                    ],
                    array_values(array_filter((array) config('seo.service_catalog', [])))
                ),
            ],
        ];

        if ($primary) {
            $node['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => (string) ($primary['address'] ?? ''),
                'addressLocality' => (string) ($primary['locality'] ?? ''),
                'addressRegion' => (string) ($primary['governorate'] ?? ''),
                'addressCountry' => 'EG',
            ];
        }

        if (isset($org['contact_point']) && is_array($org['contact_point'])) {
            $node['contactPoint'] = array_filter($org['contact_point'], fn ($v) => $v !== null && $v !== '');
        }

        $subOrgs = $this->localBusinessNodes();
        if ($subOrgs !== []) {
            $node['subOrganization'] = array_map(fn (array $n) => ['@id' => $n['@id'] ?? null], $subOrgs);
        }

        return array_filter($node, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function websiteNode(): array
    {
        $base = $this->baseUrl();

        return array_filter([
            '@type' => 'WebSite',
            '@id' => $base.'/#website',
            'name' => branding()->displayName(),
            'url' => $base ? $base.'/' : null,
            'inLanguage' => 'ar-EG',
            'publisher' => ['@id' => $base.'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $base.'/resources?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function locationFaqNode(array $branch): ?array
    {
        $locality = (string) ($branch['locality'] ?? '');
        $governorate = (string) ($branch['governorate'] ?? '');
        $area = trim($locality.'، '.$governorate, '، ');

        $faqs = [
            [
                'question' => 'أين يقع '.branding()->displayName().' في '.$area.'؟',
                'answer' => 'يقع فرع '.branding()->displayName().' في '.$area.' على العنوان: '.((string) ($branch['address'] ?? '')).'.',
            ],
            [
                'question' => 'ما الخدمات المتاحة في فرع '.$locality.'؟',
                'answer' => 'نقدم خدمات مهنية متنوعة بحسب احتياجات عملك — راجع صفحة الخدمات أو تواصل معنا للتفاصيل.',
            ],
            [
                'question' => 'هل يمكن حجز استشارة مجانية في '.$area.'؟',
                'answer' => 'نعم، يمكنك حجز استشارة مجانية عبر نموذج التواصل في الموقع أو الاتصال بأرقام الفرع مباشرة.',
            ],
        ];

        $main = [];
        foreach ($faqs as $row) {
            $main[] = [
                '@type' => 'Question',
                'name' => $row['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $row['answer'],
                ],
            ];
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => $main,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function branchesFromDatabase(): array
    {
        try {
            if (! Schema::hasTable('site_contact_infos')) {
                return [];
            }
        } catch (\Throwable) {
            return [];
        }

        $columns = ['id', 'label', 'value', 'value_extra'];
        foreach (['slug', 'locality', 'governorate', 'telephone'] as $col) {
            if (Schema::hasColumn('site_contact_infos', $col)) {
                $columns[] = $col;
            }
        }

        $rows = SiteContactInfo::query()
            ->active()
            ->where('type', SiteContactInfo::TYPE_BRANCH)
            ->ordered()
            ->get($columns);

        if ($rows->isEmpty()) {
            return [];
        }

        $configured = collect(config('seo.branches', []))->keyBy('slug');
        $hasSlugColumn = in_array('slug', $columns, true);

        return $rows->map(function (SiteContactInfo $row, int $index) use ($configured, $hasSlugColumn) {
            $address = trim((string) $row->value);
            $parts = $this->parseAddressParts($address);

            $explicitSlug = $hasSlugColumn ? trim((string) ($row->slug ?? '')) : '';
            $slug = $explicitSlug !== ''
                ? $explicitSlug
                : $this->resolveBranchSlug($row->label, $address, $index, $configured);

            $preset = $configured->get($slug, []);

            $locality = trim((string) ($row->locality ?? ''));
            $governorate = trim((string) ($row->governorate ?? ''));
            $telephone = trim((string) ($row->telephone ?? ''));

            return [
                'id' => (int) $row->id,
                'slug' => $slug,
                'label' => trim((string) ($row->label ?: ($preset['label'] ?? ('فرع '.branding()->displayName())))),
                'address' => $address,
                'locality' => $locality !== '' ? $locality : ($parts['locality'] ?: ($preset['locality'] ?? '')),
                'governorate' => $governorate !== '' ? $governorate : ($parts['governorate'] ?: ($preset['governorate'] ?? '')),
                'map_url' => trim((string) ($row->value_extra ?: ($preset['map_url'] ?? ''))) ?: null,
                'telephone' => $telephone !== '' ? $telephone : ($preset['telephone'] ?? null),
                'latitude' => $preset['latitude'] ?? null,
                'longitude' => $preset['longitude'] ?? null,
                'search_keywords' => $preset['search_keywords'] ?? [],
            ];
        })->values()->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $configured
     * @param  array<int, array<string, mixed>>  $fromDb
     * @return array<int, array<string, mixed>>
     */
    private function mergeBranches(array $configured, array $fromDb): array
    {
        if ($fromDb === []) {
            return $this->normalizeBranches($configured);
        }

        $bySlug = collect($configured)->keyBy('slug');

        return collect($fromDb)
            ->map(function (array $branch) use ($bySlug) {
                $preset = $bySlug->get($branch['slug'] ?? '', []);

                return array_merge($preset, $branch, [
                    'locality' => $branch['locality'] ?: ($preset['locality'] ?? ''),
                    'governorate' => $branch['governorate'] ?: ($preset['governorate'] ?? ''),
                    'telephone' => $branch['telephone'] ?? ($preset['telephone'] ?? null),
                    'search_keywords' => $branch['search_keywords'] ?: ($preset['search_keywords'] ?? []),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $configured
     * @return array<int, array<string, mixed>>
     */
    private function normalizeBranches(array $configured): array
    {
        return collect($configured)
            ->map(function (array $branch, int $index) {
                $address = (string) ($branch['address'] ?? '');
                $parts = $this->parseAddressParts($address);

                return [
                    'id' => $branch['id'] ?? $index + 1,
                    'slug' => (string) ($branch['slug'] ?? $this->slugifyBranch($branch['label'] ?? $parts['locality'] ?? 'branch-'.($index + 1))),
                    'label' => (string) ($branch['label'] ?? ''),
                    'address' => $address,
                    'locality' => (string) ($branch['locality'] ?? $parts['locality']),
                    'governorate' => (string) ($branch['governorate'] ?? $parts['governorate']),
                    'map_url' => $branch['map_url'] ?? null,
                    'telephone' => $branch['telephone'] ?? null,
                    'latitude' => $branch['latitude'] ?? null,
                    'longitude' => $branch['longitude'] ?? null,
                    'search_keywords' => $branch['search_keywords'] ?? [],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{locality: string, governorate: string}
     */
    private function parseAddressParts(string $address): array
    {
        $address = trim($address);
        if ($address === '') {
            return ['locality' => '', 'governorate' => ''];
        }

        if (preg_match('/(?:–|-)\s*([^–\-]+)\s*$/u', $address, $m)) {
            $governorate = trim($m[1]);
            $before = trim(substr($address, 0, -strlen($m[0])));
            $locality = '';
            if (preg_match('/(?:–|-)\s*([^–\-]+)\s*$/u', $before, $m2)) {
                $locality = trim($m2[1]);
            }

            return ['locality' => $locality, 'governorate' => $governorate];
        }

        return ['locality' => '', 'governorate' => ''];
    }

    /**
     * @param  \Illuminate\Support\Collection<string, array<string, mixed>>  $configured
     */
    private function resolveBranchSlug(?string $label, string $address, int $index, $configured): string
    {
        $label = trim((string) $label);
        foreach ($configured as $slug => $branch) {
            $cfgLabel = trim((string) ($branch['label'] ?? ''));
            if ($cfgLabel !== '' && $cfgLabel === $label) {
                return (string) $slug;
            }
            if ($this->addressesMatch((string) ($branch['address'] ?? ''), $address)) {
                return (string) $slug;
            }
        }

        $parts = $this->parseAddressParts($address);
        $seed = $parts['locality'] ?: $label ?: 'branch-'.($index + 1);
        $slug = $this->slugifyBranch($seed);
        if ($parts['governorate'] !== '') {
            $slug .= '-'.$this->slugifyBranch($parts['governorate']);
        }

        return $slug;
    }

    private function addressesMatch(string $a, string $b): bool
    {
        $a = mb_strtolower(trim($a));
        $b = mb_strtolower(trim($b));

        return $a !== '' && $b !== '' && ($a === $b || str_contains($a, $b) || str_contains($b, $a));
    }

    private function slugifyBranch(string $value): string
    {
        $slug = Str::slug($value, '-', 'en');
        if ($slug !== '') {
            return $slug;
        }

        return 'branch-'.substr(md5($value), 0, 8);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /**
     * @return list<string>|string
     */
    private function organizationSchemaTypes(): array|string
    {
        $types = $this->schemaTypesFromConfig('seo.organization_schema_types', ['Organization']);

        return count($types) === 1 ? $types[0] : $types;
    }

    /**
     * @return list<string>|string
     */
    private function localBusinessSchemaTypes(): array|string
    {
        $types = $this->schemaTypesFromConfig('seo.local_business_schema_types', ['LocalBusiness', 'Organization']);

        return count($types) === 1 ? $types[0] : $types;
    }

    private function primarySchemaType(): string
    {
        $types = $this->schemaTypesFromConfig('seo.organization_schema_types', ['Organization']);

        return $types[0] ?? 'Organization';
    }

    /**
     * @return list<string>
     */
    private function schemaTypesFromConfig(string $key, array $fallback): array
    {
        $raw = config($key, $fallback);
        if (is_string($raw)) {
            $raw = preg_split('/\s*,\s*/', $raw) ?: $fallback;
        }
        if (! is_array($raw) || $raw === []) {
            $raw = $fallback;
        }

        return array_values(array_filter(array_map(
            static fn ($t) => is_string($t) ? trim($t) : '',
            $raw
        )));
    }

    private function branchDescription(array $branch): string
    {
        $area = trim(($branch['locality'] ?? '').'، '.($branch['governorate'] ?? ''), '، ');
        $desc = branding()->websiteDescription()
            ?: (string) config('seo.default_description', 'Business management platform.');

        return branding()->displayName().($area !== '' ? ' — '.$area.'. ' : '. ').$desc;
    }

    /**
     * @template T
     * @param  T  $value
     * @return T
     */
    private function sanitizeUtf8(mixed $value): mixed
    {
        if (is_string($value)) {
            if (mb_check_encoding($value, 'UTF-8')) {
                return $value;
            }

            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

            return is_string($clean) ? $clean : '';
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$this->sanitizeUtf8($k)] = $this->sanitizeUtf8($v);
            }

            return $out;
        }

        return $value;
    }
}
