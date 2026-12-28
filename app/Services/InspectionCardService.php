<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ModuleSetting;
use App\Models\User;
use App\Support\Pdf\ChromiumPdfRenderer;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Platform\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** «بطاقة المعاينة»: بيانات البطاقة (تلقائية + تعديلات محفوظة في meta صف المعاينة) وملف PDF. */
class InspectionCardService
{
    public const FIELDS = ['client_name', 'client_phone', 'address', 'area', 'location', 'visit_at', 'visit_to', 'engineer_name', 'engineer_phone', 'delivery_text', 'delivery_note', 'bullets'];

    /** ما لا تُنهى المعاينة بدونه. */
    private const REQUIRED = ['client_name' => 'اسم العميل', 'client_phone' => 'رقم العميل', 'address' => 'العنوان', 'area' => 'مساحة الموقع', 'location' => 'مكان المعاينة', 'visit_at' => 'موعد المعاينة', 'engineer_name' => 'المهندس لمناقشة العميل', 'engineer_phone' => 'موبايل المهندس'];

    private const FILE_PREFIX = 'inspection-card-';

    public function __construct(private ClientWorkflowService $workflow) {}

    /** آخر صف معاينة يحمل بيانات البطاقة، وإلا آخر صف معاينة. */
    public function row(Client $c): ?ClientAssignment
    {
        $rows = ClientAssignment::query()->where('client_id', $c->id)->where('stage', 'visit')->orderByDesc('id')->get();

        return $rows->first(fn (ClientAssignment $a) => isset($a->meta['card'])) ?? $rows->first();
    }

    /** نفس قاعدة ظهور مبلغ المعاينة: من لا يرى الأرقام لا يراه إلا إن كان محصّله أو مسجّله. */
    public function seesFee(User $u, Client $c): bool
    {
        if (! $u->isMoneyBlind()) {
            return true;
        }
        $m = $this->workflow->visitFeeRow($c)?->meta ?? [];

        return ! isset($m['fee_amount']) || in_array($u->id, [$m['fee_holder'] ?? null, $m['fee_by'] ?? null], true);
    }

    public function mayView(User $u, Client $c): bool
    {
        return $u->canStageFor($c, 'visit', 'view') && $this->seesFee($u, $c);
    }

    /** مسؤول المعاينة يملأ البطاقة حتى لو لا يرى المبلغ: هي شرط إنهاء مرحلته. */
    public function mayEdit(User $u, Client $c): bool
    {
        return $u->canStageFor($c, 'visit', 'view') && $u->canStageFor($c, 'visit', 'act') && $this->workflow->mayReviewDesign($c, $u);
    }

    /** سبب منع إنهاء المعاينة بسبب البطاقة، أو null. */
    public function blocker(Client $c): ?string
    {
        if (! isset($this->row($c)?->meta['card'])) {
            return 'املأ «بطاقة المعاينة» واحفظها أولاً';
        }
        $v = $this->values($c);
        $missing = array_filter(self::REQUIRED, fn (string $k) => trim($v[$k]) === '', ARRAY_FILTER_USE_KEY);

        return $missing ? 'أكمل «بطاقة المعاينة»: '.implode('، ', $missing) : null;
    }

    /** القيم المأخوذة من النظام قبل أي تعديل. */
    public function auto(Client $c): array
    {
        $booking = ClientAssignment::query()->where('client_id', $c->id)->where('stage', 'booking')->latest('id')->first();
        $area = trim((string) $c->unit_area);

        return [
            'client_name' => (string) $c->name,
            'client_phone' => (string) $c->phone,
            'address' => (string) ($c->address ?: $c->unit_location),
            'area' => is_numeric($area) ? $area.' م²' : $area,
            'location' => (string) $c->visit_location,
            'visit_at' => (string) ($booking?->meta['visit_at'] ?? ''),
            'visit_to' => '',
            'engineer_name' => $this->text('engineer_name'),
            'engineer_phone' => $this->text('engineer_phone'),
            'delivery_text' => $this->text('delivery_text'),
            'delivery_note' => $this->text('delivery_note'),
            'bullets' => $this->lines($this->text('bullets')),
        ];
    }

    public function values(Client $c): array
    {
        return array_merge($this->auto($c), $this->row($c)?->meta['card'] ?? []);
    }

    /** يُحفظ فقط ما يختلف عن التلقائي، فتظل بقية القيم تتبع بيانات العميل. */
    public function save(Client $c, array $input): void
    {
        $row = $this->row($c);
        $auto = $this->auto($c);
        $card = [];
        foreach (self::FIELDS as $f) {
            $v = trim((string) ($input[$f] ?? ''));
            $v = $f === 'bullets' ? $this->lines($v) : $v;
            if ($v !== '' && $v !== $auto[$f]) {
                $card[$f] = $v;
            }
        }
        $row->update(['meta' => [...($row->meta ?? []), 'card' => $card]]);
    }

