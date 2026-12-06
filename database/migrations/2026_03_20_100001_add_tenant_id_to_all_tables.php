<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Shared DB multi-tenancy: add tenant_id to all business tables.
     * Existing rows will get tenant_id = 1 (default tenant) via a separate data migration.
     */
    private array $tables = [
        'users', 'clients', 'branches', 'departments', 'designations',
        'projects', 'tasks', 'contracts', 'timesheets',
        'invoices', 'payments', 'expenses', 'credit_notes',
        'chart_of_accounts', 'fiscal_periods', 'journal_entries', 'account_balances',
        'custodies', 'custody_expenses', 'custody_documents', 'custody_renewals',
        'client_documents', 'client_activities', 'client_files',
        'tickets', 'ticket_messages', 'calendar_events',
        'attendances', 'attendance_logs', 'attendance_requests',
        'leaves', 'leave_balances', 'leave_types', 'salaries', 'shifts', 'employee_shifts',
        'appreciations', 'award_types', 'employee_performance', 'permission_requests',
        'salary_advance_requests', 'short_leave_requests',
        'vehicles', 'trips', 'trip_sections', 'trip_section_fields',
        'roadmaps', 'roadmap_phases', 'roadmap_milestones', 'roadmap_tasks', 'roadmap_task_assignees',
        'project_attachments', 'contract_attachments', 'tags',
        'kpis', 'kpi_periods', 'kpi_tasks', 'kpi_measurements',
        'inventory_items', 'inventory_transactions', 'assets',
        'bank_accounts', 'petty_cashes', 'proposals', 'estimates', 'government_invoices',
        'payroll_schema', 'qr_codes', 'request_approvals', 'settlement_entries',
        'custody_project', 'reconciliations', 'journal_entry_lines',
        'invoice_attachments', 'task_attachments', 'task_subtasks', 'task_activities',
        'task_comment_attachments', 'task_dependencies', 'task_comments',
        'roles', 'permissions', 'user_permission_overrides',
        'audit_logs',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            if (Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->onDelete('cascade');
                $table->index('tenant_id');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['tenant_id']);
            });
        }
    }
};
