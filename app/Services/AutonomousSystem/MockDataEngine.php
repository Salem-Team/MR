<?php

namespace App\Services\AutonomousSystem;

use App\Models\Client;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\User;
use App\Notifications\SystemNotification;

/**
 * Phase 4 — Professional Mock Data Engine
 * Generates realistic test data for clients, invoices, payments, notifications (when explicitly run).
 */
class MockDataEngine
{
    public function generate(array $options = []): array
    {
        $generated = [];
        $counts = $options['counts'] ?? [
            'clients' => 5,
            'invoices' => 10,
            'payments' => 5,
            'notifications' => 3,
        ];

        if (app()->environment('production')) {
            return ['skipped' => true, 'reason' => 'Mock data is disabled in production'];
        }

        try {
            if (($counts['clients'] ?? 0) > 0) {
                $generated['clients'] = $this->generateClients((int) $counts['clients']);
            }
            if (($counts['invoices'] ?? 0) > 0) {
                $generated['invoices'] = $this->generateInvoices((int) $counts['invoices']);
            }
            if (($counts['payments'] ?? 0) > 0) {
                $generated['payments'] = $this->generatePayments((int) $counts['payments']);
            }
            if (($counts['notifications'] ?? 0) > 0) {
                $generated['notifications'] = $this->generateNotifications((int) $counts['notifications']);
            }
        } catch (\Throwable $e) {
            $generated['error'] = $e->getMessage();
        }

        return $generated;
    }

    protected function generateClients(int $count): int
    {
        $created = 0;
        $faker = \Faker\Factory::create('ar_SA');
        for ($i = 0; $i < $count; $i++) {
            Client::create([
                'name' => $faker->company,
                'email' => $faker->unique()->companyEmail,
                'phone' => $faker->phoneNumber,
                'address' => $faker->address,
                'tax_number' => (string) $faker->numerify('##########'),
                'status' => 'active',
            ]);
            $created++;
        }

        return $created;
    }

    protected function generateInvoices(int $count): int
    {
        $clients = Client::limit(50)->pluck('id');
        if ($clients->isEmpty()) {
            return 0;
        }
        $period = FiscalPeriod::where('is_closed', false)->first();
        if (! $period) {
            return 0;
        }
        $created = 0;
        $faker = \Faker\Factory::create('ar_SA');
        for ($i = 0; $i < $count; $i++) {
            $total = $faker->randomFloat(2, 100, 50000);
            Invoice::create([
                'client_id' => $faker->randomElement($clients->toArray()),
                'invoice_number' => 'INV-'.strtoupper(uniqid()),
                'invoice_date' => $faker->dateTimeBetween('-1 year'),
                'due_date' => $faker->dateTimeBetween('now', '+60 days'),
                'subtotal' => $total,
                'tax_amount' => 0,
                'total' => $total,
                'status' => $faker->randomElement(['draft', 'sent', 'paid', 'overdue']),
                'currency' => 'EGP',
                'fiscal_period_id' => $period->id,
            ]);
            $created++;
        }

        return $created;
    }

    protected function generatePayments(int $count): int
    {
        $invoices = Invoice::whereIn('status', ['sent', 'overdue', 'partially_paid'])->limit(50)->get();
        if ($invoices->isEmpty()) {
            return 0;
        }
        $period = FiscalPeriod::where('is_closed', false)->first();
        $faker = \Faker\Factory::create('ar_SA');
        $created = 0;
        for ($i = 0; $i < $count && $invoices->isNotEmpty(); $i++) {
            $invoice = $invoices->random();
            $maxAmount = (float) $invoice->total - (float) $invoice->payments()->sum('amount');
            if ($maxAmount <= 0) {
                continue;
            }
            $amount = $faker->randomFloat(2, min(1, $maxAmount), $maxAmount);
            $clientName = $invoice->client?->name ?? 'عميل';
            Payment::create([
                'invoice_id' => $invoice->id,
                'client_id' => $invoice->client_id,
                'client_name' => $clientName,
                'invoice_number' => $invoice->invoice_number,
                'amount' => $amount,
                'currency' => $invoice->currency ?? 'EGP',
                'payment_date' => $faker->dateTimeBetween('-30 days'),
                'payment_method' => $faker->randomElement(['cash', 'bank_transfer', 'cheque']),
                'status' => 'pending',
                'description' => 'دفعة وهمية للاختبار',
                'fiscal_period_id' => $period?->id,
            ]);
            $created++;
        }

        return $created;
    }

    protected function generateNotifications(int $count): int
    {
        $user = User::first();
        if (! $user) {
            return 0;
        }
        $titles = ['تذكير بمهمة', 'إشعار نظام', 'تحديث محاسبة', 'تنبيه موعد'];
        $messages = ['تم إنشاء سجل تجريبي.', 'هذا إشعار وهمي من المنصة المستقلة.', 'تأكد من مراجعة التقارير.'];
        $faker = \Faker\Factory::create('ar_SA');
        for ($i = 0; $i < $count; $i++) {
            $user->notify(new SystemNotification(
                $faker->randomElement(['info', 'activity', 'success']),
                $faker->randomElement($titles),
                $faker->randomElement($messages),
                null,
                null,
                ['source' => 'autonomous_system_mock']
            ));
        }

        return $count;
    }
}
