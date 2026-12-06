<?php

namespace App\Services\Work;

use App\Models\Branch;
use App\Models\SiteContactInfo;
use Illuminate\Validation\ValidationException;

/**
 * مصدر موقع التعاقد: فرع من فروعنا، موقع من مواقعنا المعلنة، أو إدخال يدوي.
 *
 * يتبع نفس نمط party_type/party_id في العقود: نوع + معرّف + لقطة نصية
 * (title/location_link) تبقى مخزّنة في العقد حتى لو تغيّر الموقع الأصلي لاحقاً.
 */
class ContractLocationService
{
    public const TYPE_BRANCH = 'branch';

    public const TYPE_SITE = 'site';

    public const TYPE_MANUAL = 'manual';

    /**
     * قواعد التحقق المشتركة لحقول الموقع.
     *
     * @return array<string, string>
     */
    public function validationRules(): array
    {
        return [
            'location_type' => 'nullable|in:'.self::TYPE_BRANCH.','.self::TYPE_SITE.','.self::TYPE_MANUAL,
            'location_id' => 'nullable|integer|min:1',
        ];
    }

    /**
     * مواقعنا المتاحة للاختيار في نماذج العقود.
     *
     * @return array{branches: array<int, array<string, mixed>>, sites: array<int, array<string, mixed>>}
     */
    public function options(): array
    {
        return [
            'branches' => $this->branchOptions(),
            'sites' => $this->siteOptions(),
        ];
    }

    /**
     * يطبّع حقول الموقع قبل الحفظ: يتحقق من المصدر ويكمل النصوص الفارغة منه.
     *
     * النص الذي كتبه المستخدم لا يُستبدل — الخادم يكمل الفراغات فقط، فيبقى
     * بإمكان المستخدم إضافة تفاصيل (دور، شقة…) فوق العنوان المُعبّأ تلقائياً.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalize(array $data): array
    {
        $type = is_string($data['location_type'] ?? null) ? $data['location_type'] : null;
        $id = (int) ($data['location_id'] ?? 0) ?: null;
        $title = trim((string) ($data['title'] ?? ''));
        $link = trim((string) ($data['location_link'] ?? ''));

        // مصدر محدد بدون اختيار فعلي → يُعامل كإدخال يدوي بدل رفض النموذج
        if ($id === null || ! in_array($type, [self::TYPE_BRANCH, self::TYPE_SITE], true)) {
            $data['location_type'] = ($title !== '' || $link !== '') ? self::TYPE_MANUAL : null;
            $data['location_id'] = null;

            return $data;
        }

        $source = $type === self::TYPE_BRANCH
            ? $this->findBranch($id)
            : $this->findSite($id);

        if ($source === null) {
            throw ValidationException::withMessages([
                'location_id' => 'الموقع المختار غير موجود أو غير مُفعّل. اختر موقعاً آخر أو أدخل الموقع يدوياً.',
            ]);
        }

        $data['location_type'] = $type;
        $data['location_id'] = $id;
        $data['title'] = $title !== '' ? $title : $source['address_line'];
        $data['location_link'] = $link !== '' ? $link : (string) ($source['map_url'] ?? '');

        return $data;
    }

    /** وسم عربي لمصدر الموقع (للعرض والطباعة). */
    public function sourceLabel(?string $type): ?string
    {
        return match ($type) {
            self::TYPE_BRANCH => 'أحد فروعنا',
            self::TYPE_SITE => 'أحد مواقعنا المعلنة',
            self::TYPE_MANUAL => 'موقع مُدخل يدوياً',
            default => null,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function branchOptions(): array
    {
        return Branch::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'address', 'phone'])
            ->map(fn (Branch $b) => [
                'value' => $b->id,
                'title' => $b->code ? $b->name.' ('.$b->code.')' : $b->name,
                'address' => $b->address,
                'phone' => $b->phone,
                'map_url' => null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function siteOptions(): array
    {
        return SiteContactInfo::query()
            ->branches()
            ->active()
            ->ordered()
            ->get(['id', 'label', 'locality', 'governorate', 'telephone', 'value', 'value_extra'])
            ->map(fn (SiteContactInfo $s) => [
                'value' => $s->id,
                'title' => $this->siteTitle($s),
                'address' => $s->value,
                'phone' => $s->telephone,
                'map_url' => $this->mapUrl($s->value_extra),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{address_line: string, map_url: string|null}|null
     */
    private function findBranch(int $id): ?array
    {
        $branch = Branch::query()->active()->find($id, ['id', 'name', 'address']);
        if ($branch === null) {
            return null;
        }

        $address = trim((string) $branch->address);

        return [
            'address_line' => $address !== '' ? $branch->name.' — '.$address : (string) $branch->name,
            'map_url' => null,
        ];
    }

    /**
     * @return array{address_line: string, map_url: string|null}|null
     */
    private function findSite(int $id): ?array
    {
        $site = SiteContactInfo::query()->branches()->active()->find($id);
        if ($site === null) {
            return null;
        }

        $name = $this->siteTitle($site);
        $address = trim((string) $site->value);

        return [
            'address_line' => $address !== '' ? $name.' — '.$address : $name,
            'map_url' => $this->mapUrl($site->value_extra),
        ];
    }

    private function siteTitle(SiteContactInfo $site): string
    {
        $parts = array_filter([
            trim((string) $site->label),
            trim((string) $site->locality),
        ]);

        return $parts !== [] ? implode(' — ', array_unique($parts)) : 'موقع';
    }

    private function mapUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }
}
