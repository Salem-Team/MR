<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * سجل تجديدات العهدة: متى تجددت، بكم، من مين
     */
    public function up(): void
    {
        Schema::create('custody_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_id')->constrained('custodies')->onDelete('cascade');
            $table->timestamp('renewed_at');
            $table->decimal('amount_added', 15, 2)->default(0)->comment('المبلغ المضاف عند التجديد إن وُجد');
            $table->foreignId('renewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('custody_id');
            $table->index('renewed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custody_renewals');
    }
};
