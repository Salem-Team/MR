<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('lead_status_id')->nullable()->constrained('lead_statuses')->restrictOnDelete();
            $table->boolean('is_qualified')->default(false);
            $table->timestamp('qualified_at')->nullable();
            $table->foreignId('qualified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['lead_status_id']);
            $table->dropForeign(['qualified_by']);
            $table->dropForeign(['assigned_to']);
            $table->dropColumn(['lead_status_id', 'is_qualified', 'qualified_at', 'qualified_by', 'assigned_to', 'source']);
        });
    }
};
