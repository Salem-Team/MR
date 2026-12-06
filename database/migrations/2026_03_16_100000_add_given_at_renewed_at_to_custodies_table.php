<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تاريخ ووقت إعطاء العهدة للموظف + تاريخ ووقت آخر تجديد
     */
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->timestamp('given_at')->nullable()->after('created_by')
                ->comment('تاريخ ووقت إعطاء العهدة للموظف');
            $table->timestamp('renewed_at')->nullable()->after('given_at')
                ->comment('تاريخ ووقت آخر تجديد للعهدة');
        });

        // تعبئة given_at من created_at للعهد الحالية
        \Illuminate\Support\Facades\DB::table('custodies')
            ->whereNull('given_at')
            ->update(['given_at' => \Illuminate\Support\Facades\DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->dropColumn(['given_at', 'renewed_at']);
        });
    }
};
