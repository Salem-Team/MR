<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * تعيين من يوافق على العهدة (اختياري) — الأدمن يمكنه الموافقة أيضاً
     */
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->foreignId('assigned_approver_id')->nullable()->after('created_by')->constrained('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->dropForeign(['assigned_approver_id']);
        });
    }
};
