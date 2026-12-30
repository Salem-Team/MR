<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مواقع العمل الإضافية؛ الأساسي يبقى في users.work_site_id
        Schema::create('user_work_site', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_site_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'work_site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_work_site');
    }
};
