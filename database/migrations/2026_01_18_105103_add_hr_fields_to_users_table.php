<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All HR fields already exist in users table from the initial migration
        // This migration will be run after designations table is created
        // We just need to ensure the foreign key constraint for designation_id exists
        if (Schema::hasTable('designations')) {
            Schema::table('users', function (Blueprint $table) {
                try {
                    $table->foreign('designation_id')->references('id')->on('designations')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist, ignore
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['designation_id']);
            $table->dropColumn([
                'designation_id',
                'employee_code',
                'phone',
                'date_of_birth',
                'joining_date',
                'employment_type',
                'salary',
                'status',
                'address',
                'emergency_contact_name',
                'emergency_contact_phone',
            ]);
        });
    }
};
