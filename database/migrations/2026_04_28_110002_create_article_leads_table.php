<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('article_leads')) {
            return;
        }

        Schema::create('article_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_article_id')
                ->constrained('resource_articles')
                ->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('email', 255)->nullable();
            $table->string('phone', 30);
            $table->text('message')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->timestamps();

            $table->index('resource_article_id', 'idx_article_leads_article_id');
            $table->index('phone', 'idx_article_leads_phone');
            $table->index('email', 'idx_article_leads_email');
            $table->index('created_at', 'idx_article_leads_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_leads');
    }
};
