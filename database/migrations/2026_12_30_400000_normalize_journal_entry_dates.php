<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** قيود SQLite القديمة بعضها محفوظ بوقت مع التاريخ فيختل ترتيبها؛ في MySQL العمود يوم أصلاً. */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::table('journal_entries')->whereRaw('length(entry_date) > 10')->update(['entry_date' => DB::raw('substr(entry_date, 1, 10)')]);
        }
    }

    public function down(): void {}
};
