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
        Schema::create('trip_section_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_section_id')->constrained('trip_sections')->onDelete('cascade');
            $table->string('key'); // اسم الحقل (مثل: كمية الوقود، نوع الصيانة، إلخ)
            $table->text('value')->nullable(); // قيمة الحقل
            $table->integer('order')->default(0); // ترتيب الحقل داخل القسم
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trip_section_fields');
    }
};
