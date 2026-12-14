<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** ينقل نصوص الأنشطة اليدوية القديمة إلى سجل الملاحظات، ويُبقي النشاط نفسه بلا نص. */
return new class extends Migration
{
    public function up(): void
    {
        $types = DB::table('crm_options')->where('type', 'activity_type')->pluck('name')
            ->merge(['مكالمة', 'واتساب', 'رسالة نصية', 'بريد إلكتروني', 'اجتماع', 'معاينة', 'زيارة', 'متابعة', 'إرسال خيارات', 'متابعة رأي العميل', 'أخرى'])
            ->merge(['call', 'follow_up', 'meeting'])
            ->unique()->values()->all();
        $clients = [];

        DB::table('client_activities')->whereIn('action', $types)->where('description', '!=', '')
            ->chunkById(500, function ($rows) use (&$clients) {
                DB::transaction(function () use ($rows, &$clients) {
                    foreach ($rows as $row) {
                        $note = (array) $row;
                        unset($note['id']);
                        DB::table('client_activities')->insert(['action' => 'note'] + $note);
                        DB::table('client_activities')->where('id', $row->id)->update(['description' => '']);
                        $clients[$row->client_id] = true;
                    }
                });
            });

        // notes = أحدث ملاحظة
        foreach (array_keys($clients) as $id) {
            DB::table('clients')->where('id', $id)->update(['notes' => DB::table('client_activities')
                ->where('client_id', $id)->where('action', 'note')
                ->orderByDesc('created_at')->orderByDesc('id')->value('description')]);
        }
    }

    // لا رجوع: النصوص محفوظة كملاحظات
    public function down(): void {}
};
