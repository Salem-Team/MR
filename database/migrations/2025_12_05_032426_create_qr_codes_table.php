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
        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('content')->comment('The message/data encoded in QR');
            $table->enum('type', ['text', 'url', 'wifi', 'phone', 'sms', 'whatsapp', 'skype', 'upi', 'email', 'vcard'])->default('text');
            $table->enum('status', ['active', 'inactive', 'expired'])->default('active');
            $table->string('logo_path')->nullable();
            $table->unsignedSmallInteger('logo_size')->default(50)->comment('Logo size percentage');
            $table->unsignedSmallInteger('size')->default(200)->comment('QR code size in pixels');
            $table->unsignedSmallInteger('margin')->default(10)->comment('QR code margin');
            $table->string('background_color', 7)->default('#FFFFFF');
            $table->string('foreground_color', 7)->default('#000000');
            $table->string('qr_image_path')->nullable()->comment('Path to generated QR image');
            $table->unsignedInteger('scans_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('status');
            $table->index('type');
            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('qr_codes');
    }
};
