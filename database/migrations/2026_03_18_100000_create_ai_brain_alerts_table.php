<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_brain_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('category', 64)->index(); // health, accounting, security, performance, data_integrity, module_audit, etc.
            $table->string('severity', 32)->index(); // info, warning, error, critical
            $table->string('title');
            $table->text('message')->nullable();
            $table->json('meta')->nullable();
            $table->string('source', 128)->nullable(); // e.g. SystemHealthService, FinancialAuditCommand
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_brain_alerts');
    }
};
