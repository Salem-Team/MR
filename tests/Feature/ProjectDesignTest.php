<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\ProjectDesignStage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectDesignTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
        $this->tenant = (int) \App\Models\Tenant::query()->value('id');
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([\App\Models\Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
    }

    protected function tearDown(): void
    {
        Client::$skipJourneyStart = false;
        parent::tearDown();
    }

    private function project(): Project
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);

        return Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => uniqid('P'), 'start_date' => now()]);
    }

    public function test_saves_status_assignee_and_date(): void
    {
        $project = $this->project();

        $this->put("/projects/{$project->id}/design/design_2d", ['status' => 'in_progress', 'assignee_id' => $this->admin->id, 'due_date' => '2027-01-15'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $row = ProjectDesignStage::where('project_id', $project->id)->sole();
        $this->assertSame(['in_progress', $this->admin->id, '2027-01-15'], [$row->status, $row->assignee_id, $row->due_date->toDateString()]);

        $outsider = User::factory()->create(['tenant_id' => \App\Models\Tenant::create(['name' => 'x', 'slug' => 'x'])->id]);
        $this->put("/projects/{$project->id}/design/design_2d", ['assignee_id' => $outsider->id])->assertSessionHasErrors('assignee_id');
    }

    public function test_uploads_and_deletes_files_apart_from_general_attachments(): void
    {
        $project = $this->project();

        $this->post("/projects/{$project->id}/design/measurements/files", ['files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ProjectAttachment::where('design_type', 'measurements')->count());
        $this->assertSame(0, $project->attachments()->count());
        $file = ProjectAttachment::first();
        Storage::disk('local')->assertExists($file->file_path);

        $this->delete("/projects/{$this->project()->id}/attachments/{$file->id}")->assertNotFound();
        $this->delete("/projects/{$project->id}/attachments/{$file->id}")->assertRedirect();
        Storage::disk('local')->assertMissing($file->file_path);
        $this->assertModelMissing($file);
    }

    public function test_user_without_edit_permission_is_forbidden(): void
    {
        $project = $this->project();
        $this->actingAs(User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]), 'web');

        $this->putJson("/projects/{$project->id}/design/design_2d", ['status' => 'done'])->assertForbidden();
        $this->postJson("/projects/{$project->id}/design/design_2d/files", ['files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertForbidden();
        $this->assertSame(0, ProjectDesignStage::count() + ProjectAttachment::count());
    }

    public function test_client_2d_file_and_completed_stage_show(): void
    {
        $project = $this->project();
        ClientDocument::create(['tenant_id' => $this->tenant, 'client_id' => $project->client_id, 'name' => 'مسقط', 'filename' => 'p.pdf', 'original_filename' => 'p.pdf', 'file_path' => 'clients/documents/p.pdf', 'file_size' => 100, 'mime_type' => 'application/pdf', 'file_type' => '2d', 'uploaded_by' => $this->admin->id]);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $project->client_id, 'stage' => 'design2d', 'user_id' => $this->admin->id, 'assigned_at' => now(), 'completed_at' => now()]);

        $this->get("/projects/{$project->id}")->assertInertia(fn (Assert $page) => $page
            ->where('design.0.client_files.0.name', 'مسقط')
            ->where('design.0.effective_status', 'done')
            ->where('design.1.effective_status', 'not_started'));

        $this->put("/projects/{$project->id}/design/design_2d", ['status' => 'in_progress']);
        $this->get("/projects/{$project->id}")->assertInertia(fn (Assert $page) => $page->where('design.0.effective_status', 'in_progress'));
    }
}
