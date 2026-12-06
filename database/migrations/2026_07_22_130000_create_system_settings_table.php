<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            /**
             * عند التفعيل: يبدأ ترقيم ملفات التسوية وملفات العمل من 0001 لكل فرع.
             * الافتراضي false = تسلسل موحّد عبر كل الفروع لنفس السنة.
             */
            $table->boolean('reset_file_numbering_per_branch')->default(false);
            $table->timestamps();
        });

        DB::table('system_settings')->insert([
            'id' => 1,
            'reset_file_numbering_per_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
