<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_materials', function (Blueprint $t) {
            // الكمية المطلوبة في أمر التوريد (الناقص وقت الطلب)، وليست كمية الخامة كلها.
            $t->decimal('ordered_qty', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('client_materials', fn (Blueprint $t) => $t->dropColumn('ordered_qty'));
    }
};
