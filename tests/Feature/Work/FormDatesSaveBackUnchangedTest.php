<?php

namespace Tests\Feature\Work;

use App\Models\Roadmap;
use App\Models\Timesheet;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** الصفحة تعيد التاريخ للحفظ كما وصلها، فلا يجوز أن يصلها بوقت UTC (يوم أسبق) أو بصيغة العرض. */
class FormDatesSaveBackUnchangedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->get($url)->assertOk()->viewData('page')), true)['props'];
    }

    #[Test]
    public function timesheet_dates_survive_an_untouched_save(): void
    {
        $this->post('/work/timesheet', ['date' => '2026-12-05', 'due_date' => '2026-12-10', 'hours' => 2, 'status' => 'pending'])->assertSessionHasNoErrors();
        $sheet = Timesheet::firstOrFail();

        $this->put("/work/timesheet/{$sheet->id}", $this->props("/work/timesheet/{$sheet->id}/edit")['timesheet'])->assertSessionHasNoErrors();

        $sheet->refresh();
        $this->assertSame(['2026-12-05', '2026-12-10'], [$sheet->date->toDateString(), $sheet->due_date->toDateString()]);
    }

    #[Test]
    public function roadmap_task_dates_survive_a_status_change(): void
    {
        $this->post('/work/roadmap', ['name' => 'خريطة', 'type' => 'company', 'status' => 'active', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31'])->assertSessionHasNoErrors();
        $roadmap = Roadmap::firstOrFail();
        $url = "/work/roadmap/{$roadmap->id}";
        $this->post("{$url}/tasks", ['name' => 'مهمة', 'status' => 'todo', 'priority' => 'medium', 'start_date' => '2026-08-01', 'due_date' => '2026-08-30'])->assertSessionHasNoErrors();

        $task = $this->props($url)['roadmap']['tasks'][0];
        $this->put("{$url}/tasks/{$task['id']}", ['status' => 'review', 'assignees' => []] + $task)->assertSessionHasNoErrors();
        $this->put($url, $this->props("{$url}/edit")['roadmap'])->assertSessionHasNoErrors();

        $saved = $roadmap->tasks()->firstOrFail();
        $this->assertSame(['review', '2026-08-01', '2026-08-30'], [$saved->status, $saved->start_date->toDateString(), $saved->due_date->toDateString()]);
        $roadmap->refresh();
        $this->assertSame(['2026-07-01', '2026-12-31'], [$roadmap->start_date->toDateString(), $roadmap->end_date->toDateString()]);
    }
}
