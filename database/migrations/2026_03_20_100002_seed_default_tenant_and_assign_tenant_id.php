<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create default tenant and set tenant_id = 1 for all existing rows.
     * Run AFTER create_tenants_table and add_tenant_id_to_all_tables.
     */
    public function up(): void
    {
        $exists = DB::table('tenants')->where('id', 1)->exists();
        if (! $exists) {
            DB::table('tenants')->insert([
                'id' => 1,
                'name' => 'Default Company',
                'slug' => 'default',
                'domain' => null,
                'email' => null,
                'phone' => null,
                'address' => null,
                'logo' => null,
                'timezone' => 'Africa/Cairo',
                'locale' => 'ar',
                'settings' => null,
                'status' => 'active',
                'trial_ends_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // PostgreSQL لا يحرّك العدّاد عند إدخال رقم صريح، فتتكرر 1 مع أول شركة جديدة
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT setval(pg_get_serial_sequence('tenants', 'id'), (SELECT MAX(id) FROM tenants))");
            }
        }

        $tables = [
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

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }
            DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => 1]);
        }
    }

    public function down(): void
    {
        DB::table('tenants')->where('id', 1)->delete();
    }
};
