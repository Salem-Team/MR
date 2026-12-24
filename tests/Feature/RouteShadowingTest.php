<?php

namespace Tests\Feature;

use App\Models\Finance\FiscalPeriod;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteShadowingTest extends TestCase
{
    /** A fixed address registered after "{id}" is never reached and shows "not found". */
    public function test_no_fixed_route_is_hidden_by_an_earlier_parameter(): void
    {
        $hidden = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{') || $route->getDomain()) {
                continue;
            }
            $hit = Route::getRoutes()->match(Request::create('http://localhost/'.$route->uri()));
            if ($hit->uri() !== $route->uri()) {
                $hidden[] = $route->uri().' <= '.$hit->uri();
            }
        }
        $this->assertSame([], $hidden);
    }

    public function test_finance_reports_open_without_any_fiscal_period(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        FiscalPeriod::query()->delete();
        $this->actingAs(User::where('email', 'superadmin@admin.com')->firstOrFail());

        foreach (['income-statement', 'cash-flow', 'project-profitability'] as $report) {
            $this->get("/reports/finance/$report")->assertOk();
            $this->get("/reports/finance/$report?period_id=1")->assertOk();
        }
        foreach (['price-quotes', 'government-invoices'] as $page) {
            $this->get("/finance/$page?sort=amount&direction=asc")->assertOk();
            $this->get("/finance/$page?sort=nope&direction=nope")->assertOk();
        }
        $this->get('/hr/attendance/correction-requests')->assertOk();
        $this->get('/hr/permission-requests/pending')->assertOk();
        $this->get('/hr/permission-requests/statistics')->assertOk();
    }
}
