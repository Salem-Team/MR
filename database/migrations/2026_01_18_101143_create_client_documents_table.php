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
        Schema::create('client_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->onDelete('cascade');
            $table->string('name'); // Document name/description
            $table->string('filename'); // Generated filename for storage
            $table->string('original_filename'); // Original filename from user
            $table->string('file_path', 500); // Path to file in storage
            $table->bigInteger('file_size'); // File size in bytes
            $table->string('mime_type', 100); // MIME type of the file
            $table->string('file_type', 50)->nullable(); // Document type (contract, official, etc.)
            $table->foreignId('uploaded_by')->constrained('users')->onDelete('cascade');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('client_id');
            $table->index('uploaded_by');
            $table->index('file_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_documents');
    }
};
