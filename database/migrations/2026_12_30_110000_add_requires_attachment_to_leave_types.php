<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('requires_attachment')->default(false);
        });

        DB::table('leave_types')->where('name', 'Sick Leave')->orWhere('name_ar', 'إجازة مرضية')->update(['requires_attachment' => true]);
    }

    public function down(): void
    {
        Schema::table('leave_types', fn (Blueprint $table) => $table->dropColumn('requires_attachment'));
    }
};
