<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Models\Finance\JournalEntry;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\LedgerGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TripController extends Controller
{
    /**
     * Display a listing of trips
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Trip::with(['vehicle', 'driver', 'creator', 'sections.fields'])
            ->orderByDesc('trip_date')
            ->orderByDesc('created_at');

        // Apply filters
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->vehicle_id);
        }

        if ($request->filled('driver_id')) {
            $query->where('driver_id', $request->driver_id);
        }

        if ($request->filled('driver_type')) {
            $query->where('driver_type', $request->driver_type);
        }

        if ($request->filled('trip_date_from')) {
            $query->where('trip_date', '>=', $request->trip_date_from);
        }

        if ($request->filled('trip_date_to')) {
            $query->where('trip_date', '<=', $request->trip_date_to);
        }

        $trips = $query->paginate(15)->through(function ($trip) {
            return [
                'id' => $trip->id,
                'trip_name' => $trip->trip_name,
                'vehicle' => [
                    'id' => $trip->vehicle->id,
                    'name' => $trip->vehicle->name,
                    'plate_number' => $trip->vehicle->plate_number,
                ],
                'trip_date' => $trip->trip_date->format('Y-m-d'),
                'origin' => $trip->origin,
                'destination' => $trip->destination,
                'distance_km' => (float) $trip->distance_km,
                'duration_minutes' => $trip->duration_minutes,
                'cost' => (float) $trip->cost,
                'driver_type' => $trip->driver_type,
                'driver' => $trip->driver ? [
                    'id' => $trip->driver->id,
                    'name' => $trip->driver->name,
                ] : null,
                'external_driver_name' => $trip->external_driver_name,
                'created_at' => $trip->created_at?->format('Y-m-d H:i:s') ?? null,
            ];
        });

        // Get statistics
        $stats = [
            'total' => Trip::count(),
            'total_cost' => (float) Trip::sum('cost'),
            'total_distance' => (float) Trip::sum('distance_km'),
            'total_duration' => (int) Trip::sum('duration_minutes'),
        ];

        return Inertia::render('Transport/Trips/Index', [
            'trips' => $trips,
            'stats' => $stats,
            'vehicles' => $this->getCachedVehiclesForDropdown(),
            'employees' => $this->getCachedEmployeesForDropdown(),
            'filters' => $request->only(['vehicle_id', 'driver_id', 'driver_type', 'trip_date_from', 'trip_date_to']),
        ]);
    }

    /**
     * Show the form for creating a new trip
     */
    public function create(): InertiaResponse
    {
        return Inertia::render('Transport/Trips/Create', [
            'vehicles' => $this->getCachedVehiclesForDropdown(true),
            'employees' => $this->getCachedEmployeesForDropdown(),
            'projects' => $this->projectOptions(),
        ]);
    }

    /**
     * Store a newly created trip
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validateForm([
            'vehicle_id' => 'required|exists:vehicles,id',
            'project_id' => ['nullable', 'integer', \App\Models\Project::costPickableRule($request->user())],
            'trip_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trip_date' => 'required|date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'origin' => 'nullable|string|max:255',
            'destination' => 'nullable|string|max:255',
            'distance_km' => 'nullable|numeric|min:0',
            'cost' => 'required|numeric|min:0',
            'driver_type' => 'required|in:employee,external',
            'driver_id' => 'nullable|required_if:driver_type,employee|exists:users,id',
            'external_driver_name' => 'nullable|required_if:driver_type,external|string|max:255',
            'external_driver_phone' => 'nullable|string|max:20',
            'external_driver_id_number' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'sections' => 'nullable|array',
            'sections.*.name' => 'required|string|max:255',
            'sections.*.fields' => 'nullable|array',
            'sections.*.fields.*.key' => 'required|string|max:255',
            'sections.*.fields.*.value' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Calculate duration if times provided
            $durationMinutes = null;
            if ($request->start_time && $request->end_time) {
                $start = \Carbon\Carbon::parse($request->trip_date.' '.$request->start_time);
                $end = \Carbon\Carbon::parse($request->trip_date.' '.$request->end_time);
                $durationMinutes = (int) round($start->diffInMinutes($end));
            }

            $trip = Trip::create([
                'vehicle_id' => $validated['vehicle_id'],
                'trip_name' => $validated['trip_name'],
                'description' => $validated['description'] ?? null,
                'trip_date' => $validated['trip_date'],
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'duration_minutes' => $durationMinutes,
                'origin' => $validated['origin'] ?? null,
                'destination' => $validated['destination'] ?? null,
                'distance_km' => $validated['distance_km'] ?? null,
                'cost' => $validated['cost'],
                'driver_type' => $validated['driver_type'],
                'driver_id' => $validated['driver_type'] === 'employee' ? $validated['driver_id'] : null,
                'external_driver_name' => $validated['driver_type'] === 'external' ? ($validated['external_driver_name'] ?? null) : null,
                'external_driver_phone' => $validated['external_driver_phone'] ?? null,
                'external_driver_id_number' => $validated['external_driver_id_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'payment_method' => $validated['payment_method'] ?? null,
                'bank_account_id' => $validated['bank_account_id'] ?? null,
                'project_id' => $validated['project_id'] ?? null,
                'created_by' => Auth::id(),
            ]);

            // Create sections and fields
            if ($request->has('sections') && is_array($request->sections)) {
                foreach ($request->sections as $index => $sectionData) {
                    $section = $trip->sections()->create([
                        'name' => $sectionData['name'],
                        'order' => $index,
                    ]);

                    // Create fields for this section
                    if (isset($sectionData['fields']) && is_array($sectionData['fields'])) {
                        foreach ($sectionData['fields'] as $fieldIndex => $fieldData) {
                            $section->fields()->create([
                                'key' => $fieldData['key'],
                                'value' => $fieldData['value'] ?? null,
                                'order' => $fieldIndex,
                            ]);
                        }
                    }
                }
            }

            // Update vehicle status to in_use if needed
            $vehicle = Vehicle::find($validated['vehicle_id']);
            if ($vehicle && $vehicle->status === 'available') {
                $vehicle->update(['status' => 'in_use']);
            }

            // Create journal entry for trip cost
            event(new \App\Events\Transport\TripCreated($trip));

            DB::commit();

            return redirect()
                ->route('transport.trips.show', $trip)
                ->with('success', 'تم إنشاء الرحلة بنجاح');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في إنشاء الرحلة: '.$e->getMessage()]);
        }
    }

    /**
     * Display the specified trip
     */
    public function show(Trip $trip): InertiaResponse
    {
        $trip->load(['vehicle', 'driver', 'creator', 'sections.fields']);

        return Inertia::render('Transport/Trips/Show', [
            'trip' => [
                'id' => $trip->id,
                'trip_name' => $trip->trip_name,
                'description' => $trip->description,
                'vehicle' => [
                    'id' => $trip->vehicle->id,
                    'name' => $trip->vehicle->name,
                    'plate_number' => $trip->vehicle->plate_number,
                    'type' => $trip->vehicle->type,
                ],
                'trip_date' => $trip->trip_date->format('Y-m-d'),
                'start_time' => $trip->start_time,
                'end_time' => $trip->end_time,
                'duration_minutes' => $trip->duration_minutes,
                'origin' => $trip->origin,
                'destination' => $trip->destination,
                'distance_km' => (float) $trip->distance_km,
                'cost' => (float) $trip->cost,
                'driver_type' => $trip->driver_type,
                'driver' => $trip->driver ? [
                    'id' => $trip->driver->id,
                    'name' => $trip->driver->name,
                    'employee_code' => $trip->driver->employee_code,
                ] : null,
                'external_driver_name' => $trip->external_driver_name,
                'external_driver_phone' => $trip->external_driver_phone,
                'external_driver_id_number' => $trip->external_driver_id_number,
                'notes' => $trip->notes,
                'payment_method' => $trip->payment_method,
                'bank_account_id' => $trip->bank_account_id,
                'project_id' => $trip->project_id,
                'sections' => $trip->sections->map(function ($section) {
                    return [
                        'id' => $section->id,
                        'name' => $section->name,
                        'order' => $section->order,
                        'fields' => $section->fields->map(function ($field) {
                            return [
                                'id' => $field->id,
                                'key' => $field->key,
                                'value' => $field->value,
                                'order' => $field->order,
                            ];
                        })->values(),
                    ];
                })->values(),
                'creator' => $trip->creator ? [
                    'id' => $trip->creator->id,
                    'name' => $trip->creator->name,
                ] : null,
                'created_at' => $trip->created_at?->format('Y-m-d H:i:s') ?? null,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified trip
     */
    public function edit(Trip $trip): InertiaResponse
    {
        $trip->load(['vehicle', 'driver', 'sections.fields']);

        return Inertia::render('Transport/Trips/Edit', [
            'trip' => [
                'id' => $trip->id,
                'vehicle_id' => $trip->vehicle_id,
                'trip_name' => $trip->trip_name,
                'description' => $trip->description,
                'trip_date' => $trip->trip_date->format('Y-m-d'),
                'start_time' => $trip->start_time,
                'end_time' => $trip->end_time,
                'origin' => $trip->origin,
                'destination' => $trip->destination,
                'distance_km' => (float) $trip->distance_km,
                'cost' => (float) $trip->cost,
                'driver_type' => $trip->driver_type,
                'driver_id' => $trip->driver_id,
                'external_driver_name' => $trip->external_driver_name,
                'external_driver_phone' => $trip->external_driver_phone,
                'external_driver_id_number' => $trip->external_driver_id_number,
                'notes' => $trip->notes,
                'payment_method' => $trip->payment_method,
                'bank_account_id' => $trip->bank_account_id,
                'project_id' => $trip->project_id,
                'sections' => $trip->sections->map(function ($section) {
                    return [
                        'id' => $section->id,
                        'name' => $section->name,
                        'order' => $section->order,
                        'fields' => $section->fields->map(function ($field) {
                            return [
                                'id' => $field->id,
                                'key' => $field->key,
                                'value' => $field->value,
                                'order' => $field->order,
                            ];
                        })->values(),
                    ];
                })->values(),
            ],
            'vehicles' => $this->getCachedVehiclesForDropdown(true),
            'employees' => $this->getCachedEmployeesForDropdown(),
            'projects' => $this->projectOptions($trip->project_id),
        ]);
    }

    /**
     * Update the specified trip
     */
    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $validated = $request->validateForm([
            'vehicle_id' => 'required|exists:vehicles,id',
            'project_id' => ['nullable', 'integer', \App\Models\Project::costPickableRule($request->user(), $trip->project_id)],
            'trip_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trip_date' => 'required|date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'origin' => 'nullable|string|max:255',
            'destination' => 'nullable|string|max:255',
            'distance_km' => 'nullable|numeric|min:0',
            'cost' => 'required|numeric|min:0',
            'driver_type' => 'required|in:employee,external',
            'driver_id' => 'nullable|required_if:driver_type,employee|exists:users,id',
            'external_driver_name' => 'nullable|required_if:driver_type,external|string|max:255',
            'external_driver_phone' => 'nullable|string|max:20',
            'external_driver_id_number' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'sections' => 'nullable|array',
            'sections.*.name' => 'required|string|max:255',
            'sections.*.fields' => 'nullable|array',
            'sections.*.fields.*.key' => 'required|string|max:255',
            'sections.*.fields.*.value' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Calculate duration if times provided
            $durationMinutes = null;
            if ($request->start_time && $request->end_time) {
                $start = \Carbon\Carbon::parse($request->trip_date.' '.$request->start_time);
                $end = \Carbon\Carbon::parse($request->trip_date.' '.$request->end_time);
                $durationMinutes = (int) round($start->diffInMinutes($end));
            }

            $trip->update([
                'vehicle_id' => $validated['vehicle_id'],
                'trip_name' => $validated['trip_name'],
                'description' => $validated['description'] ?? null,
                'trip_date' => $validated['trip_date'],
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'duration_minutes' => $durationMinutes,
                'origin' => $validated['origin'] ?? null,
                'destination' => $validated['destination'] ?? null,
                'distance_km' => $validated['distance_km'] ?? null,
                'cost' => $validated['cost'],
                'driver_type' => $validated['driver_type'],
                'driver_id' => $validated['driver_type'] === 'employee' ? $validated['driver_id'] : null,
                'external_driver_name' => $validated['driver_type'] === 'external' ? ($validated['external_driver_name'] ?? null) : null,
                'external_driver_phone' => $validated['external_driver_phone'] ?? null,
                'external_driver_id_number' => $validated['external_driver_id_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'payment_method' => $validated['payment_method'] ?? null,
                'bank_account_id' => $validated['bank_account_id'] ?? null,
                'project_id' => $validated['project_id'] ?? null,
            ]);

            if ($trip->wasChanged('project_id') || ($trip->project_id && $trip->wasChanged('cost'))) {
                $this->repostTripEntry($trip);
            }

            // Delete old sections and create new ones
            $trip->sections()->delete();

            if ($request->has('sections') && is_array($request->sections)) {
                foreach ($request->sections as $index => $sectionData) {
                    $section = $trip->sections()->create([
                        'name' => $sectionData['name'],
                        'order' => $index,
                    ]);

                    if (isset($sectionData['fields']) && is_array($sectionData['fields'])) {
                        foreach ($sectionData['fields'] as $fieldIndex => $fieldData) {
                            $section->fields()->create([
                                'key' => $fieldData['key'],
                                'value' => $fieldData['value'] ?? null,
                                'order' => $fieldIndex,
                            ]);
                        }
                    }
                }
            }

            DB::commit();

            return redirect()
                ->route('transport.trips.show', $trip)
                ->with('success', 'تم تحديث الرحلة بنجاح');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في تحديث الرحلة: '.$e->getMessage()]);
        }
    }

    /** تغيير المشروع (أو تكلفة رحلة على مشروع) يعكس القيد القائم ويرحّل غيره؛ رحلة بلا قيد تبقى بلا قيد. */
    private function repostTripEntry(Trip $trip): void
    {
        $journal = app(JournalEntryService::class);
        $live = $journal->liveEntries('trip', $trip->id);
        if ($live->isEmpty()) {
            return;
        }

        LedgerGuard::run(function () use ($journal, $live, $trip) {
            $userId = Auth::id();
            $live->each(fn (JournalEntry $entry) => $journal->reversePosted($entry, $userId, onOriginalDate: $trip->cost > 0));
            if ($trip->cost > 0) {
                $journal->postEntry($journal->createFromTrip($trip), $userId);
            }
        }, $trip->tenant_id);
    }

    private function projectOptions(?int $keep = null): \Illuminate\Support\Collection
    {
        return \App\Models\Project::query()->costPickable(Auth::user(), $keep)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Remove the specified trip
     */
    public function destroy(Trip $trip): RedirectResponse
    {
        $this->authorize('transport.trips.delete');

        $hasPostedJe = JournalEntry::where('reference_type', 'trip')
            ->where('reference_id', $trip->id)
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return back()->with('error', 'لا يمكن حذف الرحلة لأنها مرتبطة بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        }

        DB::beginTransaction();
        try {
            // Update vehicle status if needed
            $vehicle = $trip->vehicle;
            if ($vehicle && $vehicle->status === 'in_use') {
                // Check if there are other active trips for this vehicle
                $activeTrips = Trip::where('vehicle_id', $vehicle->id)
                    ->where('id', '!=', $trip->id)
                    ->where('trip_date', '>=', now()->toDateString())
                    ->count();

                if ($activeTrips === 0) {
                    $vehicle->update(['status' => 'available']);
                }
            }

            $trip->delete();

            DB::commit();

            return redirect()
                ->route('transport.trips.index')
                ->with('success', 'تم حذف الرحلة بنجاح');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'فشل في حذف الرحلة');
        }
    }

    /**
     * Vehicles for dropdown (cached 5 min to reduce repeated queries).
     */
    private function getCachedVehiclesForDropdown(bool $withType = false): \Illuminate\Support\Collection
    {
        $key = $withType ? 'trip_vehicles_dropdown_full' : 'trip_vehicles_dropdown';
        $columns = $withType ? ['id', 'name', 'plate_number', 'type'] : ['id', 'name', 'plate_number'];

        return Cache::remember($key, 300, fn () => Vehicle::where('status', '!=', 'out_of_service')->get($columns));
    }

    /**
     * Active employees for dropdown (cached 5 min).
     */
    private function getCachedEmployeesForDropdown(): \Illuminate\Support\Collection
    {
        return Cache::remember('trip_employees_dropdown', 300, fn () => User::where('status', 'active')->get(['id', 'name', 'employee_code']));
    }
}
