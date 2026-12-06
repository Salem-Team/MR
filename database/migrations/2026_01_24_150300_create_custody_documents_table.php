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
        Schema::create('custody_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_id')->nullable()->constrained('custodies')->onDelete('cascade');
            $table->foreignId('custody_expense_id')->nullable()->constrained('custody_expenses')->onDelete('cascade');
            $table->string('type')->default('invoice'); // invoice, receipt, other
            $table->string('file_path'); // مسار الملف
            $table->string('file_name')->nullable(); // اسم الملف الأصلي
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable(); // حجم الملف بالبايت
            $table->text('description')->nullable(); // وصف المستند
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            $table->index('custody_id');
            $table->index('custody_expense_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custody_documents');
    }
};
