<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DoctorShiftResource;
use App\Http\Resources\DoctorVisitResource;
use App\Models\Doctor; // General clinic shift
use App\Models\DoctorShift;
use App\Models\DoctorVisit;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\WhatsAppCloudApiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http as HttpClient;
use Illuminate\Support\Facades\Log;

class DoctorShiftController extends Controller
{
    public const WHATSAPP_SHIFT_SUMMARY_TEMPLATE = 'doctor_shift_summary_v4';

    public const WHATSAPP_SHIFT_SUMMARY_LANGUAGE = 'ar';

    /**
     * Check if the current shift is closed and prevent doctor shift creation if so
     */
    private function checkShiftIsOpen()
    {
        $currentGeneralShift = Shift::orderBy('id', 'desc')->first();

        if (! $currentGeneralShift) {
            return response()->json(['message' => 'لا توجد وردية   لبدء .'], 400);
        }

        // Check if shift is closed by either is_closed flag or closed_at timestamp
        if ($currentGeneralShift->is_closed || $currentGeneralShift->closed_at !== null) {
            return response()->json(['message' => 'لا يمكن فتح وردية طبيب جديد. الوردية مغلقة حالياً.'], 400);
        }

        return $currentGeneralShift;
    }

    /**
     * Get a list of currently active doctor shifts.
     * Used by the DoctorsTabs on the ClinicPage.
     */
    public function getActiveShifts(Request $request)
    {
        $query = DoctorShift::with([
            'doctor',
            'doctor.specialist:id,name,firestore_id',
        ])
            ->withCount('doctorVisits as patients_count'); // Use withCount instead of N+1 queries

        $clinicShiftId = $request->input('clinic_shift_id');

        if ($clinicShiftId) {
            $query->where('shift_id', $clinicShiftId);
        }

        // Only restrict to open doctor shifts when browsing the latest (current) clinic
        // shift. For an older shift, return all of its doctor shifts regardless of status.
        $isCurrentShift = ! $clinicShiftId || (int) $clinicShiftId === (int) Shift::max('id');
        if ($isCurrentShift) {
            $query->where('status', 1);
        }

        $activeDoctorShifts = $query->get();

        return DoctorShiftResource::collection($activeDoctorShifts);
    }

    public function moneyCash(Request $request, DoctorShift $doctorShift)
    {
        return $doctorShift->doctor_credit_cash();
    }

    /**
     * Start a new shift session for a doctor.
     * This might be called by an admin or the doctor themselves.
     */
    public function startShift(Request $request)
    {
        // Permission check
        // if (!Auth::user()->can('start doctor_shift')) {
        //     return response()->json(['message' => 'Unauthorized'], 403);
        // }
        // if (!Auth::user()->can('start doctor_shifts')) {
        //     return response()->json(['message' => 'لا يمكنك فتح وردية هذا الطبيب لأنك ليس لديك صلاحية للقيام بذلك.'], 403);
        // }

        // Check if shift is open before proceeding
        $shiftCheck = $this->checkShiftIsOpen();
        if ($shiftCheck instanceof \Illuminate\Http\JsonResponse) {
            return $shiftCheck; // Return error response if shift is closed
        }
        $currentGeneralShift = $shiftCheck;

        $validated = $request->validate([
            'doctor_id' => 'required|exists:doctors,id',
            // 'shift_id' => 'required|exists:shifts,id', // If a doctor can only have one session per general shift
            // 'start_time' => 'nullable|date_format:Y-m-d H:i:s', // Optional, defaults to now
        ]);

        // Check if this doctor already has an active shift for this general shift
        $existingActiveShift = DoctorShift::where('doctor_id', $validated['doctor_id'])
            // ->where('shift_id', $validated['shift_id']) // If a doctor can only have one session per general shift
            ->where('status', true) // Active
            ->first();

        if ($existingActiveShift) {
            // close all other shifts
            DoctorShift::where('doctor_id', $validated['doctor_id'])
                ->where('status', true)
                ->update(['status' => false]);
            // return response()->json(['message' => 'هذا الطبيب لديه وردية عمل مفتوحة بالفعل.'], 409); // 409 Conflict
        }

        $doctorShift = DoctorShift::create([
            'doctor_id' => $validated['doctor_id'],
            'shift_id' => $currentGeneralShift->id,
            'user_id' => Auth::id(), // User initiating this action
            'start_time' => $request->input('start_time', Carbon::now()),
            'status' => true, // Mark as active
        ]);

        $doctorShift->load(['doctor', 'user', 'generalShift']);
        $this->emitDoctorShiftOpened($doctorShift);

        return new DoctorShiftResource($doctorShift);
    }

