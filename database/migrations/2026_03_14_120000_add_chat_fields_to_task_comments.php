<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_comments', function (Blueprint $table) {
            $table->string('type', 20)->default('text')->after('content'); // text, file, voice, location, image, video
            $table->timestamp('read_at')->nullable()->after('is_edited');
            $table->decimal('location_lat', 10, 8)->nullable()->after('read_at');
            $table->decimal('location_lng', 11, 8)->nullable()->after('location_lat');
            $table->string('location_label', 500)->nullable()->after('location_lng');
        });
    }

    public function down(): void
    {
        Schema::table('task_comments', function (Blueprint $table) {
            $table->dropColumn(['type', 'read_at', 'location_lat', 'location_lng', 'location_label']);
        });
    }
};
