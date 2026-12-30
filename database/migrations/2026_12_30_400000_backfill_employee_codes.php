<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** كل موظف (كل الشركات، ومنهم المحذوفين) يأخذ كوداً إن لم يكن له كود؛ العملاء ليسوا موظفين. */
    public function up(): void
    {
        $ids = DB::table('users')
            ->where(fn ($q) => $q->whereNull('employee_code')->orWhere('employee_code', ''))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', '!=', 'client'))
            ->pluck('id');

        foreach ($ids as $id) {
            DB::table('users')->where('id', $id)->update(['employee_code' => User::generateEmployeeCode()]);
        }
    }

    public function down(): void
    {
        // لا رجوع: لا يمكن تمييز الأكواد المولدة هنا عن غيرها
    }
};
