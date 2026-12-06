<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_subtask_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_subtask_id')->constrained('task_subtasks')->onDelete('cascade');
            $table->string('filename');
            $table->string('original_filename');
            $table->string('file_path', 500);
            $table->bigInteger('file_size');
            $table->string('mime_type', 100);
            $table->foreignId('uploaded_by')->constrained('users')->onDelete('cascade');
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();

            $table->index('task_subtask_id');
            $table->index('uploaded_by');
            $table->index('mime_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_subtask_attachments');
    }
};
