<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Appreciation;
use App\Models\Asset;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Custody;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Estimate;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\PriceQuote;
use App\Models\Finance\Proposal;
use App\Models\Finance\Reconciliation;
use App\Models\InventoryItem;
use App\Models\KPI;
use App\Models\LandingContact;
use App\Models\LandingStat;
use App\Models\LandingTrustedPartner;
use App\Models\Leave;
use App\Models\ObservabilityErrorLog;
use App\Models\PermissionRequest;
use App\Models\Project;
use App\Models\QrCode;
use App\Models\Roadmap;
use App\Models\Role;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\Shift;
use App\Models\ShortLeaveRequest;
use App\Models\SiteContactInfo;
use App\Models\SiteService;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * يصدّر مسارات GET ذات معاملات لـ Playwright باستخدام أول صف متاح في قاعدة البيانات.
 *
 * تشغيل بعد migrate + seed (مثلاً UserSeeder + بيانات تجريبية): php artisan qa:export-e2e-parameterized-paths
 */
class ExportQaE2EParameterizedPathsCommand extends Command
{
    protected $signature = 'qa:export-e2e-parameterized-paths
                            {--output=tests/e2e/data/superadmin-parameterized-paths.json : JSON output path relative to base path}';

    protected $description = 'Export resolved GET URLs with route parameters for superadmin E2E (Playwright)';

