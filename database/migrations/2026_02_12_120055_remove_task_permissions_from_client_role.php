<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Get the client role
        $clientRole = DB::table('roles')->where('slug', 'client')->first();

        if (! $clientRole) {
            return;
        }

        // Get task permissions
        $taskPermissions = DB::table('permissions')
            ->where('slug', 'like', 'work.tasks.%')
            ->pluck('id');

        // Remove task permissions from client role
        DB::table('role_permission')
            ->where('role_id', $clientRole->id)
            ->whereIn('permission_id', $taskPermissions)
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Note: We don't restore these permissions as they were incorrectly assigned
        // If needed, they can be re-assigned manually or via seeder
    }
};
