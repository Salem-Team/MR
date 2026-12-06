<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forgot_password_requests', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->index();
            $table->string('full_name', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('preferred_contact_method', 20)->default('either');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 1024)->nullable();
            $table->timestamp('reviewed_at')->nullable()->index();
            $table->unsignedBigInteger('reviewed_by')->nullable()->index();
            $table->timestamps();

            $table->index(['email', 'status', 'created_at'], 'fpr_email_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forgot_password_requests');
    }
};
