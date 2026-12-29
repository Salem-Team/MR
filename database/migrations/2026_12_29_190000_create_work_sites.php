<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('radius')->default(100);
            $table->timestamps();
        });
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('work_site_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['work_site_id']);
            $table->dropColumn('work_site_id');
        });
        Schema::dropIfExists('work_sites');
    }
};
