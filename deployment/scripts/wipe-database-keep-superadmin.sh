#!/usr/bin/env bash
# إعادة بناء قاعدة البيانات بالكامل مع الإبقاء على حساب السوبر أدمن (نفس البريد ونفس hash كلمة المرور).
# الاستخدام على الخادم فقط: APP_DIR=/var/www/dar-elkhebra bash deployment/scripts/wipe-database-keep-superadmin.sh
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
cd "$APP_DIR"

SNAP="/tmp/dar_elkhebra_sa_snapshot.json"

php artisan tinker --execute="
\$u = \\App\\Models\\User::query()->where('role', 'superadmin')->orderBy('id')->first();
if (! \$u) {
    \$u = \\App\\Models\\User::query()->orderBy('id')->first();
}
if (! \$u) {
    throw new \\RuntimeException('No user row found — cannot preserve superadmin.');
}
\$data = [
    'email' => \$u->email,
    'password' => \$u->password,
    'name' => \$u->name,
    'first_name' => \$u->first_name,
    'last_name' => \$u->last_name,
];
if (\\Illuminate\\Support\\Facades\\Schema::hasColumn('users', 'tenant_id')) {
    \$data['tenant_id'] = \$u->tenant_id;
}
file_put_contents('${SNAP}', json_encode(\$data, JSON_UNESCAPED_UNICODE));
echo 'Snapshot OK: ' . \$u->email . PHP_EOL;
"

echo "==> migrate:fresh (destroys all data)"
php artisan migrate:fresh --force --no-interaction

echo "==> seed RolesAndPermissionsSeeder"
php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction

php artisan tinker --execute="
\$j = json_decode(file_get_contents('${SNAP}'), true, 512, JSON_THROW_ON_ERROR);
\$attrs = [
    'email' => \$j['email'],
    'password' => \$j['password'],
    'name' => \$j['name'] ?? 'Super Admin',
    'first_name' => \$j['first_name'] ?? null,
    'last_name' => \$j['last_name'] ?? null,
    'role' => 'superadmin',
    'status' => 'active',
    'email_verified_at' => now(),
];
if (array_key_exists('tenant_id', \$j) && \$j['tenant_id'] !== null && \\Illuminate\\Support\\Facades\\Schema::hasColumn('users', 'tenant_id')) {
    \$attrs['tenant_id'] = \$j['tenant_id'];
}
\$user = \\App\\Models\\User::createTrusted(\$attrs);
\$role = \\App\\Models\\Role::where('slug', 'superadmin')->firstOrFail();
\$user->syncRoles([\$role->id]);
\$user->clearPermissionSlugsCache();
\\Illuminate\\Support\\Facades\\Cache::forget('app_permission_slugs');
if (class_exists(\\App\\Http\\Middleware\\HandleInertiaRequests::class)) {
    \\App\\Http\\Middleware\\HandleInertiaRequests::forgetAllAuthUserCaches();
}
echo 'Restored superadmin id=' . \$user->id . ' email=' . \$user->email . PHP_EOL;
"

rm -f "${SNAP}"

echo "==> optimize"
php artisan optimize:clear --no-interaction
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache 2>/dev/null || true
php artisan queue:restart 2>/dev/null || true

echo "Done."
