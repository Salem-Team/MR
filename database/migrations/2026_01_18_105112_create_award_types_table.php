<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('award_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->text('description')->nullable();
            $table->string('type')->default('recognition'); // recognition, monetary, gift, certificate, trophy
            $table->decimal('default_amount', 10, 2)->default(0);
            $table->string('icon')->nullable(); // Emoji or icon name
            $table->string('color')->default('#F59E0B');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('award_types');
    }
};
