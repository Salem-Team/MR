<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\WorkSite;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Finance\FinanceAuditTestCase;

class LocationLinkTest extends FinanceAuditTestCase
{
    private function save(string $link)
    {
        return $this->post('/hr/work-sites', ['name' => $link, 'map_url' => $link, 'radius' => 100]);
    }

    private function assertSaved(string $link, float $lat, float $lng): void
    {
        $this->save($link)->assertSessionHasNoErrors();
        $site = WorkSite::where('name', $link)->sole();
        $this->assertSame([$lat, $lng], [$site->lat, $site->lng], $link);
    }

    public function test_work_site_coordinates_come_from_the_link(): void
    {
        Http::fake();
        $this->assertSaved('https://www.google.com/maps/place/X/@29.1,31.1,17z/data=!3m1!3d30.0444!4d31.2357', 30.0444, 31.2357);
        $this->assertSaved('https://maps.google.com/?q=30.5,31.5', 30.5, 31.5);
        $this->assertSaved('https://www.google.com/maps/dir/?api=1&destination=30.6%2C31.6', 30.6, 31.6);
        $this->assertSaved('https://www.google.com/maps/@-30.7,-31.7,15z', -30.7, -31.7);
        $this->assertSaved('30.8, 31.8', 30.8, 31.8);
        Http::assertNothingSent();

        $this->save('https://www.google.com/maps/place/Cairo')->assertSessionHasErrors('map_url');
        $this->save('95.0, 31.0')->assertSessionHasErrors('lat');
        $this->post('/hr/work-sites', ['name' => 'n', 'radius' => 100])->assertSessionHasErrors(['lat', 'lng']);
    }

    public function test_short_links_are_resolved_from_the_location_header_of_google_hosts_only(): void
    {
        Http::fake([
            'maps.app.goo.gl/ok' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/search/30.1,+31.2?entry=tts']),
            '*' => Http::response('', 404),
        ]);
        $this->assertSaved('https://maps.app.goo.gl/ok', 30.1, 31.2);
        $this->save('https://goo.gl/maps/bad')->assertSessionHasErrors('map_url');
        Http::assertSentCount(2);

        foreach (['https://evil.test/x', 'http://maps.app.goo.gl/ok', 'https://maps.app.goo.gl.evil.test/x', 'https://maps.app.goo.gl@evil.test/x', 'https://goo.gl/other'] as $link) {
            $this->save($link)->assertSessionHasErrors('map_url');
        }
        Http::assertSentCount(2);
    }

    public function test_attendance_location_link_is_saved_and_only_http_is_accepted(): void
    {
        $data = ['user_id' => $this->admin->id, 'date' => now()->toDateString(), 'work_from' => 'remote'];
        $location = ['label' => 'x', 'work_site_id' => null, 'map_url' => 'https://maps.app.goo.gl/abc'];

        foreach (['javascript:alert(1)', 'data:text/html,x', 'ftp://example.com/x'] as $bad) {
            $this->post('/hr/attendance', $data + ['locations' => [['map_url' => $bad] + $location]])
                ->assertSessionHasErrors('locations.0.map_url');
        }
        $this->post('/hr/attendance', $data + ['locations' => [$location]])->assertSessionHasNoErrors();
        $this->assertEquals([$location], Attendance::sole()->locations);
    }
}
