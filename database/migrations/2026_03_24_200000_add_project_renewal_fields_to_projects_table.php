<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->date('renewal_reminder_date')->nullable()->after('end_date');
            $table->text('renewal_note')->nullable()->after('renewal_reminder_date');
            $table->timestamp('renewal_reminded_at')->nullable()->after('renewal_note');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['renewal_reminder_date', 'renewal_note', 'renewal_reminded_at']);
        });
    }
};
