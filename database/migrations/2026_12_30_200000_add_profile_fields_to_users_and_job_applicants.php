<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('marital_status', 20)->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
        });

        Schema::table('job_applicants', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['marital_status', 'experience_years']));
        Schema::table('job_applicants', fn (Blueprint $table) => $table->dropColumn(['date_of_birth', 'gender', 'marital_status', 'experience_years']));
    }
};
