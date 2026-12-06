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
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // اسم السيارة
            $table->string('plate_number')->unique(); // رقم اللوحة
            $table->string('type')->nullable(); // نوع السيارة (سيارة، شاحنة، إلخ)
            $table->string('brand')->nullable(); // الماركة
            $table->string('model')->nullable(); // الموديل
            $table->year('year')->nullable(); // سنة الصنع
            $table->string('color')->nullable(); // اللون
            $table->enum('source_type', ['asset', 'rented'])->default('asset'); // مصدر السيارة: من الأصول أو متأجرة
            $table->foreignId('asset_id')->nullable()->constrained('assets')->onDelete('set null'); // ربط بجدول الأصول إذا كانت من الأصول
            $table->string('rental_company')->nullable(); // شركة التأجير (إذا كانت متأجرة)
            $table->string('rental_contact')->nullable(); // جهة الاتصال للتأجير
            $table->decimal('rental_cost', 10, 2)->nullable(); // تكلفة التأجير الشهرية
            $table->enum('status', ['available', 'in_use', 'maintenance', 'out_of_service'])->default('available');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
