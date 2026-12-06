<?php

namespace Tests\Feature\Exports;

use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تصدير قائمة التذاكر CSV وحماية الضيف.
 */
class TicketsListExportTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin);
        $this->superadmin->forceFill(['tenant_id' => 1])->save();
    }

    #[Test]
    public function guest_cannot_export_tickets(): void
    {
        $response = $this->get(route('tickets.export').'?format=csv');

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function superadmin_downloads_csv_when_tickets_exist(): void
    {
        Ticket::create([
            'tenant_id' => 1,
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Export row',
            'description' => 'Body',
            'requester_id' => $this->superadmin->id,
            'status' => 'open',
            'priority' => 'medium',
            'type' => 'support',
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get(route('tickets.export').'?format=csv');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition', ''));
    }
}
