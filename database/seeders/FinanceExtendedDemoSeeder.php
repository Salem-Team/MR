<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Estimate;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\Invoice;
use App\Models\Finance\Proposal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Professional mock data for Estimates, Proposals, Government Invoices, and Credit Notes.
 * Ensures realistic relationships (clients, invoices) and varied statuses.
 */
class FinanceExtendedDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('📋 Seeding Finance Extended (Estimates, Proposals, Gov Invoices, Credit Notes)...');

        $user = User::whereIn('role', ['superadmin', 'admin'])->first() ?? User::first();
        if (! $user) {
            $this->command->warn('No user found. Skip Finance Extended.');

            return;
        }

        $clients = Client::all();
        $invoices = Invoice::whereNotNull('client_id')->orWhereIn('client_id', $clients->pluck('id'))->get();

        $this->seedEstimates($user, $clients);
        $this->seedProposals($user, $clients);
        $this->seedGovernmentInvoices($user);
        $this->seedCreditNotes($user, $clients, $invoices);

        $this->command->info('✅ Finance Extended seeded.');
    }

    private function seedEstimates(User $user, $clients): void
    {
        $statuses = ['draft', 'draft', 'sent', 'sent', 'accepted', 'rejected', 'expired'];
        $itemTemplates = [
            [['description' => 'استشارة ضريبية', 'quantity' => 1, 'rate' => 15000], ['description' => 'مراجعة سنوية', 'quantity' => 1, 'rate' => 45000]],
            [['description' => 'إعداد قوائم مالية', 'quantity' => 1, 'rate' => 12000], ['description' => 'تدقيق داخلي', 'quantity' => 1, 'rate' => 18000]],
            [['description' => 'تحليل مالي مبدئي', 'quantity' => 1, 'rate' => 8000], ['description' => 'إعداد إقرار ضريبي', 'quantity' => 1, 'rate' => 10000]],
        ];

        $n = min(25, max(15, $clients->count() * 2));
        for ($i = 0; $i < $n; $i++) {
            $client = $clients->isNotEmpty() ? $clients->random() : null;
            $template = $itemTemplates[array_rand($itemTemplates)];
            $items = [];
            $subtotal = 0;
            foreach ($template as $row) {
                $amount = $row['quantity'] * $row['rate'];
                $items[] = array_merge($row, ['amount' => $amount]);
                $subtotal += $amount;
            }
            $taxRate = 14;
            $taxAmount = round($subtotal * $taxRate / 100, 2);
            $total = $subtotal + $taxAmount;

            $estimateDate = Carbon::now()->subDays(rand(1, 120));
            $expiryDate = $estimateDate->copy()->addDays(rand(15, 60));
            $status = $statuses[array_rand($statuses)];

            Estimate::firstOrCreate(
                [
                    'estimate_number' => 'EST-'.now()->format('Y').'-'.str_pad((string) ($i + 500), 4, '0', STR_PAD_LEFT),
                ],
                [
                    'client_id' => $client?->id,
                    'client_name' => $client ? $client->name : 'عميل افتراضي '.($i + 1),
                    'client_email' => $client?->email,
                    'client_phone' => $client?->phone,
                    'client_address' => $client?->address,
                    'items' => $items,
                    'subtotal' => $subtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'currency' => 'EGP',
                    'status' => $status,
                    'estimate_date' => $estimateDate,
                    'expiry_date' => $expiryDate,
                    'description' => 'تقدير أتعاب خدمات محاسبية ومراجعة',
                    'notes' => 'صالح حتى تاريخ الانتهاء.',
                    'created_by' => $user->id,
                ]
            );
        }
        $this->command->info('   Estimates: '.$n.' records.');
    }

    private function seedProposals(User $user, $clients): void
    {
        $statuses = ['draft', 'sent', 'accepted', 'rejected'];
        $itemTemplates = [
            [['description' => 'عقد مراجعة سنوية', 'quantity' => 1, 'rate' => 36000], ['description' => 'متابعة شهرية', 'quantity' => 12, 'rate' => 1500]],
            [['description' => 'مراجعة سنوية - مرحلة أولى', 'quantity' => 1, 'rate' => 80000], ['description' => 'إعداد إقرار ضريبي', 'quantity' => 1, 'rate' => 60000]],
        ];

        $n = min(20, max(10, $clients->count() * 2));
        for ($i = 0; $i < $n; $i++) {
            $client = $clients->isNotEmpty() ? $clients->random() : null;
            $template = $itemTemplates[array_rand($itemTemplates)];
            $items = [];
            $subtotal = 0;
            foreach ($template as $row) {
                $amount = $row['quantity'] * $row['rate'];
                $items[] = array_merge($row, ['amount' => $amount]);
                $subtotal += $amount;
            }
            $taxRate = 14;
            $taxAmount = round($subtotal * $taxRate / 100, 2);
            $total = $subtotal + $taxAmount;

            $proposalDate = Carbon::now()->subDays(rand(1, 90));
            $expiryDate = $proposalDate->copy()->addDays(rand(14, 45));

            Proposal::firstOrCreate(
                [
                    'proposal_number' => 'PROP-'.now()->format('Y').'-'.str_pad((string) ($i + 300), 4, '0', STR_PAD_LEFT),
                ],
                [
                    'client_id' => $client?->id,
                    'client_name' => $client ? $client->name : 'عميل مقترح '.($i + 1),
                    'client_email' => $client?->email,
                    'client_phone' => $client?->phone,
                    'client_address' => $client?->address,
                    'items' => $items,
                    'subtotal' => $subtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'currency' => 'EGP',
                    'status' => $statuses[array_rand($statuses)],
                    'proposal_date' => $proposalDate,
                    'expiry_date' => $expiryDate,
                    'description' => 'عرض مقترح خدمات',
                    'notes' => null,
                    'created_by' => $user->id,
                ]
            );
        }
        $this->command->info('   Proposals: '.$n.' records.');
    }

    private function seedGovernmentInvoices(User $user): void
    {
        $entities = [
            'هيئة تنمية صناعة تكنولوجيا المعلومات',
            'وزارة الاتصالات وتكنولوجيا المعلومات',
            'الهيئة العامة للاستثمار',
            'جهاز تنمية المشروعات',
            'الجهاز المركزي للتعبئة العامة والإحصاء',
        ];
        $statuses = ['draft', 'submitted', 'approved', 'paid', 'rejected'];
        $itemTemplates = [
            [['description' => 'خدمات استشارية ضريبية', 'quantity' => 1, 'rate' => 50000], ['description' => 'تقارير مراجعة', 'quantity' => 1, 'rate' => 15000]],
            [['description' => 'مراجعة قانونية مالية', 'quantity' => 1, 'rate' => 120000]],
        ];

        for ($i = 0; $i < 15; $i++) {
            $template = $itemTemplates[array_rand($itemTemplates)];
            $items = [];
            $subtotal = 0;
            foreach ($template as $row) {
                $amount = $row['quantity'] * $row['rate'];
                $items[] = array_merge($row, ['amount' => $amount]);
                $subtotal += $amount;
            }
            $taxRate = 14;
            $taxAmount = round($subtotal * $taxRate / 100, 2);
            $total = $subtotal + $taxAmount;

            $invoiceDate = Carbon::now()->subDays(rand(1, 90));
            $dueDate = $invoiceDate->copy()->addDays(45);

            GovernmentInvoice::firstOrCreate(
                [
                    'invoice_number' => 'GOV-'.now()->format('Y').'-'.str_pad((string) ($i + 200), 4, '0', STR_PAD_LEFT),
                ],
                [
                    'government_entity' => $entities[array_rand($entities)],
                    'items' => $items,
                    'subtotal' => $subtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'currency' => 'EGP',
                    'status' => $statuses[array_rand($statuses)],
                    'invoice_date' => $invoiceDate,
                    'due_date' => $dueDate,
                    'description' => 'فاتورة خدمات حكومية',
                    'notes' => null,
                    'created_by' => $user->id,
                ]
            );
        }
        $this->command->info('   Government Invoices: 15 records.');
    }

    private function seedCreditNotes(User $user, $clients, $invoices): void
    {
        $statuses = ['draft', 'pending', 'approved', 'applied', 'rejected'];
        $reasons = ['إرجاع جزء من الخدمة', 'خصم اتفاقي', 'تصحيح خطأ في الفاتورة', 'إلغاء بند من الفاتورة', null];

        $n = min(20, max(10, $invoices->count() + 5));
        $usedRefs = [];
        for ($i = 0; $i < $n; $i++) {
            $invoice = $invoices->isNotEmpty() ? $invoices->random() : null;
            $client = $invoice ? ($invoice->client_id ? Client::find($invoice->client_id) : null) : ($clients->isNotEmpty() ? $clients->random() : null);
            if (! $client && $clients->isNotEmpty()) {
                $client = $clients->random();
            }

            $amount = $invoice ? round((float) $invoice->total * (rand(5, 30) / 100), 2) : (float) rand(500, 15000);
            $ref = 'CN-'.now()->format('Y').'-'.str_pad((string) ($i + 400), 4, '0', STR_PAD_LEFT);
            if (isset($usedRefs[$ref])) {
                continue;
            }
            $usedRefs[$ref] = true;

            CreditNote::firstOrCreate(
                ['credit_note_number' => $ref],
                [
                    'invoice_id' => $invoice?->id,
                    'client_id' => $client?->id,
                    'client_name' => $client ? $client->name : 'عميل إشعار '.($i + 1),
                    'invoice_number' => $invoice?->invoice_number,
                    'amount' => $amount,
                    'currency' => $invoice?->currency ?? 'EGP',
                    'status' => $statuses[array_rand($statuses)],
                    'issue_date' => Carbon::now()->subDays(rand(1, 60)),
                    'reason' => $reasons[array_rand($reasons)],
                    'description' => 'إشعار ائتمان مرتبط بفاتورة أو عميل',
                    'created_by' => $user->id,
                ]
            );
        }
        $this->command->info('   Credit Notes: '.$n.' records.');
    }
}
