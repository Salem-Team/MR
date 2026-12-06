<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * كان الفهرس الفريد على code فقط فيقفز توليد CUST-YYYY-#### بين المستأجرين،
 * ويُعاد نفس الرقم عند وجود عهدة محذوفة ناعماً (soft delete) لأن الاستعلام لا يراها.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('custodies') || ! Schema::hasColumn('custodies', 'tenant_id')) {
            return;
        }

        Schema::table('custodies', function (Blueprint $table) {
            $table->dropUnique(['code']);
        });

        Schema::table('custodies', function (Blueprint $table) {
            $table->unique(['tenant_id', 'code'], 'custodies_tenant_id_code_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('custodies') || ! Schema::hasColumn('custodies', 'tenant_id')) {
            return;
        }

        Schema::table('custodies', function (Blueprint $table) {
            $table->dropUnique('custodies_tenant_id_code_unique');
        });

        Schema::table('custodies', function (Blueprint $table) {
            $table->unique('code');
        });
    }
};
