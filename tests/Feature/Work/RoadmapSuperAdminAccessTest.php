<?php

namespace Tests\Feature\Work;

use App\Models\Roadmap;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تأكيد أن السوبر أدمن يمر على مسارات خارطة الطريق (عرض / إنشاء / تعديل / حذف)
 * عبر Gate::before وصلاحيات work.roadmap.* المستقلة.
 */
class RoadmapSuperAdminAccessTest extends TestCase
{
    #[Test]
    public function superadmin_can_crud_roadmap_web_routes(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($user);

        $this->get('/work/roadmap')->assertOk();

        $this->get('/work/roadmap/create')->assertOk();

        $this->post('/work/roadmap', [
            'name' => 'خارطة اختبار سوبر أدمن',
            'description' => null,
            'type' => 'company',
            'project_id' => null,
            'status' => 'draft',
            'start_date' => '2026-01-01',
            'end_date' => null,
        ])->assertRedirect();

        $roadmap = Roadmap::query()->where('name', 'خارطة اختبار سوبر أدمن')->first();
        $this->assertNotNull($roadmap);

        $this->get("/work/roadmap/{$roadmap->id}")->assertOk();
        $this->get("/work/roadmap/{$roadmap->id}/edit")->assertOk();

        $this->put("/work/roadmap/{$roadmap->id}", [
            'name' => 'خارطة محدثة',
            'description' => null,
            'type' => 'company',
            'project_id' => null,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ])->assertRedirect();

        $this->assertDatabaseHas('roadmaps', [
            'id' => $roadmap->id,
            'name' => 'خارطة محدثة',
        ]);

        $this->delete("/work/roadmap/{$roadmap->id}")->assertRedirect();
        $this->assertSoftDeleted('roadmaps', ['id' => $roadmap->id]);
    }
}