    /**
     * End an active shift session for a doctor.
     */
    public function endShift(Request $request, DoctorShift $doctorShift) // Route model binding
    {
        // Permission check
        // if (!Auth::user()->can('end doctor_shift')) {
        //     return response()->json(['message' => 'Unauthorized'], 403);
        // }
        // if (!Auth::user()->can('end doctor_shifts')) {
        //     return response()->json(['message' => 'لا يمكنك إغلاق وردية هذا الطبيب لأنك ليس لديك صلاحية للقيام بذلك.'], 403);
        // }

        if (! $doctorShift->status) { // If already closed
            return response()->json(['message' => 'وردية عمل هذا الطبيب مغلقة بالفعل.'], 400);
        }

        if ($doctorShift->user_id !== Auth::id() && ! Auth::user()->hasRole('admin')) {
            $userwhoOpenedShift = User::find($doctorShift->user_id);
            $name = $userwhoOpenedShift->name;

            return response()->json(['message' => "فقط الموظف  $name يمكنه إغلاق وردية هذا الطبيب."], 403);
        }

        $validated = $request->validate([
            // 'end_time' => 'nullable|date_format:Y-m-d H:i:s|after_or_equal:start_time',
            // You might add fields for cash reconciliation here if done at shift end
        ]);

        $doctorShift->update([
            'status' => false, // Mark as closed
            'end_time' => $request->input('end_time', Carbon::now()),
            // Potentially update other fields like reconciled amounts by Auth::id()
        ]);

        $doctorShift->load(['doctor', 'user', 'generalShift']);
        $this->emitDoctorShiftClosed($doctorShift);

        return new DoctorShiftResource($doctorShift);
    }

    public function moneyInsu(Request $request, DoctorShift $doctorShift)
    {
        return $doctorShift->doctor_credit_company;
    }

    public function totalMoney(Request $request, DoctorShift $doctorShift)
    {
        return $doctorShift->doctor_credit_cash() + $doctorShift->doctor_credit_company + $doctorShift->doctor->static_wage;
    }

