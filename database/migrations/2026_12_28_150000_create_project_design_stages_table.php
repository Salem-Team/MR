<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مراحل تصميم المشروع، وملفاتها داخل مرفقات المشروع مميزة بـ design_type. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_design_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            // فارغ = لم تُحدَّد يدوياً؛ تُستنتج من رحلة العميل
            $table->string('status', 20)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'type']);
        });

        Schema::table('project_attachments', function (Blueprint $table) {
            $table->string('design_type', 30)->nullable()->after('project_id');
        });
    }

    public function down(): void
    {
        Schema::table('project_attachments', function (Blueprint $table) {
            $table->dropColumn('design_type');
        });
        Schema::dropIfExists('project_design_stages');
    }
};
