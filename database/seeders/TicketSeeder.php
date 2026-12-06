<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Seeder;

class TicketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Seeding Tickets...');

        // Get admin and staff users
        $admin = User::where('role', 'admin')->orWhere('role', 'superadmin')->first() ?? User::first();
        $staffUsers = User::whereIn('role', ['superadmin', 'staff', 'admin'])->get();

        if (! $admin) {
            $this->command->warn('No users found. Skipping ticket seeding.');

            return;
        }

        if ($staffUsers->isEmpty()) {
            $staffUsers = collect([$admin]);
        }

        // Get some clients
        $clients = Client::take(5)->get();

        $ticketsData = [
            [
                'subject' => 'استفسار عن موعد تسليم تقرير المراجعة',
                'description' => 'نود معرفة الموعد المتوقع لتسليم تقرير المراجعة السنوية.',
                'priority' => 'high',
                'type' => 'support',
                'status' => 'open',
            ],
            [
                'subject' => 'طلب نسخة من القوائم المالية',
                'description' => 'أرجو إرسال نسخة مصدقة من القوائم المالية المعتمدة.',
                'priority' => 'medium',
                'type' => 'feature',
                'status' => 'pending',
            ],
            [
                'subject' => 'تصحيح في الفاتورة - رقم المبلغ',
                'description' => 'الفاتورة الأخيرة تحتوي على مبلغ خاطئ. أرجو إصدار فاتورة تصحيحية.',
                'priority' => 'urgent',
                'type' => 'bug',
                'status' => 'open',
            ],
            [
                'subject' => 'استفسار عن أتعاب المراجعة',
                'description' => 'أود معرفة تفاصيل أتعاب المراجعة السنوية والخدمات الإضافية.',
                'priority' => 'low',
                'type' => 'inquiry',
                'status' => 'resolved',
                'resolved_at' => now()->subDays(2),
                'resolution_notes' => 'تم إرسال عرض الأتعاب للعميل عبر البريد الإلكتروني.',
            ],
            [
                'subject' => 'طلب تسريع إعداد الإقرار الضريبي',
                'description' => 'موعد تقديم الإقرار قريب. أرجو إعطاء ملفنا أولوية.',
                'priority' => 'medium',
                'type' => 'complaint',
                'status' => 'closed',
                'resolved_at' => now()->subDays(5),
                'closed_at' => now()->subDays(4),
                'resolution_notes' => 'تم إعداد الإقرار وتسليمه في الموعد.',
            ],
            [
                'subject' => 'مراجعة فاتورة أتعاب شهر أكتوبر',
                'description' => 'الفاتورة المرسلة تحتوي على بند غير متفق عليه. أرجو المراجعة.',
                'priority' => 'high',
                'type' => 'support',
                'status' => 'pending',
            ],
            [
                'subject' => 'طلب اجتماع لتسليم التقرير النهائي',
                'description' => 'نرغب في تحديد موعد اجتماع لتسليم التقرير ومناقشة الملاحظات.',
                'priority' => 'low',
                'type' => 'general',
                'status' => 'open',
            ],
            [
                'subject' => 'عدم استلام إشعار موعد الموافقة الضريبية',
                'description' => 'لم يصلنا إشعار بموعد جلسة الموافقة. أرجو التأكد من بيانات التواصل.',
                'priority' => 'medium',
                'type' => 'bug',
                'status' => 'resolved',
                'resolved_at' => now()->subDay(),
                'resolution_notes' => 'تم تحديث البريد وإعادة إرسال الإشعار.',
            ],
        ];

        $messages = [
            'شكراً لتواصلك معنا. سنقوم بمراجعة طلبك والرد عليك في أقرب وقت.',
            'تم استلام طلبك وجاري العمل عليه.',
            'نحتاج مزيداً من المعلومات لحل مشكلتك. هل يمكنك تزويدنا بالتفاصيل؟',
            'تم حل المشكلة. نرجو إخبارنا إذا كنت بحاجة لأي مساعدة إضافية.',
            'شكراً لصبرك. فريقنا يعمل على حل المشكلة.',
        ];

        foreach ($ticketsData as $index => $data) {
            $data['ticket_number'] = Ticket::generateTicketNumber();
            $data['requester_id'] = $admin->id;
            $data['assigned_to'] = $staffUsers->random()->id;

            if ($clients->isNotEmpty()) {
                $data['client_id'] = $clients->random()->id;
            }

            $ticket = Ticket::firstOrCreate(
                ['subject' => $data['subject'], 'requester_id' => $data['requester_id']],
                $data
            );

            // Add some messages to each ticket
            if ($ticket->wasRecentlyCreated) {
                // Initial message from requester
                TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $admin->id,
                    'message' => $data['description'],
                    'is_internal' => false,
                ]);

                // Response from support
                if ($index < count($messages)) {
                    TicketMessage::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $staffUsers->random()->id,
                        'message' => $messages[$index],
                        'is_internal' => false,
                    ]);
                }

                // Add internal note for some tickets
                if ($index % 2 === 0) {
                    TicketMessage::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $staffUsers->random()->id,
                        'message' => 'ملاحظة داخلية: يجب متابعة هذه التذكرة بشكل عاجل.',
                        'is_internal' => true,
                    ]);
                }
            }
        }

        $this->command->info('Tickets seeded successfully!');
    }
}
