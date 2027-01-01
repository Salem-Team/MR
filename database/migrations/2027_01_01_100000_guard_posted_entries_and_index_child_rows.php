<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL only, and only adds: no row and no column is changed.
 * An entry is checked when its transaction ends, so entries that were already wrong stay as they are until someone touches them.
 */
return new class extends Migration
{
    /** جداول تكبر مع العمل وكانت تُقرأ كاملة للوصول إلى صفوف سجل واحد. */
    private const INDEXES = [
        'client_boq_items' => 'client_boq_id', 'client_materials' => 'client_id', 'client_material_returns' => 'client_id', 'contracts' => 'project_id',
        'project_boqs' => 'project_id', 'petty_cashes' => 'project_id', 'penalties' => 'user_id', 'liability_payments' => 'liability_id',
        'bank_statement_lines' => 'reconciliation_id', 'bank_instrument_movements' => 'bank_instrument_id', 'stock_count_lines' => 'stock_count_id', 'supply_orders' => 'client_id',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (self::INDEXES as $table => $column) {
            DB::statement("create index if not exists {$table}_{$column}_child_index on {$table} ({$column})");
        }
        DB::unprepared(<<<'SQL'
            create or replace function check_posted_entry() returns trigger language plpgsql set search_path = public as $$
            declare
                entry bigint;
                debit numeric;
                credit numeric;
                n int;
            begin
                if tg_table_name = 'journal_entries' then entry := new.id;
                elsif tg_op = 'DELETE' then entry := old.journal_entry_id;
                else entry := new.journal_entry_id;
                end if;
                if not exists (select 1 from journal_entries where id = entry and status = 'posted') then return null; end if;
                select coalesce(sum(debit_amount), 0), coalesce(sum(credit_amount), 0), count(*) into debit, credit, n from journal_entry_lines where journal_entry_id = entry;
                if n = 0 or debit <> credit then
                    raise exception 'posted entry % is not balanced: % debit, % credit', entry, debit, credit using errcode = 'check_violation';
                end if;
                return null;
            end $$;
            drop trigger if exists posted_entry_is_balanced on journal_entries;
            create constraint trigger posted_entry_is_balanced after insert or update of status on journal_entries
                deferrable initially deferred for each row when (new.status = 'posted') execute function check_posted_entry();
            drop trigger if exists posted_lines_are_balanced on journal_entry_lines;
            create constraint trigger posted_lines_are_balanced after insert or delete or update of debit_amount, credit_amount, journal_entry_id on journal_entry_lines
                deferrable initially deferred for each row execute function check_posted_entry();
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared('drop trigger if exists posted_entry_is_balanced on journal_entries; drop trigger if exists posted_lines_are_balanced on journal_entry_lines; drop function if exists check_posted_entry();');
        foreach (self::INDEXES as $table => $column) {
            DB::statement("drop index if exists {$table}_{$column}_child_index");
        }
    }
};