    /**
     * Display a listing of the DoctorShift resources.
     * This serves as the data source for reports like the "Doctor Shifts Report".
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    // public function index(Request $request)
    // {
    //     // Permission check: e.g., can('list all_doctor_shifts') or 'view doctor_shift_reports'
    //     // if (!Auth::user()->can('list all_doctor_shifts')) {
    //     //     return response()->json(['message' => 'Unauthorized'], 403);
    //     // }

    //     $request->validate([
    //         'page' => 'nullable|integer|min:1',
    //         'per_page' => 'nullable|integer|min:5|max:100', // Control items per page
    //         'date_from' => 'nullable|date_format:Y-m-d',
    //         'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
    //         'doctor_id' => 'nullable|integer|exists:doctors,id',
    //         'doctor_name_search' => 'nullable|string|max:255', // For searching by doctor name
    //         'user_id_opened' => 'nullable|integer|exists:users,id', // User who started the DoctorShift
    //         'status' => 'nullable|string|in:0,1,all', // '0' for closed, '1' for open, 'all' for both
    //         'shift_id' => 'nullable|integer|exists:shifts,id', // Filter by general clinic shift ID
    //         'sort_by' => 'nullable|string|in:start_time,end_time,doctor_name,user_name,status', // Allowed sort fields
    //         'sort_direction' => 'nullable|string|in:asc,desc',
    //     ]);

    //     $query = DoctorShift::with([
    //         'doctor:id,name,specialist_id', // Eager load doctor with specialist_id
    //         'doctor.specialist:id,name',    // Eager load specialist details
    //         'user:id,name,username',        // User who opened/managed the DoctorShift record
    //         'generalShift:id,created_at,closed_at', // The main clinic shift
    //         // Optional: Eager load counts for quick display if needed, but can make query heavier
    //         // 'doctorVisitsCount' => fn($q) => $q->selectRaw('count(*) as aggregate'),
    //     ]);

    //     // Filtering
    //     if ($request->filled('doctor_id')) {
    //         $query->where('doctor_id', $request->doctor_id);
    //     }
    //     if ($request->filled('doctor_name_search')) {
    //         $searchTerm = $request->doctor_name_search;
    //         $query->whereHas('doctor', function ($q) use ($searchTerm) {
    //             $q->where('name', 'LIKE', "%{$searchTerm}%");
    //         });
    //     }
    //     if ($request->filled('user_id_opened')) {
    //         $query->where('user_id', $request->user_id_opened);
    //     }
    //     if ($request->has('status') && $request->status !== 'all' && $request->status !== '') {
    //         $query->where('status', (bool)$request->status);
    //     }
    //     if ($request->filled('date_from')) {
    //         $query->whereDate('start_time', '>=', Carbon::parse($request->date_from)->startOfDay());
    //     }
    //     if ($request->filled('date_to')) {
    //         // If filtering by end_time, need to be careful if end_time can be null for open shifts
    //         // For start_time based filtering:
    //         $query->whereDate('start_time', '<=', Carbon::parse($request->date_to)->endOfDay());
    //         // Or if you want to include shifts that *ended* within the range:
    //         // $query->where(function ($q) use ($request) {
    //         //     $q->whereBetween('start_time', [Carbon::parse($request->date_from)->startOfDay(), Carbon::parse($request->date_to)->endOfDay()])
    //         //       ->orWhereBetween('end_time', [Carbon::parse($request->date_from)->startOfDay(), Carbon::parse($request->date_to)->endOfDay()]);
    //         // });
    //     }
    //     if ($request->filled('shift_id')) {
    //         $query->where('shift_id', $request->shift_id);
    //     }

    //     // Sorting
    //     $sortBy = $request->input('sort_by', 'start_time');
    //     $sortDirection = $request->input('sort_direction', 'desc');

    //     if ($sortBy === 'doctor_name') {
    //         // Sort by related table requires join or more complex subquery for optimal performance
    //         // For simplicity with eager loading, you might sort on collection after fetching,
    //         // or use a join. Let's try with a join for DB-level sorting.
    //         $query->join('doctors', 'doctor_shifts.doctor_id', '=', 'doctors.id')
    //               ->orderBy('doctors.name', $sortDirection)
    //               ->select('doctor_shifts.*'); // Important to select all columns from doctor_shifts
    //     } elseif ($sortBy === 'user_name') {
    //         $query->join('users', 'doctor_shifts.user_id', '=', 'users.id')
    //               ->orderBy('users.name', $sortDirection)
    //               ->select('doctor_shifts.*');
    //     } else {
    //         $query->orderBy($sortBy, $sortDirection);
    //     }
    //      // Add secondary sort for consistency
    //     if ($sortBy !== 'start_time') {
    //         $query->orderBy('start_time', 'desc');
    //     }

    //     $perPage = $request->input('per_page', 15); // Default items per page
    //     $doctorShifts = $query->paginate($perPage);

    //     return DoctorShiftResource::collection($doctorShifts);
    // }
    /**
     * Display a listing of the DoctorShift resources for reporting.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        $request->validate([
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:5|max:100',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'doctor_id' => 'nullable|integer|exists:doctors,id',
            'doctor_name_search' => 'nullable|string|max:255',
            'user_id_opened' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|string|in:0,1,all',
            'shift_id' => 'nullable|integer|exists:shifts,id',
            'sort_by' => 'nullable|string|in:start_time,end_time,doctor_name,user_name,status,total_entitlement,id',
            'sort_direction' => 'nullable|string|in:asc,desc',
            // include_financials is handled by $request->boolean() - no strict validation needed
        ]);

        $query = DoctorShift::with([
            'doctor',
            'doctor.specialist:id,name',
            'user:id,name,username',
            'generalShift:id,created_at,closed_at',
        ])
            ->withCount('doctorVisits as patients_count');

        // Filtering
        if ($request->filled('doctor_id')) {
            $query->where('doctor_id', $request->doctor_id);
        }
        if ($request->filled('doctor_name_search')) {
            $searchTerm = $request->doctor_name_search;
            $query->whereHas('doctor', function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%");
            });
        }
        if ($request->filled('user_id_opened')) {
            $query->where('user_id', $request->user_id_opened);
        }
        if ($request->has('status') && $request->status !== 'all' && $request->status !== '') {
            $query->where('status', (bool) $request->status);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', Carbon::parse($request->date_from)->startOfDay());
        }
        if ($request->filled('today')) {
            $query->whereDate('created_at', '>=', Carbon::today()->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', Carbon::parse($request->date_to)->endOfDay());
        }
        if ($request->filled('shift_id')) {
            $query->where('shift_id', $request->shift_id);
        }

        // Sorting
        $sortBy = $request->input('sort_by', 'start_time');
        $sortDirection = $request->input('sort_direction', 'desc');

        if ($sortBy === 'doctor_name') {
            $query->join('doctors', 'doctor_shifts.doctor_id', '=', 'doctors.id')
                ->orderBy('doctors.name', $sortDirection)
                ->select('doctor_shifts.*');
        } elseif ($sortBy === 'user_name') {
            $query->join('users', 'doctor_shifts.user_id', '=', 'users.id')
                ->orderBy('users.name', $sortDirection)
                ->select('doctor_shifts.*');
        } elseif ($sortBy !== 'total_entitlement') {
            $query->orderBy($sortBy, $sortDirection);
        }

        // Add secondary sort for consistency
        if ($sortBy !== 'start_time' && $sortBy !== 'id') {
            $query->orderBy('start_time', 'desc');
        }
        $query->orderBy('doctor_shifts.id', 'desc');

        $perPage = $request->input('per_page', 15);
        $doctorShifts = $query->paginate($perPage);

        if ($request->boolean('include_financials')) {
            foreach ($doctorShifts as $shift) {
                $shift->precomputedFinancials = [
                    'total_paid_services' => (float) ($shift->snap_total_paid ?? 0),
                    'clinic_cash' => (float) ($shift->snap_total_cash_revenue ?? 0),
                    'clinic_endurance' => (float) ($shift->snap_total_insurance_revenue ?? 0),
                    'total_bank' => (float) ($shift->snap_total_bank ?? 0),
                    'doctor_credit_cash' => (float) ($shift->snap_doctor_cash_entitlement ?? 0),
                    'doctor_credit_insurance' => (float) ($shift->snap_doctor_insurance_entitlement ?? 0),
                    'doctor_fixed_share' => (float) ($shift->snap_doctor_fixed_entitlement ?? 0),
                    'total_doctor_share' => (float) ($shift->snap_total_doctor_entitlement ?? 0),
                ];
            }
        }

        return DoctorShiftResource::collection($doctorShifts);
    }

    /**
     * Display the specified doctor shift.
     *
     * @return \App\Http\Resources\DoctorShiftResource
     */
    public function show(DoctorShift $doctorShift)
    {
        // Permission check if needed
        // if (!Auth::user()->can('view doctor_shift')) {
        //     return response()->json(['message' => 'Unauthorized'], 403);
        // }

        $doctorShift->load(['doctor', 'user', 'generalShift']);

        return new DoctorShiftResource($doctorShift);
    }

