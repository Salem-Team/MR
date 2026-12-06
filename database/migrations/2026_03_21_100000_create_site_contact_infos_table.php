<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_contact_infos', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32); // email, phone_mobile, phone_landline, branch
            $table->string('label', 120)->nullable();
            $table->string('value'); // email, number, or address
            $table->string('value_extra', 500)->nullable(); // tel link for phone, map_url for branch
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_contact_infos');
    }
};
