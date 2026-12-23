<?php

namespace Tests\Feature\Inventory;

use App\Models\Client;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\MaterialReturnService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StockIssueProjectTest extends TestCase
{
    private int $tenant;

    private User $user;

    private Client $client;

    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = (int) Tenant::query()->value('id');

        // محدود النطاق: يرى فقط المشاريع التي هو عضو فيها
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['work.projects.view', 'warehouses.main.view', 'warehouses.movements.view', 'warehouses.movements.create'])->pluck('id'));
        $this->user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->user->syncRoles([$role->id]);
        $this->user->clearPermissionSlugsCache();
        $this->actingAs($this->user, 'web');

        $this->client = $this->client();
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $this->item = InventoryItem::create(['warehouse_id' => $warehouse->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 20]);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function project(Client $client, bool $member = true, ?int $tenant = null): Project
    {
        $project = Project::create(['tenant_id' => $tenant ?? $this->tenant, 'code' => 'P'.uniqid(), 'name' => 'مشروع', 'client_id' => $client->id, 'status' => 'in_progress', 'start_date' => '2026-10-01']);
        if ($member) {
            $project->teamMembers()->attach($this->user->id);
        }

        return $project;
    }

    private function issue(?int $projectId)
    {
        return $this->post(route('warehouses.movements.store'), [
            'type' => 'out', 'item_id' => $this->item->id, 'quantity' => 4, 'client_id' => $this->client->id, 'project_id' => $projectId,
        ]);
    }

    #[Test]
    public function issue_saves_project_and_reverse_and_return_keep_it(): void
    {
        $project = $this->project($this->client);
        $this->issue($project->id)->assertSessionHasNoErrors();
        $this->issue($project->id)->assertSessionHasNoErrors();
        [$first] = StockMovement::orderBy('id')->get()->all();
        $this->assertSame($project->id, (int) $first->project_id);

        $this->post(route('warehouses.movements.reverse', $first))->assertSessionHasNoErrors();
        $this->assertSame($project->id, (int) StockMovement::where('reference_type', 'stock_movement')->sole()->project_id);

        $service = app(MaterialReturnService::class);
        $return = $service->record($this->client->id, 'جبس', 'م2', 'returned', 2, $this->item->warehouse_id, null);
        $service->update($return, 'returned', 1, $this->item->warehouse_id, null);
        $moves = StockMovement::where('reference_type', $return::class)->get();
        $this->assertCount(3, $moves);
        $this->assertSame([$project->id], $moves->pluck('project_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $this->assertSame(17, $this->item->fresh()->quantity);
    }

    #[Test]
    public function foreign_inaccessible_or_mismatched_project_is_rejected_without_moving_stock(): void
    {
        $other = Tenant::create(['name' => 'other '.uniqid(), 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $bad = [
            $this->project($this->client, tenant: $other->id),
            $this->project($this->client, member: false),
            $this->project($this->client()),
        ];
        foreach ($bad as $project) {
            $this->issue($project->id)->assertSessionHasErrors('project_id');
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(20, $this->item->fresh()->quantity);

        $this->issue(null)->assertSessionHasNoErrors(); // اختياري
        $this->assertNull(StockMovement::sole()->project_id);
    }
}