    public function showFinancialSummary(Request $request, DoctorShift $doctorShift)
    {
        // Permission check: e.g., can('view doctor_shift_financial_summary')
        // if (!Auth::user()->can('view doctor_shift_financial_summary')) {
        //     return response()->json(['message' => 'Unauthorized'], 403);
        // }

        $doctorShift->loadMissing('doctor');

        if (! $doctorShift->doctor) {
            return response()->json(['message' => 'Doctor details not found for this shift.'], 404);
        }

        $fin = $doctorShift->financialSummaryFast();

        $doctorShift->loadMissing(['visits.requestedServices', 'visits.patient:id,company_id']);

        $summary = [
            'doctor_shift_id' => $doctorShift->id,
            'doctor_name' => $doctorShift->doctor->name,
            'doctor_phone' => $doctorShift->doctor->phone,
            'start_time' => $doctorShift->start_time?->toIso8601String(),
            'end_time' => $doctorShift->end_time?->toIso8601String(),
            'status' => $doctorShift->status ? 'Open' : 'Closed',
            'total_patients' => $doctorShift->visits()->count(),
            'total_cash' => $fin['clinic_cash'],
            'total_bank' => $fin['total_bank'],
            'doctor_fixed_share_for_shift' => $fin['doctor_fixed_share'],
            'doctor_cash_share_total' => $fin['doctor_credit_cash'],
            'total_doctor_share' => $fin['total_doctor_share'],
            'doctor_insurance_share_total' => $fin['doctor_credit_insurance'],
            'total_insurance_services' => $doctorShift->total_services_insurance(),
            'has_unpaid_services' => (bool) optional(Setting::first())->enforce_unpaid_services_guard
                && $doctorShift->hasUnpaidRequestedServices(),
            'patients_breakdown' => [],
        ];

        return response()->json(['data' => $summary]);
    }

