<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientRequirementFilesTest extends TestCase
{
    #[Test]
    public function requirement_files_upload_and_appear_in_client_documents(): void
    {
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Storage::fake('public');

        $role = Role::create(['name' => 'req', 'slug' => 'req', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['clients.view', 'clients.edit'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        $client = Client::create(['tenant_id' => $user->tenant_id, 'name' => 'عميل', 'email' => 'req@example.com', 'status' => 'prospect']);
        $url = route('clients.documents.upload', $client);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $files = ['2d' => 'plan.dwg', '3d' => 'model.glb', 'فيديو' => 'tour.mp4', 'رسم كروكي' => 'sketch.jpg', 'صور' => 'site.webp', 'بطاقة معاينة' => 'card.pdf'];

        foreach ($files as $type => $name) {
            $this->post($url, ['file' => UploadedFile::fake()->create($name, 20000), 'file_type' => $type], $headers)
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        // لا امتدادات تنفيذية، ولا فيديو خارج أنواع المتطلبات، ولا تجاوز للحد
        foreach (['x.html', 'x.svg', 'x.php', 'x.js'] as $bad) {
            $this->post($url, ['file' => UploadedFile::fake()->create($bad, 1), 'file_type' => 'صور'], $headers)->assertJsonValidationErrors('file');
        }
        $this->post($url, ['file' => UploadedFile::fake()->create('tour.mp4', 1)], $headers)->assertJsonValidationErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->create('big.mp4', config('uploads.max_file_kb') + 1), 'file_type' => 'فيديو'], $headers)->assertJsonValidationErrors('file');

        $documents = $this->get(route('clients.show', $client), $headers)->assertOk()->json('props.documents');
        $this->assertEqualsCanonicalizing(ClientDocument::REQUIREMENT_TYPES, array_column($documents, 'file_type'));
    }
}
