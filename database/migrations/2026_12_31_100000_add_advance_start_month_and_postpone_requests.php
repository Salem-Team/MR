<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_advance_requests', function (Blueprint $table) {
            $table->date('repayment_start_date')->nullable();
        });

        Schema::table('salary_advance_postponements', function (Blueprint $table) {
            // الصفوف الموجودة ترحيلات مباشرة من المعتمِد
            $table->string('status', 10)->default('approved');
            $table->string('reason', 500)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('salary_advance_postponements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['status', 'reason', 'rejection_reason', 'decided_at']);
        });
        Schema::table('salary_advance_requests', function (Blueprint $table) {
            $table->dropColumn('repayment_start_date');
        });
    }
};
