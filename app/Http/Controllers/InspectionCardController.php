<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\InspectionCardService;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** «بطاقة المعاينة» في مرحلة المعاينة. */
class InspectionCardController extends Controller
{
    public function __construct(private InspectionCardService $cards) {}

    public function show(Request $request, Client $client): JsonResponse
    {
        $this->authorize('view', $client);
        abort_unless($this->cards->mayView($request->user(), $client) || $this->cards->mayEdit($request->user(), $client), 403, 'لا تملك صلاحية عرض بطاقة المعاينة');

        return response()->json($this->payload($request, $client));
    }

    public function save(Request $request, Client $client): JsonResponse
    {
        $this->authorize('view', $client);
        abort_unless($this->cards->mayEdit($request->user(), $client), 403, 'هذه المرحلة ليست مسؤوليتك');
        abort_unless($this->cards->row($client), 422, 'العميل لم يصل لمرحلة المعاينة');
        $data = $request->validate([
            'client_name' => ['nullable', 'string', 'max:120'],
            'client_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:200'],
            'area' => ['nullable', 'string', 'max:60'],
            'location' => ['nullable', 'string', 'max:2048'],
            'visit_at' => ['nullable', 'date_format:Y-m-d H:i'],
            'visit_to' => ['nullable', 'date_format:H:i'],
            'engineer_name' => ['nullable', 'string', 'max:80'],
            'engineer_phone' => ['nullable', 'string', 'max:40'],
            'delivery_text' => ['nullable', 'string', 'max:80'],
            'delivery_note' => ['nullable', 'string', 'max:80'],
            'bullets' => ['nullable', 'string', 'max:1000'],
            'generate' => ['boolean'],
        ]);
        $this->cards->save($client, $data);
        if ($request->boolean('generate')) {
            abort_unless($this->cards->generate($client, $request->user()), 503, 'حُفظت البيانات، لكن تعذّر إنشاء ملف PDF');
        }

        return response()->json($this->payload($request, $client));
    }

    public function pdf(Request $request, Client $client)
    {
        $this->authorize('view', $client);
        abort_unless($this->cards->mayView($request->user(), $client), 403);
        $bytes = $this->cards->pdf($client);
        abort_if($bytes === null, 503, 'تعذّر إنشاء ملف PDF');
        $filename = 'بطاقة_معاينة_'.$client->id.'.pdf';

        $response = $request->boolean('download')
            ? PdfExportHelper::pdfDownloadResponse($bytes, $filename)
            : response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="inspection-card-'.$client->id.'.pdf"']);
        // البطاقة تتغير مع كل حفظ
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function payload(Request $request, Client $client): array
    {
        return [
            'values' => $this->cards->values($client),
            'default_bullets' => $this->cards->auto($client)['bullets'],
            'fee' => $this->cards->seesFee($request->user(), $client) ? $this->cards->feeText($client) : 'مخفية',
            'can_edit' => $this->cards->row($client) !== null && $this->cards->mayEdit($request->user(), $client),
        ];
    }
}
