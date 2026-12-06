<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * ملف العميل للتسويات: رقم الملف، اسم العميل، الكيان القانونى، إلخ
     */
    public function up(): void
    {
        Schema::create('client_files', function (Blueprint $table) {
            $table->id();
            $table->string('file_number')->unique()->comment('رقم الملف');
            $table->foreignId('client_id')->nullable()->constrained('clients')->onDelete('set null')->comment('العميل');
            $table->string('legal_entity', 32)->nullable()->comment('الكيان القانونى: جمعيه، شركه، فردي');
            $table->string('ats', 100)->nullable()->comment('ا.ت.ص');
            $table->string('period', 64)->nullable()->comment('ق 6-2025 / الفترة');
            $table->string('work_code', 64)->nullable()->comment('ك.عمل');
            $table->string('qm', 64)->nullable()->comment('ق.م');
            $table->string('activity')->nullable()->comment('النشاط');
            $table->string('client_phone')->nullable()->comment('تليفون العميل');
            $table->string('phone_number')->nullable()->comment('رقم تليفون');
            $table->string('funder_name')->nullable()->comment('اسم الممول');
            $table->text('funder_address')->nullable()->comment('عنوان الممول');
            $table->text('mailing_address')->nullable()->comment('عنوان المراسلات');
            $table->string('declaration_signature')->nullable()->comment('توقيع الاقرار');
            $table->string('card_number')->nullable()->comment('رقم البطاقة');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index('client_id');
            $table->index('file_number');
            $table->index('legal_entity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_files');
    }
};
