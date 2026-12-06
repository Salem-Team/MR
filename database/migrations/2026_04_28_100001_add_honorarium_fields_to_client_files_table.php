<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_files', function (Blueprint $table) {
            $table->decimal('honorarium_amount', 12, 2)->default(0)->after('notes')->comment('الأتعاب: الربح الذي يحدده السوبر أدمن أو المخوّل');
            $table->string('honorarium_set_by')->nullable()->after('honorarium_amount')->comment('من حدّد الأتعاب');
            $table->timestamp('honorarium_set_at')->nullable()->after('honorarium_set_by');
            $table->foreignId('honorarium_set_by_user_id')->nullable()->after('honorarium_set_at')->constrained('users')->onDelete('set null');
            $table->text('honorarium_notes')->nullable()->after('honorarium_set_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('client_files', function (Blueprint $table) {
            $table->dropForeign(['honorarium_set_by_user_id']);
            $table->dropColumn(['honorarium_amount', 'honorarium_set_by', 'honorarium_set_at', 'honorarium_set_by_user_id', 'honorarium_notes']);
        });
    }
};
