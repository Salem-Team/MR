<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientMaterial;
use App\Models\CrmOption;
use App\Models\Tenant;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
    }

    private function client(?int $tenantId = null): Client
    {
        return Client::create(['tenant_id' => $tenantId ?? Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    #[Test]
    public function current_assignment_is_the_open_row(): void
    {
        $client = $this->client();
        $tid = $client->tenant_id;
        ClientAssignment::create(['tenant_id' => $tid, 'client_id' => $client->id, 'stage' => 'data', 'assigned_at' => now()->subDay(), 'completed_at' => now()]);
        $open = ClientAssignment::create(['tenant_id' => $tid, 'client_id' => $client->id, 'stage' => 'booking', 'assigned_at' => now(), 'meta' => ['sent_to_client' => true]]);

        $this->assertSame($open->id, $client->currentAssignment->id);
        $this->assertCount(2, $client->assignments);
        $this->assertTrue($open->fresh()->meta['sent_to_client']);
    }

    #[Test]
    public function materials_scoped_to_tenant(): void
    {
        $client = $this->client();
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other-'.uniqid()]);
        $otherClient = $this->client($other->id);
        ClientMaterial::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'name' => 'رخام', 'quantity' => 10, 'unit' => 'م2', 'availability' => 'available']);
        ClientMaterial::create(['tenant_id' => $other->id, 'client_id' => $otherClient->id, 'name' => 'خشب', 'quantity' => 5, 'unit' => 'م2', 'availability' => 'available']);

        $this->actingAs(User::factory()->create(['tenant_id' => $client->tenant_id]));

        $this->assertSame(['رخام'], ClientMaterial::pluck('name')->all());
        $this->assertCount(1, $client->materials);
    }

    #[Test]
    public function missing_qty_is_quantity_minus_available(): void
    {
        $m = new ClientMaterial(['quantity' => 10, 'available_qty' => 4]);
        $this->assertSame(6.0, $m->missingQty());
    }

    #[Test]
    public function user_areas_cast_and_area_option_type(): void
    {
        $user = User::factory()->create();
        $this->assertSame([], $user->fresh()->areas);
        $user->update(['areas' => ['التجمع']]);
        $this->assertSame(['التجمع'], $user->fresh()->areas);
        $this->assertSame([], CrmOption::DEFAULTS['area']);
        $this->assertArrayHasKey('area', CrmOption::TYPES);
    }
}
