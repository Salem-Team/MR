<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registry database only: run with `php artisan tenants:update` (never part of a tenant's own schema). */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('platform')->create('platform_tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 40)->unique();
            $table->string('domain')->nullable()->unique();
            $table->string('database', 64)->unique();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7);
            $table->string('secondary_color', 7);
            $table->string('accent_color', 7);
            $table->json('modules');
            $table->string('plan', 20);
            $table->unsignedSmallInteger('months')->nullable();
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->string('status', 20)->default('provisioning');
            $table->text('error')->nullable();
            $table->string('owner_name');
            $table->string('owner_email');
            $table->string('owner_password')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('platform_tenants');
        Schema::connection('platform')->dropIfExists('platform_admins');
    }
};
