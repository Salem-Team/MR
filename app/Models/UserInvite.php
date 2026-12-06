<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserInvite extends Model
{
    protected $fillable = [
        'email',
        'token_hash',
        'expires_at',
        'created_by',
        'used_at',
        'tenant_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array{invite: self, plain_token: string}
     */
    public static function issue(?string $email, ?int $createdByUserId, ?int $tenantId = null, ?int $expiryHours = null): array
    {
        $plain = Str::random(64);
        $hours = $expiryHours ?? (int) config('security.invite_expiry_hours', 168);
        $invite = self::query()->create([
            'email' => $email !== null ? strtolower(trim($email)) : null,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addHours(max(1, $hours)),
            'created_by' => $createdByUserId,
            'tenant_id' => $tenantId,
        ]);

        return ['invite' => $invite, 'plain_token' => $plain];
    }

    public static function findValidByPlainToken(string $plainToken): ?self
    {
        $hash = hash('sha256', $plainToken);

        return self::query()
            ->where('token_hash', $hash)
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->first();
    }

    public function markUsed(): void
    {
        $this->forceFill(['used_at' => now()])->save();
    }
}