    public function handle(): int
    {
        $rel = (string) $this->option('output');
        $path = base_path($rel);
        File::ensureDirectoryExists(dirname($path));

        $urls = [];

        foreach ($this->routeFactories() as $name => $factory) {
            if (! Route::has($name)) {
                continue;
            }
            try {
                $params = $factory();
            } catch (\Throwable) {
                continue;
            }
            if ($params === null) {
                continue;
            }
            try {
                $urls[] = route($name, $params, false);
            } catch (\Throwable) {
                continue;
            }
        }

        $urls = array_values(array_unique($urls));
        sort($urls);

        File::put($path, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");

        $this->info('Wrote '.count($urls).' URLs to '.$rel);

        return self::SUCCESS;
    }

    /**
     * @return array<string, callable(): ?array<string, int|string|\Illuminate\Database\Eloquent\Model>>
     */
    private function routeFactories(): array
    {
        $uid = fn () => User::query()->value('id');
        $superId = fn () => User::query()->where('email', 'superadmin@admin.com')->value('id')
            ?? User::query()->value('id');

        return [
            'pages.user-profile.tab' => fn () => ['tab' => 'account'],

            'user.show' => function () use ($uid) {
                $id = $uid();

                return $id ? ['id' => $id] : null;
            },
            'user-access.edit' => function () use ($superId) {
                $id = $superId();

                return $id ? ['user' => $id] : null;
            },
            'hr.user-access.edit' => function () use ($superId) {
                $id = $superId();

                return $id ? ['user' => $id] : null;
            },

            'roles.show' => fn () => ($r = Role::query()->value('id')) ? ['role' => $r] : null,
            'roles.edit' => fn () => ($r = Role::query()->value('id')) ? ['role' => $r] : null,

            'clients.show' => fn () => ($c = Client::query()->value('id')) ? ['client' => $c] : null,
            'clients.edit' => fn () => ($c = Client::query()->value('id')) ? ['client' => $c] : null,
            'clients.export-client' => fn () => ($c = Client::query()->value('id')) ? ['client' => $c] : null,

            'work.contracts.show' => fn () => ($c = Contract::query()->value('id')) ? ['contract' => $c] : null,
            'work.contracts.edit' => fn () => ($c = Contract::query()->value('id')) ? ['contract' => $c] : null,
            'work.contracts.print' => fn () => ($c = Contract::query()->value('id')) ? ['contract' => $c] : null,
            'work.contracts.activities' => fn () => ($c = Contract::query()->value('id')) ? ['contract' => $c] : null,

            'work.projects.show' => fn () => ($p = Project::query()->value('id')) ? ['project' => $p] : null,
            'work.projects.edit' => fn () => ($p = Project::query()->value('id')) ? ['project' => $p] : null,
            'work.projects.chat.messages.index' => fn () => ($p = Project::query()->value('id')) ? ['project' => $p] : null,

            'work.tasks.show' => fn () => ($t = Task::query()->value('id')) ? ['task' => $t] : null,
            'work.tasks.edit' => fn () => ($t = Task::query()->value('id')) ? ['task' => $t] : null,

            'work.timesheet.show' => fn () => ($t = Timesheet::query()->value('id')) ? ['timesheet' => $t] : null,
            'work.timesheet.edit' => fn () => ($t = Timesheet::query()->value('id')) ? ['timesheet' => $t] : null,

            'work.roadmap.show' => fn () => ($r = Roadmap::query()->value('id')) ? ['roadmap' => $r] : null,
            'work.roadmap.edit' => fn () => ($r = Roadmap::query()->value('id')) ? ['roadmap' => $r] : null,

            'hr.employees.show' => function () {
                $id = User::query()->whereHrEmployeesRoster()->value('id');

                return $id ? ['employee' => $id] : null;
            },
            'hr.employees.edit' => function () {
                $id = User::query()->whereHrEmployeesRoster()->value('id');

                return $id ? ['employee' => $id] : null;
            },

            'hr.departments.show' => fn () => ($d = Department::query()->value('id')) ? ['department' => $d] : null,
            'hr.departments.edit' => fn () => ($d = Department::query()->value('id')) ? ['department' => $d] : null,

            'hr.designations.show' => fn () => ($d = Designation::query()->value('id')) ? ['designation' => $d] : null,
            'hr.designations.edit' => fn () => ($d = Designation::query()->value('id')) ? ['designation' => $d] : null,

            'hr.shifts.show' => fn () => ($s = Shift::query()->value('id')) ? ['shift' => $s] : null,
            'hr.shifts.edit' => fn () => ($s = Shift::query()->value('id')) ? ['shift' => $s] : null,

            'hr.leaves.show' => fn () => ($l = Leave::query()->value('id')) ? ['leave' => $l] : null,
            'hr.leaves.edit' => fn () => ($l = Leave::query()->value('id')) ? ['leave' => $l] : null,

            'hr.attendance.show' => fn () => ($a = Attendance::query()->value('id')) ? ['attendance' => $a] : null,
            'hr.attendance.edit' => fn () => ($a = Attendance::query()->value('id')) ? ['attendance' => $a] : null,

            'hr.appreciations.show' => fn () => ($a = Appreciation::query()->value('id')) ? ['appreciation' => $a] : null,
            'hr.appreciations.edit' => fn () => ($a = Appreciation::query()->value('id')) ? ['appreciation' => $a] : null,

            'hr.permission-requests.show' => fn () => ($p = PermissionRequest::query()->value('id')) ? ['permission_request' => $p] : null,
            'hr.permission-requests.edit' => fn () => ($p = PermissionRequest::query()->value('id')) ? ['permission_request' => $p] : null,

            'hr.short-leave-requests.show' => fn () => ($s = ShortLeaveRequest::query()->value('id')) ? ['short_leave_request' => $s] : null,
            'hr.short-leave-requests.edit' => fn () => ($s = ShortLeaveRequest::query()->value('id')) ? ['short_leave_request' => $s] : null,

            'hr.salary-advance-requests.show' => fn () => ($s = SalaryAdvanceRequest::query()->value('id')) ? ['salary_advance_request' => $s] : null,
            'hr.salary-advance-requests.edit' => fn () => ($s = SalaryAdvanceRequest::query()->value('id')) ? ['salary_advance_request' => $s] : null,

            'hr.salaries.show' => fn () => ($s = Salary::query()->value('id')) ? ['salary' => $s] : null,
            'hr.salaries.edit' => fn () => ($s = Salary::query()->value('id')) ? ['salary' => $s] : null,

            'hr.salaries.user-history' => function () use ($uid) {
                $id = $uid();

                return $id ? ['user' => $id] : null;
            },
            'hr.salaries.department-summary' => fn () => ($d = Department::query()->value('id')) ? ['department' => $d] : null,

            'finance.chart-of-accounts.show' => fn () => ($c = ChartOfAccount::query()->value('id')) ? ['chart_of_account' => $c] : null,
            'finance.chart-of-accounts.edit' => fn () => ($c = ChartOfAccount::query()->value('id')) ? ['chart_of_account' => $c] : null,

            'finance.journal-entries.show' => fn () => ($j = JournalEntry::query()->value('id')) ? ['journal_entry' => $j] : null,
            'finance.journal-entries.edit' => fn () => ($j = JournalEntry::query()->value('id')) ? ['journal_entry' => $j] : null,

            'finance.invoices.show' => fn () => ($i = Invoice::query()->value('id')) ? ['invoice' => $i] : null,
            'finance.invoices.edit' => fn () => ($i = Invoice::query()->value('id')) ? ['invoice' => $i] : null,
            'finance.invoices.export' => fn () => ($i = Invoice::query()->value('id')) ? ['invoice' => $i] : null,

            'finance.payments.show' => fn () => ($p = Payment::query()->value('id')) ? ['payment' => $p] : null,
            'finance.payments.edit' => fn () => ($p = Payment::query()->value('id')) ? ['payment' => $p] : null,

            'finance.expenses.show' => fn () => ($e = Expense::query()->value('id')) ? ['expense' => $e] : null,
            'finance.expenses.edit' => fn () => ($e = Expense::query()->value('id')) ? ['expense' => $e] : null,

            'finance.bank-accounts.show' => fn () => ($b = BankAccount::query()->value('id')) ? ['bank_account' => $b] : null,
            'finance.bank-accounts.edit' => fn () => ($b = BankAccount::query()->value('id')) ? ['bank_account' => $b] : null,

            'finance.credit-notes.show' => fn () => Schema::hasTable('credit_notes') && ($c = CreditNote::query()->value('id')) ? ['credit_note' => $c] : null,
            'finance.credit-notes.edit' => fn () => Schema::hasTable('credit_notes') && ($c = CreditNote::query()->value('id')) ? ['credit_note' => $c] : null,
            'finance.credit-notes.export' => fn () => Schema::hasTable('credit_notes') && ($c = CreditNote::query()->value('id')) ? ['creditNote' => $c] : null,

            'finance.price-quotes.show' => fn () => ($p = PriceQuote::query()->value('id')) ? ['price_quote' => $p] : null,
            'finance.price-quotes.edit' => fn () => ($p = PriceQuote::query()->value('id')) ? ['price_quote' => $p] : null,

            'finance.proposals.show' => fn () => ($p = Proposal::query()->value('id')) ? ['proposal' => $p] : null,
            'finance.proposals.edit' => fn () => ($p = Proposal::query()->value('id')) ? ['proposal' => $p] : null,

            'finance.estimates.show' => fn () => ($e = Estimate::query()->value('id')) ? ['estimate' => $e] : null,
            'finance.estimates.edit' => fn () => ($e = Estimate::query()->value('id')) ? ['estimate' => $e] : null,

            'finance.government-invoices.show' => fn () => ($g = GovernmentInvoice::query()->value('id')) ? ['government_invoice' => $g] : null,
            'finance.government-invoices.edit' => fn () => ($g = GovernmentInvoice::query()->value('id')) ? ['government_invoice' => $g] : null,

            'finance.petty-cash.show' => fn () => ($p = PettyCash::query()->value('id')) ? ['petty_cash' => $p] : null,
            'finance.petty-cash.edit' => fn () => ($p = PettyCash::query()->value('id')) ? ['petty_cash' => $p] : null,

            'finance.fiscal-periods.show' => fn () => ($f = FiscalPeriod::query()->value('id')) ? ['fiscal_period' => $f] : null,
            'finance.fiscal-periods.edit' => fn () => ($f = FiscalPeriod::query()->value('id')) ? ['fiscal_period' => $f] : null,

            'finance.reconciliations.show' => fn () => ($r = Reconciliation::query()->value('id')) ? ['reconciliation' => $r] : null,
            'finance.reconciliations.edit' => fn () => ($r = Reconciliation::query()->value('id')) ? ['reconciliation' => $r] : null,

            'landing.contacts.show' => fn () => ($c = LandingContact::query()->value('id')) ? ['contact' => $c] : null,
            'landing.contacts.edit' => fn () => ($c = LandingContact::query()->value('id')) ? ['contact' => $c] : null,

            'landing.trust.partners.edit' => fn () => ($p = LandingTrustedPartner::query()->value('id')) ? ['partner' => $p] : null,

            'landing.stats.items.edit' => fn () => ($s = LandingStat::query()->value('id')) ? ['stat' => $s] : null,
            'landing.about.features.edit' => fn () => ($f = \App\Models\LandingFeatureItem::query()->value('id')) ? ['feature' => $f] : null,
            'landing.about.process.edit' => fn () => ($s = \App\Models\LandingProcessStep::query()->value('id')) ? ['step' => $s] : null,

            'site.contact-infos.edit' => fn () => ($s = SiteContactInfo::query()->value('id')) ? ['site_contact_info' => $s] : null,
            'site.services.edit' => fn () => ($s = SiteService::query()->value('id')) ? ['service' => $s] : null,

            'tickets.show' => fn () => ($t = Ticket::query()->value('id')) ? ['ticket' => $t] : null,
            'tickets.edit' => fn () => ($t = Ticket::query()->value('id')) ? ['ticket' => $t] : null,

            'qr.show' => fn () => ($q = QrCode::query()->value('id')) ? ['qr' => $q] : null,
            'qr.edit' => fn () => ($q = QrCode::query()->value('id')) ? ['qr' => $q] : null,

            'kpis.show' => fn () => ($k = KPI::query()->value('id')) ? ['kpi' => $k] : null,
            'kpis.edit' => fn () => ($k = KPI::query()->value('id')) ? ['kpi' => $k] : null,

            'observability.errors.show' => fn () => ($e = ObservabilityErrorLog::query()->value('id')) ? ['error' => $e] : null,

            'branches.show' => fn () => ($b = Branch::query()->value('id')) ? ['branch' => $b] : null,
            'branches.edit' => fn () => ($b = Branch::query()->value('id')) ? ['branch' => $b] : null,

            'custodies.show' => fn () => ($c = Custody::query()->value('id')) ? ['custody' => $c] : null,
            'custodies.edit' => fn () => ($c = Custody::query()->value('id')) ? ['custody' => $c] : null,
            'custodies.reports.employee-file.show' => function () use ($uid) {
                $id = $uid();

                return $id ? ['user' => $id] : null;
            },

            'assets.show' => fn () => ($a = Asset::query()->value('id')) ? ['asset' => $a] : null,
            'assets.edit' => fn () => ($a = Asset::query()->value('id')) ? ['asset' => $a] : null,

            'inventory.items.show' => fn () => ($i = InventoryItem::query()->value('id')) ? ['inventory' => $i] : null,
            'inventory.items.edit' => fn () => ($i = InventoryItem::query()->value('id')) ? ['inventory' => $i] : null,

            'warehouses.show' => fn () => ($w = Warehouse::query()->value('id')) ? ['warehouse' => $w] : null,
            'warehouses.edit' => fn () => ($w = Warehouse::query()->value('id')) ? ['warehouse' => $w] : null,
        ];
    }
}
