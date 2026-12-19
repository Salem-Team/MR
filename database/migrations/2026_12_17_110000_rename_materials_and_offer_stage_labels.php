<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** أسماء المرحلتين مخزنة كنوع ملف وداخل وصف النشاط، والحجب المالي يعتمد عليها. */
return new class extends Migration
{
    // «المقايسة» بأل التعريف حتى لا تطابق نوع الملف المالي «مقايسة»
    private const RENAMES = ['الخامات' => 'المقايسة', 'العرض والعقد' => 'العرض'];

    public function up(): void
    {
        $this->rename(self::RENAMES);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::RENAMES));
    }

    private function rename(array $map): void
    {
        foreach ($map as $from => $to) {
            DB::table('client_documents')->where('file_type', $from)->update(['file_type' => $to]);
            DB::table('client_activities')->where('description', 'like', "%«{$from}»%")
                ->update(['description' => DB::raw('REPLACE(description, '.DB::getPdo()->quote("«{$from}»").', '.DB::getPdo()->quote("«{$to}»").')')]);
        }
    }
};
