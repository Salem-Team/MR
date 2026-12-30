<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // enum الأصلي بلا partially_paid فكانت الدفعة الجزئية تفشل
        Schema::table('client_file_invoices', function (Blueprint $table) {
            $table->string('status', 20)->default('draft')->change();
        });
        // PostgreSQL يحتفظ بقيد enum القديم بعد تحويل العمود لنص
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE client_file_invoices DROP CONSTRAINT IF EXISTS client_file_invoices_status_check');
        }
    }

    public function down(): void {}
};
