<?php

namespace Tests\Feature;

use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrRecruitmentTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        // يعمل قبل وبعد إضافة require في routes/web.php
        if (! Route::has('hr.recruitment.openings.index')) {
            Route::middleware(['web', 'auth:web'])->prefix('hr')->name('hr.')->group(base_path('routes/hr_recruitment.php'));
            Route::getRoutes()->refreshNameLookups();
        }
        foreach (['hr.recruitment.view', 'hr.recruitment.manage'] as $slug) {
            Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'hr']);
            // قبل إضافة الصلاحيتين لـ config/permissions_modules.php لا يوجد Gate لهما
            \Illuminate\Support\Facades\Gate::define($slug, fn (User $u) => $u->hasPermission($slug));
        }
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function opening(array $extra = []): JobOpening
    {
        return JobOpening::create($extra + ['title' => 'مهندس موقع', 'status' => 'open']);
    }

    private function applicant(JobOpening $opening, array $extra = []): JobApplicant
    {
        return JobApplicant::create($extra + ['job_opening_id' => $opening->id, 'name' => 'أحمد', 'phone' => '01000000000']);
    }

    private function postApplicant(JobOpening $opening, array $extra = [])
    {
        return $this->post('/hr/recruitment/applicants', $extra + [
            'job_opening_id' => $opening->id, 'name' => 'أحمد', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ]);
    }

    public function test_recruitment_requires_permission(): void
    {
        $applicant = $this->applicant($this->opening(), ['cv_path' => 'recruitment/cv/a.pdf']);
        Storage::disk('local')->put('recruitment/cv/a.pdf', 'x');

        $this->actingAs($this->userWith([]), 'web');
        $this->getJson('/hr/recruitment/openings')->assertForbidden();
        $this->getJson('/hr/recruitment/applicants')->assertForbidden();
        $this->getJson("/hr/recruitment/applicants/{$applicant->id}")->assertForbidden();
        $this->getJson("/hr/recruitment/applicants/{$applicant->id}/cv")->assertForbidden();

        $this->actingAs($this->userWith(['hr.recruitment.view']), 'web');
        $this->get('/hr/recruitment/openings')->assertOk();
        $this->get("/hr/recruitment/applicants/{$applicant->id}")->assertOk();
        $this->get("/hr/recruitment/applicants/{$applicant->id}/cv")->assertOk()->assertDownload();
        $this->postJson('/hr/recruitment/applicants', [])->assertForbidden();
        $this->postJson('/hr/recruitment/openings', ['title' => 'x', 'status' => 'open'])->assertForbidden();
        $this->putJson("/hr/recruitment/openings/{$applicant->job_opening_id}", ['title' => 'x', 'status' => 'open'])->assertForbidden();
        $this->putJson("/hr/recruitment/applicants/{$applicant->id}/status", ['status' => 'hired'])->assertForbidden();
    }

    public function test_create_opening_and_applicant(): void
    {
        $this->actingAs($this->userWith(['hr.recruitment.view', 'hr.recruitment.manage']), 'web');
        $this->post('/hr/recruitment/openings', ['title' => 'محاسب', 'status' => 'open'])->assertSessionHasNoErrors();
        $opening = JobOpening::where('title', 'محاسب')->firstOrFail();
        $this->assertSame((int) $this->tenant, (int) $opening->tenant_id);

        $this->postApplicant($opening, ['cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $applicant = JobApplicant::firstOrFail();
        $this->assertSame('new', $applicant->status);
        Storage::disk('local')->assertExists($applicant->cv_path);

        $this->put("/hr/recruitment/openings/{$opening->id}", ['title' => 'محاسب', 'status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $opening->fresh()->status);
    }

    public function test_status_change_is_logged(): void
    {
        $applicant = $this->applicant($this->opening());

        $this->put("/hr/recruitment/applicants/{$applicant->id}/status", ['status' => 'interview', 'note' => 'الأحد'])
            ->assertSessionHasNoErrors();
        $this->put("/hr/recruitment/applicants/{$applicant->id}/status", ['status' => 'interview']);
        $this->put("/hr/recruitment/applicants/{$applicant->id}/status", ['status' => 'bogus'])->assertSessionHasErrors('status');

        $this->assertSame('interview', $applicant->fresh()->status);
        $this->assertSame(1, $applicant->statusLogs()->count());
        $this->assertDatabaseHas('job_applicant_status_logs', [
            'applicant_id' => $applicant->id, 'from' => 'new', 'to' => 'interview', 'note' => 'الأحد', 'user_id' => $this->admin->id,
        ]);
    }

    public function test_cannot_add_applicant_to_closed_or_other_tenant_opening(): void
    {
        $this->postApplicant($this->opening(['status' => 'closed']))->assertSessionHasErrors('job_opening_id');

        $other = Tenant::create(['name' => 'B', 'slug' => 'b'.uniqid()]);
        $foreign = $this->opening(['tenant_id' => $other->id]);
        $this->postApplicant($foreign)->assertSessionHasErrors('job_opening_id');
        $this->put("/hr/recruitment/openings/{$foreign->id}", ['title' => 'x', 'status' => 'open'])->assertNotFound();

        $this->assertSame(0, JobApplicant::withoutTenantScope()->count());
    }

    public function test_cv_rejects_executable_and_oversize_and_is_not_public(): void
    {
        $opening = $this->opening();

        $this->postApplicant($opening, ['cv' => UploadedFile::fake()->createWithContent('cv.php', '<?php echo 1;')])
            ->assertSessionHasErrors('cv');
        $this->postApplicant($opening, ['cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('cv');
        $this->postApplicant($opening, ['cv' => UploadedFile::fake()->create('cv.pdf', 5121, 'application/pdf')])
            ->assertSessionHasErrors('cv');
        $this->assertSame(0, JobApplicant::count());

        $this->postApplicant($opening, ['cv' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')]);
        $applicant = JobApplicant::firstOrFail();
        Storage::disk('public')->assertMissing($applicant->cv_path);
        $this->assertArrayNotHasKey('cv_path', $applicant->toArray());
    }

    public function test_applicants_filter_by_opening_and_status(): void
    {
        $a = $this->opening();
        $b = $this->opening();
        $wanted = $this->applicant($a, ['status' => 'offer']);
        $this->applicant($a);
        $this->applicant($b, ['status' => 'offer']);

        $this->get("/hr/recruitment/applicants?job_opening_id={$a->id}&status=offer")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('HR/Recruitment/Applicants')
                ->has('applicants.data', 1)
                ->where('applicants.data.0.id', $wanted->id));
    }
}
