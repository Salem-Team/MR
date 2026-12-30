<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('assets', function (Blueprint $table) {
                // تغيير location من string إلى text للسماح بعناوين طويلة
                $table->text('location')->nullable()->change();
            });

            // تحديث enum status لإضافة حالات جديدة
            // Laravel لا يدعم تعديل enum مباشرة، لذلك سنستخدم DB::statement
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_status_check');
                DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_status_check CHECK (status IN ('available', 'assigned', 'maintenance', 'out_of_order', 'broken', 'retired'))");
            } else {
                DB::statement("ALTER TABLE assets MODIFY COLUMN status ENUM('available', 'assigned', 'maintenance', 'out_of_order', 'broken', 'retired') DEFAULT 'available'");
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('assets', function (Blueprint $table) {
                // إعادة location إلى string
                $table->string('location')->nullable()->change();
            });

            // إعادة enum status للحالات القديمة
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_status_check');
                DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_status_check CHECK (status IN ('available', 'assigned', 'maintenance', 'retired'))");
            } else {
                DB::statement("ALTER TABLE assets MODIFY COLUMN status ENUM('available', 'assigned', 'maintenance', 'retired') DEFAULT 'available'");
            }
        }
    }
};
