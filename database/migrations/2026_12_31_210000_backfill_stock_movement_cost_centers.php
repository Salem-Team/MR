<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** الحركات القديمة المربوطة بمشروع تأخذ مركز تكلفته كالحركات الجديدة؛ المركز المسجل لا يُغيَّر. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('cost_centers')->whereNotNull('project_id')->pluck('id', 'project_id') as $projectId => $centerId) {
            DB::table('stock_movements')->where('project_id', $projectId)->whereNull('cost_center_id')
                ->update(['cost_center_id' => $centerId]);
        }
    }

    // لا رجوع: لا يمكن تمييز ما ملأه الترحيل عما سُجل بعده
    public function down(): void {}
};
