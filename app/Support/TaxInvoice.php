<?php

namespace App\Support;

use App\Models\Finance\Invoice;
use App\Models\ModuleSetting;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Storage;

/** الفاتورة الضريبية: بيانات المنشأة من الإعدادات، والترقيم، ورمز QR (المرحلة الأولى من هيئة الزكاة والضريبة). */
class TaxInvoice
{
    public const VAT_PATTERN = '/^3\d{13}3$/';

    /** @return array{name: string, vat_number: string, commercial_register: string, phone: string, address: string, logo: ?string} */
    public static function seller(): array
    {
        $seller = [];
        foreach (['name' => 'seller_name', 'vat_number' => 'vat_number', 'commercial_register' => 'commercial_register', 'phone' => 'phone', 'address' => 'address', 'logo' => 'logo'] as $field => $key) {
            $seller[$field] = (string) ModuleSetting::get("tax_invoice.$key");
        }

        return $seller;
    }

    public static function configured(): bool
    {
        $seller = self::seller();

        return $seller['name'] !== '' && preg_match(self::VAT_PATTERN, $seller['vat_number']) === 1;
    }

    /** القيم الابتدائية لنموذج الفاتورة. */
    public static function formDefaults(): array
    {
        return [
            'configured' => self::configured(),
            'tax_rate' => (float) ModuleSetting::get('tax_invoice.vat_rate'),
            'retention_percent' => (float) ModuleSetting::get('tax_invoice.retention_percent'),
            'currency' => ModuleSetting::get('tax_invoice.currency'),
        ];
    }

    /** تسلسل مستقل عن الفواتير العادية؛ رقم المحذوف لا يُعاد. */
    public static function nextNumber(): string
    {
        $prefix = (string) ModuleSetting::get('tax_invoice.prefix');
        $query = Invoice::withoutGlobalScopes()->where('is_tax_invoice', true)->where('invoice_number', 'like', $prefix.'%')->orderByDesc('id');
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
            $query->lockForUpdate();
        }
        $last = $query->pluck('invoice_number')
            ->map(fn ($n) => substr($n, strlen($prefix)))->filter(fn ($n) => ctype_digit($n))->max(fn ($n) => (int) $n);

        return $prefix.str_pad((string) max((int) $last + 1, (int) ModuleSetting::get('tax_invoice.start_number')), 5, '0', STR_PAD_LEFT);
    }

    /** محتوى QR بترميز TLV ثم Base64: الاسم، الرقم الضريبي، التاريخ والوقت، الإجمالي، الضريبة. */
    public static function qrPayload(Invoice $invoice): string
    {
        $values = [
            mb_strcut((string) ($invoice->seller['name'] ?? ''), 0, 255), // الطول بايت واحد
            (string) ($invoice->seller['vat_number'] ?? ''),
            $invoice->invoice_date->format('Y-m-d').'T'.$invoice->created_at->format('H:i:s').'Z',
            number_format((float) $invoice->total, 2, '.', ''),
            number_format((float) $invoice->tax_amount, 2, '.', ''),
        ];
        $tlv = '';
        foreach ($values as $i => $value) {
            $tlv .= chr($i + 1).chr(strlen($value)).$value;
        }

        return base64_encode($tlv);
    }

    /** بيانات قالب exports.tax-invoice. */
    public static function printData(Invoice $invoice): array
    {
        $logo = $invoice->seller['logo'] ?? '';
        $disk = Storage::disk('public');

        return [
            'invoice' => $invoice,
            'seller' => $invoice->seller ?? [],
            'settlement' => $invoice->settlement(),
            'logo_data_uri' => $logo !== '' && $disk->exists($logo)
                ? 'data:'.$disk->mimeType($logo).';base64,'.base64_encode($disk->get($logo))
                : Pdf\PdfExportHelper::logoDataUri(),
            'qr' => (new Builder(writer: new PngWriter, data: self::qrPayload($invoice), errorCorrectionLevel: ErrorCorrectionLevel::Low, size: 400, margin: 0))->build()->getDataUri(),
        ];
    }
}
