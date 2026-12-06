<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCalendarEventRequest;
use App\Http\Requests\StoreQrCodeRequest;
use App\Http\Requests\UpdateQrCodeRequest;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\QrCode;
use App\Models\User;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class QrCodeController extends Controller
{
    /**
     * Display a listing of QR codes.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('qr.view');
        $query = QrCode::with('user')
            ->latest();

        // Search
        if ($request->has('search') && $request->search !== '') {
            $query->search($request->search);
        }

        // Filter by type
        if ($request->has('type') && $request->type !== '' && $request->type !== 'all') {
            $query->ofType($request->type);
        }

        // Filter by status
        if ($request->has('status') && $request->status !== '' && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Date range filter
        if ($request->has('date_from') && $request->date_from !== '') {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->has('date_to') && $request->date_to !== '') {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $qrCodes = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Transform for frontend
        $qrCodes->getCollection()->transform(function ($qr) {
            return [
                'id' => $qr->id,
                'title' => $qr->title,
                'content' => $qr->content,
                'type' => $qr->type,
                'typeLabel' => $qr->type_label,
                'status' => $qr->status,
                'statusLabel' => $qr->status_label,
                'statusColor' => $qr->status_color,
                'scans' => $qr->scans_count,
                'createdAt' => $qr->created_at?->format('Y-m-d') ?? null,
                'lastScanned' => $qr->last_scanned_at?->format('Y-m-d'),
                'daysAgo' => $qr->days_since_last_scan,
                'qrImagePath' => $qr->qr_image_path,
                'qrImageUrl' => $qr->qr_image_url,
                'scanUrl' => $qr->scan_url,
                'isExpired' => $qr->is_expired,
            ];
        });

        // Statistics
        $stats = [
            'total' => QrCode::count(),
            'active' => QrCode::active()->count(),
            'inactive' => QrCode::inactive()->count(),
            'totalScans' => QrCode::sum('scans_count'),
            'uniqueTypes' => QrCode::distinct('type')->count('type'),
        ];

        return Inertia::render('QR/Index', [
            'qrCodes' => $qrCodes,
            'stats' => $stats,
            'filters' => $request->only(['search', 'type', 'status', 'date_from', 'date_to']),
        ]);
    }

    /**
     * Show the form for creating a new QR code.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('qr.create');

        return Inertia::render('QR/Create');
    }

    /**
     * Store a newly created QR code.
     */
    public function store(StoreQrCodeRequest $request): RedirectResponse
    {
        $this->authorize('qr.create');
        $validated = $request->validated();
        $validated['user_id'] = auth()->id();

        // Handle logo upload
        if ($request->hasFile('logo')) {
            $validated['logo_path'] = $request->file('logo')->store('qr-logos', 'public');
        }

        // Set default values
        $validated['status'] = $validated['status'] ?? 'active';
        $validated['logo_size'] = $validated['logo_size'] ?? 50;
        $validated['size'] = $validated['size'] ?? 200;
        $validated['margin'] = $validated['margin'] ?? 10;
        $validated['background_color'] = $validated['background_color'] ?? '#FFFFFF';
        $validated['foreground_color'] = $validated['foreground_color'] ?? '#000000';

        $qrCode = QrCode::create($validated);

        return redirect()
            ->route('qr.index')
            ->with('success', 'تم إنشاء رمز QR بنجاح');
    }

    /**
     * Display the specified QR code.
     */
    public function show(QrCode $qr): InertiaResponse
    {
        $this->authorize('qr.view');
        $qr->load('user');

        // Get all active users (employees) for meeting attendees
        $users = User::where('status', 'active')
            ->whereIn('role', ['superadmin', 'admin', 'staff', 'employee'])
            ->select('id', 'name', 'email', 'role')
            ->orderBy('name')
            ->get();

        // Get all active clients for meeting attendees
        $clients = Client::where('status', 'active')
            ->select('id', 'name', 'email', 'company', 'sort_order')
            ->registryOrdered()
            ->get();

        return Inertia::render('QR/Show', [
            'qrCode' => [
                'id' => $qr->id,
                'title' => $qr->title,
                'content' => $qr->content,
                'type' => $qr->type,
                'typeLabel' => $qr->type_label,
                'status' => $qr->status,
                'statusLabel' => $qr->status_label,
                'statusColor' => $qr->status_color,
                'logoPath' => $qr->logo_path,
                'logoSize' => $qr->logo_size,
                'size' => $qr->size,
                'margin' => $qr->margin,
                'backgroundColor' => $qr->background_color,
                'foregroundColor' => $qr->foreground_color,
                'qrImagePath' => $qr->qr_image_path,
                'qrImageUrl' => $qr->qr_image_url,
                'scanUrl' => $qr->scan_url,
                'scans' => $qr->scans_count,
                'lastScanned' => $qr->last_scanned_at?->format('Y-m-d H:i'),
                'expiresAt' => $qr->expires_at?->format('Y-m-d'),
                'notes' => $qr->notes,
                'createdAt' => $qr->created_at?->format('Y-m-d') ?? null,
                'updatedAt' => $qr->updated_at?->format('Y-m-d H:i') ?? null,
                'isExpired' => $qr->is_expired,
                'daysAgo' => $qr->days_since_last_scan,
                'user' => [
                    'id' => $qr->user->id,
                    'name' => $qr->user->name,
                ],
            ],
            'users' => $users,
            'clients' => $clients,
        ]);
    }

    /**
     * Show the form for editing the specified QR code.
     */
    public function edit(QrCode $qr): InertiaResponse
    {
        $this->authorize('qr.edit');

        return Inertia::render('QR/Edit', [
            'qrCode' => [
                'id' => $qr->id,
                'title' => $qr->title,
                'content' => $qr->content,
                'type' => $qr->type,
                'status' => $qr->status,
                'logoPath' => $qr->logo_path,
                'logoSize' => $qr->logo_size,
                'size' => $qr->size,
                'margin' => $qr->margin,
                'backgroundColor' => $qr->background_color,
                'foregroundColor' => $qr->foreground_color,
                'qrImagePath' => $qr->qr_image_path,
                'qrImageUrl' => $qr->qr_image_url,
                'scanUrl' => $qr->scan_url,
                'expiresAt' => $qr->expires_at?->format('Y-m-d'),
                'notes' => $qr->notes,
                'scans' => $qr->scans_count,
                'createdAt' => $qr->created_at?->format('Y-m-d') ?? null,
                'lastScanned' => $qr->last_scanned_at?->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Update the specified QR code.
     */
    public function update(UpdateQrCodeRequest $request, QrCode $qr): RedirectResponse
    {
        $this->authorize('qr.edit');
        $validated = $request->validated();

        $qr->update($validated);

        // Refresh the QR code data to get the updated image
        $qr->refresh();

        return redirect()
            ->route('qr.edit', $qr)
            ->with('success', 'تم تحديث رمز QR بنجاح');
    }

    /**
     * Remove the specified QR code.
     */
    public function destroy(QrCode $qr): RedirectResponse
    {
        $this->authorize('qr.delete');
        // Delete logo file if exists
        if ($qr->logo_path && Storage::disk('public')->exists($qr->logo_path)) {
            Storage::disk('public')->delete($qr->logo_path);
        }

        // Delete QR image if exists
        if ($qr->qr_image_path && Storage::disk('public')->exists($qr->qr_image_path)) {
            Storage::disk('public')->delete($qr->qr_image_path);
        }

        $qr->delete();

        return redirect()
            ->route('qr.index')
            ->with('success', 'تم حذف رمز QR بنجاح');
    }

    /**
     * Toggle QR code status.
     */
    public function toggleStatus(QrCode $qr): RedirectResponse
    {
        $this->authorize('qr.edit');
        $qr->toggleStatus();

        $message = $qr->status === 'active'
            ? 'تم تفعيل رمز QR بنجاح'
            : 'تم تعطيل رمز QR بنجاح';

        return redirect()
            ->back()
            ->with('success', $message);
    }

    /**
     * Track QR code scan (public endpoint).
     */
    public function scan(Request $request, QrCode $qr)
    {
        if ($qr->status !== 'active' || $qr->is_expired) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'رمز QR غير نشط أو منتهي الصلاحية',
                ], 404);
            }

            return response()->view('qr.scan-landing', [
                'title' => 'غير متاح',
                'body' => 'رمز QR غير نشط أو منتهي الصلاحية.',
                'hint' => '',
            ], 404);
        }

        $qr->incrementScans();

        $generator = app(\App\Services\QrCodeGeneratorService::class);

        try {
            $actualContent = $generator->generateContent($qr->type, $qr->content);
        } catch (\Throwable) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'محتوى الرمز غير صالح',
                ], 422);
            }

            return response()->view('qr.scan-landing', [
                'title' => 'تعذر الفتح',
                'body' => 'تعذر قراءة محتوى هذا الرمز. يُرجى مراجعة الإعدادات من لوحة التحكم.',
                'hint' => '',
            ], 422);
        }

        $awayTypes = ['url', 'phone', 'whatsapp', 'email', 'sms'];

        if (in_array($qr->type, $awayTypes, true)) {
            return redirect()->away($actualContent);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'type' => $qr->type,
                'content' => $actualContent,
                'message' => 'تم مسح رمز QR بنجاح',
            ]);
        }

        $title = match ($qr->type) {
            'wifi' => 'شبكة Wi‑Fi',
            'vcard' => 'بطاقة اتصال',
            'text' => $qr->title,
            default => $qr->title,
        };

        $hint = match ($qr->type) {
            'wifi' => 'انسخ السلسلة أدناه أو استخدم جهازًا يدعم رموز شبكة Wi‑Fi.',
            'vcard' => 'يمكن نسخ بيانات بطاقة الاتصال أو حفظها لدى جهات الاتصال.',
            default => '',
        };

        return response()->view('qr.scan-landing', [
            'title' => $title,
            'body' => $actualContent,
            'hint' => $hint,
        ]);
    }

    /**
     * Download QR code as PDF.
     */
    public function download(QrCode $qr)
    {
        $this->authorize('qr.view');
        if (! $qr->qr_image_path || ! Storage::disk('public')->exists($qr->qr_image_path)) {
            return redirect()
                ->back()
                ->withErrors(['qr' => 'صورة رمز QR غير متوفرة']);
        }

        $filePath = Storage::disk('public')->path($qr->qr_image_path);

        return response()->download($filePath, branding()->exportFilename('qr-code-'.$qr->id, 'png'));
    }

    /**
     * Get QR code statistics.
     */
    public function statistics(): InertiaResponse
    {
        $this->authorize('qr.view');
        $stats = [
            'total' => QrCode::count(),
            'active' => QrCode::active()->count(),
            'inactive' => QrCode::inactive()->count(),
            'expired' => QrCode::expired()->count(),
            'totalScans' => QrCode::sum('scans_count'),
            'byType' => QrCode::selectRaw('type, COUNT(*) as count, SUM(scans_count) as scans')
                ->groupBy('type')
                ->get()
                ->mapWithKeys(fn ($item) => [$item->type => [
                    'count' => $item->count,
                    'scans' => $item->scans,
                ]]),
        ];

        return Inertia::render('QR/Statistics', [
            'statistics' => $stats,
        ]);
    }

    /**
     * Export QR codes to PDF.
     */
    public function exportPdf(Request $request)
    {
        $this->authorize('qr.export');
        $query = QrCode::with('user')
            ->latest();

        // Apply same filters as index
        if ($request->has('search') && $request->search !== '') {
            $query->search($request->search);
        }

        if ($request->has('type') && $request->type !== '' && $request->type !== 'all') {
            $query->ofType($request->type);
        }

        if ($request->has('status') && $request->status !== '' && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $qrCodes = $query->get();

        $rows = $qrCodes->map(static fn (QrCode $qr): array => [
            'title' => $qr->title,
            'type' => $qr->type_label,
            'status' => $qr->status_label,
            'scans' => (int) $qr->scans_count,
            'created_at' => $qr->created_at?->format('Y-m-d'),
            'content' => $qr->content,
            'scan_url' => $qr->scan_url,
        ])->all();

        $pdf = PdfExportHelper::generatePdf('exports.qr-codes-pdf', [
            'title' => 'تقرير رموز QR',
            'office_name' => branding()->displayName(),
            'rows' => $rows,
            'filters' => $request->only(['search', 'type', 'status']),
            'count' => count($rows),
        ], 'a4', 'landscape');

        return $pdf->download(
            branding()->exportFilename('qr-codes-report-'.now()->format('Ymd-His'), 'pdf')
        );
    }

    /**
     * Clean up QR codes without valid images.
     */
    public function cleanup(): RedirectResponse
    {
        $this->authorize('qr.delete');
        $deletedCount = 0;

        QrCode::query()->chunk(100, function ($qrCodes) use (&$deletedCount) {
            foreach ($qrCodes as $qrCode) {
                $hasValidImage = false;

                // Check if QR image exists
                if ($qrCode->qr_image_path && Storage::disk('public')->exists($qrCode->qr_image_path)) {
                    $hasValidImage = true;
                }

                if (! $hasValidImage) {
                    // Delete logo file if exists
                    if ($qrCode->logo_path && Storage::disk('public')->exists($qrCode->logo_path)) {
                        Storage::disk('public')->delete($qrCode->logo_path);
                    }

                    $qrCode->delete();
                    $deletedCount++;
                }
            }
        });

        $message = $deletedCount > 0
            ? "تم حذف {$deletedCount} رمز QR بدون صور بنجاح"
            : 'جميع رموز QR لديها صور صالحة';

        return redirect()
            ->route('qr.index')
            ->with('success', $message);
    }

    /**
     * Store a meeting from QR Show page
     */
    public function storeMeeting(StoreCalendarEventRequest $request, QrCode $qr): RedirectResponse
    {
        $this->authorize('qr.edit');
        $data = $request->validated();
        $data['user_id'] = auth()->id();
        $data['type'] = 'meeting';
        $data['color'] = $data['color'] ?? '#997B1B';

        // Create calendar event
        $event = CalendarEvent::create($data);

        // Get attendees (users and clients)
        $attendeeIds = $data['attendees'] ?? [];
        $attendeeUserIds = [];

        // Separate user IDs
        foreach ($attendeeIds as $attendeeId) {
            if (is_numeric($attendeeId) && $attendeeId > 0) {
                if (User::where('id', $attendeeId)->exists()) {
                    $attendeeUserIds[] = $attendeeId;
                }
            }
        }

        // Update attendees
        $event->update(['attendees' => $attendeeUserIds]);

        return redirect()
            ->route('qr.show', $qr)
            ->with('success', 'تم إنشاء الاجتماع بنجاح وتم إرسال الإشعارات للمشاركين.');
    }
}
