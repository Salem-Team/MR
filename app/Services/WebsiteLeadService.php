<?php

namespace App\Services;

use App\Imports\ClientsImport;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\LeadStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** يحوّل إرسال فورم الموقع العام إلى عميل في الـ CRM، أو يضيف ملاحظة للعميل المسجل بنفس الرقم أو البريد. */
class WebsiteLeadService
{
    /** لا يرمي استثناءً: الإرسال محفوظ أصلًا في جدوله، فلا يرى الزائر خطأ بسبب الـ CRM. */
    public static function capture(string $name, string $phone, string $note, ?string $email = null): void
    {
        try {
            [$client, $isNew] = DB::transaction(function () use ($name, $phone, $note, $email) {
                $normalized = ClientsImport::phone($phone);

                if ($client = self::existing($normalized, $email)) {
                    // بيانات العميل المسجل لا يغيّرها زائر مجهول
                    $client->addNote($name === $client->name ? $note : $note.' (الاسم في الفورم: '.$name.')');
                    ClientActivity::log($client->id, null, 'client_updated', 'أرسل العميل طلبًا جديدًا من الموقع');

                    return [$client, false];
                }

                $client = Client::create([
                    'name' => $name,
                    'phone' => $normalized ?? $phone,
                    // البريد فريد في الجدول حتى بين المحذوفين
                    'email' => $email && ! Client::withTrashed()->where('email', $email)->exists() ? $email : null,
                    'source' => 'الموقع الإلكتروني',
                    'notes' => $note,
                    'status' => Client::STATUS_ACTIVE,
                    'branch_id' => Branch::query()->orderBy('name')->value('id'),
                    'lead_status_id' => LeadStatus::query()->where('is_default', true)->value('id'),
                ]);
                ClientActivity::log($client->id, null, 'client_created', 'عميل جديد من فورم الموقع');

                return [$client, true];
            });

            NotificationService::notifyUsersWithPermission(
                'clients.view',
                'activity',
                $isNew ? 'عميل جديد من الموقع' : 'طلب جديد من عميل مسجل',
                $client->name,
                route('clients.show', $client),
                'عرض العميل'
            );
            ClientService::forgetIndexStatsCache();
            Cache::forget('clients_dropdown');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // shortcut: يمر على كل الأرقام لأن المخزن منها بصيغ مختلفة؛ أضف عمود رقم موحد مفهرس إذا كثر العملاء.
    private static function existing(?string $phone, ?string $email): ?Client
    {
        if ($phone) {
            foreach (Client::query()->whereNotNull('phone')->orderBy('id')->toBase()->select('id', 'phone')->cursor() as $row) {
                if (ClientsImport::phone($row->phone) === $phone) {
                    return Client::find($row->id);
                }
            }
        }

        return $email ? Client::where('email', $email)->first() : null;
    }
}
