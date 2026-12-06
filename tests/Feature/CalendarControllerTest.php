<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature Test: Calendar Controller
 *
 * Tests Calendar module functionality and integration.
 * Requires roles/permissions so calendar.view, calendar.create, etc. are available.
 */
class CalendarControllerTest extends TestCase
{
    protected $user;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
        ]);
        $this->admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $staffRole = \App\Models\Role::where('slug', 'staff')->first();
        $adminRole = \App\Models\Role::where('slug', 'admin')->first();
        if ($staffRole) {
            // staff bundle includes calendar.create/edit for create/update coverage
            $this->user->syncRoles([$staffRole->id]);
            $this->user->forceFill(['role' => 'staff'])->saveQuietly();
            $this->user->clearPermissionSlugsCache();
        }
        if ($adminRole) {
            $this->admin->syncRoles([$adminRole->id]);
            $this->admin->clearPermissionSlugsCache();
        }
    }

    /**
     * Test calendar index page
     */
    #[Test]
    public function test_calendar_index_page()
    {
        // Arrange
        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        // Act
        $response = $this->actingAs($this->user)->get('/calendar');

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Calendar', ['events']);
    }

    /**
     * Test create calendar event
     */
    #[Test]
    public function test_create_calendar_event()
    {
        // Arrange
        $eventData = [
            'title' => 'New Meeting',
            'description' => 'Test meeting description',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay()->format('Y-m-d H:i'),
            'end_date' => Carbon::now()->addDay()->addHour()->format('Y-m-d H:i'),
            'color' => '#997B1B',
            'all_day' => false,
            'is_public' => true,
        ];

        // Act
        $response = $this->actingAs($this->user)->post('/calendar', $eventData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('calendar_events', [
            'title' => 'New Meeting',
            'user_id' => $this->user->id,
        ]);
    }

    /**
     * Test update calendar event
     */
    #[Test]
    public function test_update_calendar_event()
    {
        // Arrange
        $event = CalendarEvent::create([
            'title' => 'Original Title',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        $updateData = [
            'title' => 'Updated Title',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay()->format('Y-m-d H:i'),
            'end_date' => Carbon::now()->addDay()->addHour()->format('Y-m-d H:i'),
        ];

        // Act
        $response = $this->actingAs($this->user)->put("/calendar/{$event->id}", $updateData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'title' => 'Updated Title',
        ]);
    }

    /**
     * Test delete calendar event (admin has calendar.delete; employee does not)
     */
    #[Test]
    public function test_delete_calendar_event()
    {
        // Arrange - event owned by admin so they can delete it
        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->admin->id,
        ]);

        // Act - admin has calendar.delete permission
        $response = $this->actingAs($this->admin)->delete("/calendar/{$event->id}");

        // Assert
        $response->assertRedirect();
        $this->assertSoftDeleted('calendar_events', [
            'id' => $event->id,
        ]);
    }

    /**
     * Test get events API
     */
    #[Test]
    public function test_get_events_api()
    {
        // Arrange
        $start = Carbon::now()->startOfMonth();
        $end = Carbon::now()->endOfMonth();

        CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => $start->copy()->addDay(),
            'end_date' => $start->copy()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        // Act - query params in URL
        $response = $this->actingAs($this->user)->get('/calendar/events?start='.$start->format('Y-m-d').'&end='.$end->format('Y-m-d'));

        // Assert
        $response->assertStatus(200);
        $response->assertJsonStructure([
            '*' => ['id', 'title', 'start', 'end'],
        ]);
    }

    /**
     * التقويم مع معاملات الاستعلام (month, year, view) يعيد 200 ويدرج filters في الـ props
     * للتأكد من أن تغيير الشهر/السنة في الواجهة لا يسبب أخطاء (Invalid time value)
     */
    #[Test]
    public function test_calendar_index_with_month_year_view_query_params(): void
    {
        $response = $this->actingAs($this->user)->get('/calendar?month=3&year=2026&view=month');

        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Calendar', ['events', 'filters', 'filters.year', 'filters.month', 'filters.view']);
        $this->assertInertiaPropPathEquals($response, 'filters.view', 'month');
    }

    /**
     * التقويم يقبل month/year كسلسلة من الـ URL (كما يحدث من query string) ولا يعيد 500
     */
    #[Test]
    public function test_calendar_index_accepts_string_month_year(): void
    {
        $response = $this->actingAs($this->user)->get('/calendar?month=12&year=2025&view=month');

        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Calendar', ['filters']);
    }

    /**
     * التقويم يعيد بيانات صحيحة عند طلب شهر في حدود السنة (يناير / ديسمبر)
     */
    #[Test]
    public function test_calendar_index_boundary_months(): void
    {
        $jan = $this->actingAs($this->user)->get('/calendar?month=1&year=2026&view=month');
        $jan->assertStatus(200);
        $this->assertInertiaLike($jan, 'Calendar', ['filters']);

        $dec = $this->actingAs($this->user)->get('/calendar?month=12&year=2026&view=month');
        $dec->assertStatus(200);
        $this->assertInertiaLike($dec, 'Calendar', ['filters']);
    }

    /**
     * مواعيد متابعة العملاء (follow_up_at) تظهر في التقويم الموحد كمصدر crm.
     */
    #[Test]
    public function test_calendar_includes_crm_client_follow_up(): void
    {
        $at = Carbon::now()->addDays(5)->startOfMinute();
        $tenantId = Tenant::query()->orderBy('id')->value('id');
        $this->assertNotNull($tenantId, 'Seeded tenant required for tenant scope');

        $client = Client::create([
            'tenant_id' => $tenantId,
            'name' => 'شركة متابعة',
            'email' => 'crm-cal-'.uniqid('', true).'@example.test',
            'status' => 'active',
            'follow_up_at' => $at,
        ]);

        $response = $this->actingAs($this->admin)->get(sprintf(
            '/calendar?year=%d&month=%d&view=month',
            $at->year,
            $at->month
        ));

        $response->assertStatus(200);
        $html = html_entity_decode($response->getContent());
        $this->assertStringContainsString('crm_followup_'.$client->id, $html);
        $this->assertStringContainsString('"source_module":"crm"', $html);
    }
}
