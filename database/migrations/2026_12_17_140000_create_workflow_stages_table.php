<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** إعداد مراحل رحلة العميل لكل مستأجر؛ بلا صفوف يعمل الترتيب الافتراضي. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_stages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('key', 20);
            $t->string('name', 60);
            $t->string('role')->nullable();
            $t->unsignedSmallInteger('position');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_stages');
    }
};
