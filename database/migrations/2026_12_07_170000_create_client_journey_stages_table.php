<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_journey_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('stage', 30);
            $table->date('completed_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_journey_stages');
    }
};
