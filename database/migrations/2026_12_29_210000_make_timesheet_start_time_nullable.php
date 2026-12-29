<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** يمكن تسجيل إجمالي الساعات وحده بلا وقت بداية. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timesheets', fn (Blueprint $t) => $t->time('start_time')->nullable()->change());
    }

    public function down(): void
    {
        // لا رجوع: سجلات بلا بداية تمنع NOT NULL
    }
};
