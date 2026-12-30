<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Finance\FinanceAuditTestCase;
use ZipArchive;

class HrCvParseTest extends FinanceAuditTestCase
{
    private const URL = '/hr/recruitment/applicants/parse-cv';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['slug' => 'hr.recruitment.manage'], ['name' => 'm', 'module' => 'hr']);
        Permission::firstOrCreate(['slug' => 'hr.recruitment.view'], ['name' => 'v', 'module' => 'hr']);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    private function actingWith(array $slugs): void
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');
    }

    private function upload(UploadedFile $file)
    {
        return $this->post(self::URL, ['cv' => $file], ['Accept' => 'application/json']);
    }

    private function docx(string ...$lines): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<w:document><w:body>'.implode('', array_map(fn ($l) => "<w:p><w:r><w:t>{$l}</w:t></w:r></w:p>", $lines)).'</w:body></w:document>');
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('cv.docx', $content);
    }

    public function test_requires_create_applicant_permission(): void
    {
        $this->actingWith(['hr.recruitment.view']);
        $this->upload($this->docx('Name: Sara Ali'))->assertForbidden();
    }

    public function test_reads_docx_without_storing_it(): void
    {
        $this->actingWith(['hr.recruitment.view', 'hr.recruitment.manage']);
        $this->upload($this->docx('الاسم: أحمد سمير', 'الهاتف: 01234567890', 'النوع', 'ذكر'))
            ->assertOk()
            ->assertExactJson(['fields' => ['name' => 'أحمد سمير', 'phone' => '01234567890', 'gender' => 'male']]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_reads_text_pdf(): void
    {
        $this->actingWith(['hr.recruitment.view', 'hr.recruitment.manage']);
        $pdf = Pdf::loadHTML('<p>Sara Ali Hassan</p><p>Mobile 01098765432</p><p>Gender: Female</p>')->output();
        $this->upload(UploadedFile::fake()->createWithContent('cv.pdf', $pdf))
            ->assertOk()
            ->assertJsonPath('fields.phone', '01098765432')
            ->assertJsonPath('fields.gender', 'female');
    }

    public function test_corrupt_empty_and_wrong_type_files_give_422(): void
    {
        $this->actingWith(['hr.recruitment.view', 'hr.recruitment.manage']);
        $this->upload(UploadedFile::fake()->createWithContent('cv.pdf', '%PDF-1.4 broken'))->assertStatus(422)->assertJsonStructure(['message']);
        $this->upload(UploadedFile::fake()->createWithContent('cv.docx', 'not a zip'))->assertStatus(422)->assertJsonStructure(['message']);
        $this->upload($this->docx(''))->assertStatus(422)->assertJsonStructure(['message']);
        $this->upload(UploadedFile::fake()->create('cv.doc', 10, 'application/msword'))->assertStatus(422);
        $this->upload(UploadedFile::fake()->create('cv.pdf', 6000, 'application/pdf'))->assertStatus(422);
    }
}
