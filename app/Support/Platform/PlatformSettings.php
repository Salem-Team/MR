<?php

declare(strict_types=1);

namespace App\Support\Platform;

use Illuminate\Support\Facades\DB;

/** Rules the operator sets once for every tenant. Resolve from the container: read once per request or job. */
class PlatformSettings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'grace_days' => 0,
            'warn_days' => 14,
            'notify_tenants' => false,
            'support_phone' => null,
            'support_email' => null,
            'expired_message' => null,
            'suspended_message' => null,
            'default_plan' => 'yearly',
            'default_months' => null,
            'default_modules' => array_keys(config('platform.modules')),
        ];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        // Between a code update and its migration the table is missing; every tenant must stay up on the defaults meanwhile.
        $this->values ??= rescue(
            static fn () => DB::connection('platform')->table('platform_settings')->pluck('value', 'key')->map(static fn ($v) => json_decode((string) $v, true))->all(),
            [],
            false
        );

        return array_intersect_key($this->values, self::defaults()) + self::defaults();
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values): void
    {
        $rows = [];
        foreach (array_intersect_key($values, self::defaults()) as $key => $value) {
            $rows[] = ['key' => $key, 'value' => json_encode($value, JSON_UNESCAPED_UNICODE)];
        }
        DB::connection('platform')->table('platform_settings')->upsert($rows, ['key'], ['value']);
        $this->values = null;
    }

    /** One line for people who need the operator, or null while no contact is set. */
    public function contactLine(): ?string
    {
        $contact = implode(' أو ', array_filter([$this->get('support_phone'), $this->get('support_email')]));

        return $contact === '' ? null : 'للتواصل: '.$contact;
    }
}