    public function feeText(Client $c): string
    {
        $m = $this->workflow->visitFeeRow($c)?->meta ?? [];

        return match (true) {
            ! empty($m['fee_free']) => 'مجانية',
            isset($m['fee_amount']) => number_format((float) $m['fee_amount'], floor($m['fee_amount']) == $m['fee_amount'] ? 0 : 2).' ج.م',
            default => '',
        };
    }

    public function html(Client $c): string
    {
        $v = $this->values($c);
        $at = $v['visit_at'] !== '' ? rescue(fn () => Carbon::parse($v['visit_at']), null, false) : null;
        $time = fn (Carbon $t) => $t->format('g:i').' '.($t->hour < 12 ? 'ص' : 'م');
        $to = $v['visit_to'] !== '' ? rescue(fn () => Carbon::parse($v['visit_to']), null, false) : null;
        $isUrl = (bool) preg_match('/^https?:\/\//i', $v['location']);
        $days = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

        // decorative photos are no longer printed; only the logo banner stays
        $images = ['photo' => '', 'plan' => '', 'handshake' => ''];
        foreach (['header'] as $name) {
            $path = public_path("images/inspection/{$name}.jpg");
            $images[$name] = is_file($path) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path)) : '';
        }

        // the banner photo has the original company's logo in it
        if (Tenancy::current()) {
            $images['header'] = '';
        }

        $t = [];
        foreach (['title', 'company_name', 'company_numbers', 'benefits_title', 'payment_note', 'footer_title', 'footer_scheduled'] as $k) {
            $t[$k] = $this->text($k);
        }

        return view('exports.inspection-card', [
            'v' => $v,
            't' => $t,
            'img' => $images,
            'logo' => $images['header'] === '' ? PdfExportHelper::logoDataUri() : null,
            'fee' => $this->feeText($c),
            'mapUrl' => $isUrl ? $v['location'] : null,
            'place' => $isUrl ? $v['address'] : $v['location'],
            'day' => $at ? 'يوم '.$days[$at->dayOfWeek].' '.$at->format('j/n/Y') : '',
            'hours' => $at ? 'من الساعة '.$time($at).($to ? ' إلى '.$time($to) : '') : '',
        ])->render();
    }

    public function pdf(Client $c): ?string
    {
        return ChromiumPdfRenderer::renderHtmlToPdf($this->html($c));
    }

    /** يولّد الملف ويستبدل البطاقة المولّدة السابقة في ملفات العميل. */
    public function generate(Client $c, User $by): ?ClientDocument
    {
        $bytes = $this->pdf($c);
        if ($bytes === null) {
            return null;
        }
        $filename = self::FILE_PREFIX.$c->id.'-'.Str::random(16).'.pdf';
        $path = 'clients/documents/'.$filename;
        if (! Storage::disk('public')->put($path, $bytes)) {
            return null;
        }
        $old = ClientDocument::query()->where('client_id', $c->id)->where('file_type', ClientDocument::INSPECTION_CARD)
            ->where('filename', 'like', self::FILE_PREFIX.'%')->get();
        $name = 'بطاقة معاينة - '.$c->name.'.pdf';
        $doc = ClientDocument::create([
            'tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => $name, 'filename' => $filename,
            'original_filename' => $name, 'file_path' => $path, 'file_size' => strlen($bytes),
            'mime_type' => 'application/pdf', 'file_type' => ClientDocument::INSPECTION_CARD, 'uploaded_by' => $by->id,
        ]);
        foreach ($old as $d) {
            Storage::disk('public')->delete($d->file_path);
            $d->delete();
        }
        ClientActivity::log($c->id, $by->id, 'document_uploaded', 'تم إنشاء بطاقة المعاينة');

        return $doc;
    }

    /** عند إنهاء المعاينة: فشل الملف لا يوقف الإنهاء أبداً. */
    public function generateQuietly(Client $c, User $by): void
    {
        try {
            $this->generate($c->fresh() ?? $c, $by);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** بند في كل سطر بلا أسطر فارغة. */
    private function lines(string $text): string
    {
        return implode("\n", array_filter(array_map('trim', preg_split('/\R/u', $text)), fn (string $l) => $l !== ''));
    }

    private function text(string $key): string
    {
        return (string) ModuleSetting::get('inspection_card.'.$key, '');
    }
}