    /**
     * Sends the doctor a WhatsApp summary of this shift session (cash vs.
     * insurance patient counts and entitlements, plus the total) via the
     * "doctor_shift_summary_v3" template, to their own phone number unless
     * one is supplied explicitly.
     */
    public function sendWhatsapp(Request $request, DoctorShift $doctorShift): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $doctorShift->loadMissing('doctor');

        if (! $doctorShift->doctor) {
            return response()->json(['success' => false, 'error' => 'لا يوجد طبيب مرتبط بهذه الوردية.'], 422);
        }

        $phone = $request->input('phone') ?: $doctorShift->doctor->phone;
        $formattedPhone = WhatsAppCloudApiService::formatPhoneNumber($phone ?? '');

        if (! $formattedPhone) {
            return response()->json(['success' => false, 'error' => 'لا يوجد رقم هاتف صالح لإرسال الملخص إليه.'], 422);
        }

        $financials = $doctorShift->financialSummaryFast();
        $cashPatientsCount = $doctorShift->visits()->whereHas('patient', fn ($q) => $q->whereNull('company_id'))->count();
        $insurancePatientsCount = $doctorShift->visits()->whereHas('patient', fn ($q) => $q->whereNotNull('company_id'))->count();

        $components = [
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $doctorShift->doctor->name],
                    ['type' => 'text', 'text' => (string) $cashPatientsCount],
                    ['type' => 'text', 'text' => number_format($financials['doctor_credit_cash'], 2)],
                    ['type' => 'text', 'text' => (string) $insurancePatientsCount],
                    ['type' => 'text', 'text' => number_format($financials['doctor_credit_insurance'], 2)],
                    ['type' => 'text', 'text' => number_format($financials['total_doctor_share'], 2)],
                ],
            ],
        ];

        try {
            $result = (new WhatsAppCloudApiService)->sendTemplateMessage(
                $formattedPhone,
                self::WHATSAPP_SHIFT_SUMMARY_TEMPLATE,
                self::WHATSAPP_SHIFT_SUMMARY_LANGUAGE,
                $components
            );
        } catch (\Throwable $e) {
            Log::error('DoctorShiftController::sendWhatsapp failed: '.$e->getMessage());

            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        if (! $result['success']) {
            Log::error('DoctorShiftController::sendWhatsapp failed: '.($result['error'] ?? 'Unknown error'));
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function getDoctorsWithShiftStatus(Request $request)
    {
        // Permission check if needed
        // if (!Auth::user()->can('manage doctor_shifts')) { /* ... */ }

        $query = Doctor::query()->with(['user:id,name,username', 'specialist:id,name']); // Eager load what's needed for display

        // Get all currently open doctor shifts (status = true, or start_time set and end_time null)
        // This logic depends on how you define an "open" DoctorShift
        $openDoctorShiftIds = DoctorShift::latestGeneralShift() // Use your scope for active shifts
            ->pluck('doctor_id', 'id') // Get doctor_id keyed by DoctorShift id
            ->all(); // ['doctor_shift_id' => 'doctor_id'] -> this might be inverted for easier lookup
        // Let's rather get it as: ['doctor_id' => 'doctor_shift_id']

        $openDoctorShifts = DoctorShift::latestGeneralShift()
            ->get()
            ->keyBy('doctor_id'); // Key by doctor_id for easy lookup

        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                    ->orWhereHas('specialist', function ($sq) use ($searchTerm) {
                        $sq->where('name', 'LIKE', "%{$searchTerm}%");
                    });
            });
        }

        $doctors = $query->orderBy('name')->get();

        $doctorsWithStatus = $doctors->map(function ($doctor) use ($openDoctorShifts) {
            $activeShift = $openDoctorShifts->get($doctor->id);

            return [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'specialist_name' => $doctor->specialist->name ?? null,
                'is_on_shift' => (bool) $activeShift, // True if an active shift exists for this doctor
                'current_doctor_shift_id' => $activeShift->id ?? null, // The ID of their current DoctorShift record
            ];
        });

        return response()->json($doctorsWithStatus->values());
    }

    // In DoctorVisitController.php or a new VisitActionController.php
    public function reassignToShift(Request $request, DoctorVisit $visit)
    {
        // $this->authorize('reassign', $visit);
        $validated = $request->validate([
            'target_doctor_shift_id' => 'required|integer|exists:doctor_shifts,id',
        ]);

        $targetDoctorShift = DoctorShift::findOrFail($validated['target_doctor_shift_id']);

        // Business logic:
        // 1. Check if targetDoctorShift is active and belongs to the same doctor or if user has permission.
        // 2. Ensure it's not the same shift.
        if ($visit->doctor_shift_id == $targetDoctorShift->id) {
            return response()->json(['message' => 'الزيارة موجودة بالفعل في هذه المناوبة.'], 409);
        }
        if (! $targetDoctorShift->status) { // Target shift not active
            return response()->json(['message' => 'لا يمكن نقل الزيارة إلى مناوبة مغلقة.'], 400);
        }
        // Add more rules like: can only copy to same doctor's shift unless admin.
        // if ($visit->doctor_id !== $targetDoctorShift->doctor_id && !Auth::user()->can('reassign_visit_any_doctor')) { ... }

        // Option A: Move (update existing visit)
        $visit->update([
            'doctor_shift_id' => $targetDoctorShift->id,
            'doctor_id' => $targetDoctorShift->doctor_id, // Update doctor if target shift is for different doc
            'queue_number' => DoctorVisit::where('doctor_shift_id', $targetDoctorShift->id)->count() + 1, // Recalculate queue
            // Reset status to 'waiting' for the new shift? Or keep current status?
            'status' => 'waiting',
        ]);
        // Option B: Copy (create new visit, mark old as 'transferred' or similar) - More complex
        // ...

        return new DoctorVisitResource($visit->fresh()->load(['patient.subcompany', 'doctor']));
    }

    // app/Http/Controllers/Api/DoctorShiftController.php
    public function updateProofingFlags(Request $request, DoctorShift $doctorShift)
    {
        $enforceUnpaidServicesGuard = (bool) optional(Setting::first())->enforce_unpaid_services_guard;
        if ($enforceUnpaidServicesGuard && $doctorShift->hasUnpaidRequestedServices()) {
            return response()->json([
                'message' => 'لا يمكن اثبات الاستحقاق لوجود خدمات مطلوبة غير مسددة بالكامل في هذه المناوبة.',
            ], 422);
        }

        $doctorShift->update([
            'status' => false,
            'end_time' => Carbon::now(),
        ]);

        // Persist financial snapshot so future report queries read columns directly.
        try {
            $doctorShift->loadMissing('doctor');
            $doctorShift->saveFinancialSnapshot();
        } catch (\Exception $e) {
            Log::warning('Failed to save financial snapshot for doctor shift '.$doctorShift->id.': '.$e->getMessage());
        }

        $doctorShift->load(['doctor', 'user', 'generalShift']);
        $this->emitDoctorShiftClosed($doctorShift);

        return new DoctorShiftResource($doctorShift);
    }

    /**
     * Notify the realtime server that a doctor shift was opened (started or reopened).
     */
    private function emitDoctorShiftOpened(DoctorShift $doctorShift): void
    {
        try {
            $url = config('services.realtime.url').'/emit/doctor-shift-opened';
            HttpClient::withHeaders(['x-internal-token' => config('services.realtime.token')])
                ->post($url, [
                    'doctor_shift' => (new DoctorShiftResource($doctorShift))->resolve(),
                ]);
        } catch (\Exception $e) {
            Log::warning('Failed to emit doctor-shift-opened realtime event: '.$e->getMessage());
        }
    }

    /**
     * Notify the realtime server that a doctor shift was closed.
     */
    private function emitDoctorShiftClosed(DoctorShift $doctorShift): void
    {
        try {
            $url = config('services.realtime.url').'/emit/doctor-shift-closed';
            HttpClient::withHeaders(['x-internal-token' => config('services.realtime.token')])
                ->post($url, [
                    'doctor_shift' => (new DoctorShiftResource($doctorShift))->resolve(),
                ]);
        } catch (\Exception $e) {
            Log::warning('Failed to emit doctor-shift-closed realtime event: '.$e->getMessage());
        }
    }

    public function computeSnapshotBatch(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer|exists:doctor_shifts,id',
        ]);

        $processed = 0;
        $errors = [];

        DoctorShift::with('doctor')->whereIn('id', $request->input('ids'))->each(function (DoctorShift $shift) use (&$processed, &$errors) {
            try {
                $shift->saveFinancialSnapshot();
                $processed++;
            } catch (\Exception $e) {
                $errors[] = ['id' => $shift->id, 'error' => $e->getMessage()];
                Log::warning("Snapshot failed for shift {$shift->id}: ".$e->getMessage());
            }
        });

        return response()->json(['processed' => $processed, 'errors' => $errors]);
    }

    public function reopen(Request $request, DoctorShift $doctorShift)
    {
        if ($doctorShift->status) {
            return response()->json(['message' => 'المناوبة مفتوحة بالفعل.'], 400);
        }

        $doctorShift->update([
            'status' => true,
            'end_time' => null,
        ]);

        $doctorShift->load(['doctor', 'user', 'generalShift']);
        $this->emitDoctorShiftOpened($doctorShift);

        return new DoctorShiftResource($doctorShift);
    }

    public function adjacent(DoctorShift $doctorShift)
    {
        $previousId = DoctorShift::where('doctor_id', $doctorShift->doctor_id)
            ->where('id', '<', $doctorShift->id)
            ->max('id');

        $nextId = DoctorShift::where('doctor_id', $doctorShift->doctor_id)
            ->where('id', '>', $doctorShift->id)
            ->min('id');

        return response()->json([
            'previous_id' => $previousId,
            'next_id' => $nextId,
        ]);
    }

    public function usersPaymentSummary(DoctorShift $doctorShift)
    {
        return response()->json([
            'data' => $doctorShift->usersPaymentSummary(),
        ]);
    }

    public function usersInsurancePaymentSummary(DoctorShift $doctorShift)
    {
        return response()->json([
            'data' => $doctorShift->usersInsurancePaymentSummary(),
        ]);
    }

    public function usersWhoPayedDoctor(DoctorShift $doctorShift)
    {
        return response()->json([
            'data' => $doctorShift->usersWhoPayedDoctor(),
        ]);
    }

    public function markJournal(DoctorShift $doctorShift)
    {
        $doctorShift->update(['has_journal' => true]);

        return response()->json(['success' => true, 'has_journal' => true]);
    }
}
