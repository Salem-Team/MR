<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_stat_section_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_visible')->default(true);
            $table->string('eyebrow', 120)->default('إنجازاتنا بالأرقام');
            $table->string('heading', 200)->default('أرقامنا تتحدث');
            $table->string('subheading', 500)->nullable();
            $table->json('trust_bar_items')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_stats', function (Blueprint $table) {
            $table->id();
            $table->string('icon', 80)->default('tabler-chart-bar');
            /** e.g. "+" before animated number */
            $table->string('value_prefix', 20)->default('');
            /** null = use value_static only (no count animation) */
            $table->decimal('value_number', 15, 2)->nullable();
            /** appended after number: "%", "", "k+", … */
            $table->string('value_suffix', 20)->default('');
            /** when set, shown as-is (no animation); overrides numeric display */
            $table->string('value_static', 80)->nullable();
            $table->string('title', 200);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_stats');
        Schema::dropIfExists('landing_stat_section_settings');
    }
};
