<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->onDelete('cascade');
            $table->string('trip_name'); // اسم الرحلة
            $table->text('description')->nullable(); // وصف الرحلة
            $table->date('trip_date'); // تاريخ الرحلة
            $table->time('start_time')->nullable(); // وقت البدء
            $table->time('end_time')->nullable(); // وقت الانتهاء
            $table->integer('duration_minutes')->nullable(); // المدة بالدقائق
            $table->string('origin')->nullable(); // نقطة الانطلاق
            $table->string('destination')->nullable(); // الوجهة
            $table->decimal('distance_km', 10, 2)->nullable(); // المسافة بالكيلومتر
            $table->decimal('cost', 10, 2)->default(0); // تكلفة الرحلة
            $table->enum('driver_type', ['employee', 'external'])->default('employee'); // نوع السائق: موظف أو خارجي
            $table->foreignId('driver_id')->nullable()->constrained('users')->onDelete('set null'); // السائق (إذا كان موظف)
            $table->string('external_driver_name')->nullable(); // اسم السائق الخارجي
            $table->string('external_driver_phone')->nullable(); // هاتف السائق الخارجي
            $table->string('external_driver_id_number')->nullable(); // رقم هوية السائق الخارجي
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
