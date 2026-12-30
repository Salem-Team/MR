<?php

namespace App\Services\Finance;

use App\Models\Client;
use App\Models\Finance\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Business logic for invoices (SaaS service layer).
 * Controllers should delegate create/update to this service.
 */
class InvoiceService
{
    public function createInvoice(array $data): Invoice
    {
        return DB::transaction(function () use ($data) {
            $client = isset($data['client_id']) ? Client::find($data['client_id']) : null;
            $invoice = new Invoice;
            $invoice->invoice_number = $data['invoice_number'] ?? $this->generateInvoiceNumber();
            $invoice->client_id = $data['client_id'] ?? null;
            $invoice->client_name = $data['client_name'] ?? $client?->name ?? '';
            $invoice->client_email = $data['client_email'] ?? $client?->email ?? '';
            $invoice->client_phone = $data['client_phone'] ?? $client?->phone ?? '';
            $invoice->client_address = $data['client_address'] ?? $client?->address ?? '';
            $invoice->contract_id = $data['contract_id'] ?? null;
            $invoice->project_id = $data['project_id'] ?? null;
            $invoice->items = $data['items'] ?? [];
            $invoice->subtotal = (float) ($data['subtotal'] ?? 0);
            $invoice->tax_rate = (float) ($data['tax_rate'] ?? \App\Models\ModuleSetting::get('accounting.default_tax_rate', 0));
            $invoice->tax_amount = (float) ($data['tax_amount'] ?? 0);
            $invoice->total = (float) ($data['total'] ?? 0);
            $invoice->currency = $data['currency'] ?? \App\Models\ModuleSetting::get('accounting.default_currency', 'EGP');
            $invoice->exchange_rate = $data['exchange_rate'] ?? 1;
            $invoice->status = $data['status'] ?? 'draft';
            $invoice->invoice_date = $data['invoice_date'] ?? now()->toDateString();
            $invoice->due_date = $data['due_date'] ?? null;
            $invoice->description = $data['description'] ?? null;
            $invoice->notes = $data['notes'] ?? null;
            $invoice->created_by = auth()->id();
            $invoice->fiscal_period_id = $data['fiscal_period_id'] ?? null;
            $invoice->save();

            return $invoice;
        });
    }

    public function updateInvoice(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $client = isset($data['client_id']) ? Client::find($data['client_id']) : null;
            $invoice->client_id = $data['client_id'] ?? $invoice->client_id;
            $invoice->client_name = $data['client_name'] ?? $client?->name ?? $invoice->client_name;
            $invoice->client_email = $data['client_email'] ?? $client?->email ?? $invoice->client_email;
            $invoice->client_phone = $data['client_phone'] ?? $client?->phone ?? $invoice->client_phone;
            $invoice->client_address = $data['client_address'] ?? $client?->address ?? $invoice->client_address;
            $invoice->contract_id = $data['contract_id'] ?? $invoice->contract_id;
            $invoice->project_id = $data['project_id'] ?? $invoice->project_id;
            $invoice->items = $data['items'] ?? $invoice->items;
            $invoice->subtotal = isset($data['subtotal']) ? (float) $data['subtotal'] : $invoice->subtotal;
            $invoice->tax_rate = isset($data['tax_rate']) ? (float) $data['tax_rate'] : $invoice->tax_rate;
            $invoice->tax_amount = isset($data['tax_amount']) ? (float) $data['tax_amount'] : $invoice->tax_amount;
            $invoice->total = isset($data['total']) ? (float) $data['total'] : $invoice->total;
            $invoice->currency = $data['currency'] ?? $invoice->currency;
            $invoice->exchange_rate = $data['exchange_rate'] ?? $invoice->exchange_rate;
            $invoice->status = $data['status'] ?? $invoice->status;
            $invoice->invoice_date = $data['invoice_date'] ?? $invoice->invoice_date?->format('Y-m-d');
            $invoice->due_date = $data['due_date'] ?? $invoice->due_date?->format('Y-m-d');
            $invoice->description = $data['description'] ?? $invoice->description;
            $invoice->notes = $data['notes'] ?? $invoice->notes;
            $invoice->fiscal_period_id = $data['fiscal_period_id'] ?? $invoice->fiscal_period_id;
            $invoice->save();

            return $invoice;
        });
    }

    public function generateInvoiceNumber(): string
    {
        return Invoice::generateInvoiceNumber();
    }
}
