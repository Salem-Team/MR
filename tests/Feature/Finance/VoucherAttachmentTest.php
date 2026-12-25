<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\Voucher;
use App\Models\Finance\VoucherAttachment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VoucherAttachmentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_file_is_attached_downloaded_and_removed_privately(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        $tenant = Tenant::query()->value('id');
        $this->actingAs(User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $tenant]));
        $voucher = Voucher::create(['tenant_id' => $tenant, 'type' => 'payment', 'number' => 1, 'source_type' => 'expense', 'source_id' => 1]);
        $url = "/finance/vouchers/{$voucher->id}/attachments";

        $this->post($url, ['file' => UploadedFile::fake()->create('a.exe', 10)])->assertSessionHasErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->create('فاتورة.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $file = VoucherAttachment::sole();
        Storage::disk('local')->assertExists($file->file_path);
        $this->get("{$url}/{$file->id}")->assertOk()->assertDownload();

        $this->actingAs(User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $tenant]));
        $this->getJson("{$url}/{$file->id}")->assertForbidden();

        $this->actingAs(User::where('role', 'superadmin')->firstOrFail());
        $this->delete("{$url}/{$file->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->file_path);
        $this->assertSame(0, VoucherAttachment::count());
    }
}
