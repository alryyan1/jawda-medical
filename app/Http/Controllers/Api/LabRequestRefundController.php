<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ChecksShiftLock;
use App\Http\Controllers\Controller;
use App\Http\Resources\LabRequestRefundResource;
use App\Models\LabRequest;
use App\Models\LabRequestRefund;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LabRequestRefundController extends Controller
{
    use ChecksShiftLock;

    /**
     * List refund requests, defaulting to pending ones awaiting approval.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->can('تطبيق استرجاع فحص')) {
            return response()->json(['message' => 'غير مصرح لك بعرض طلبات الاسترجاع.'], 403);
        }

        $status = $request->input('status', 'pending');

        $query = LabRequestRefund::query()
            ->with([
                'labRequest.mainTest:id,main_test_name',
                'labRequest.doctorVisit:id,patient_id,shift_id',
                'labRequest.doctorVisit.patient:id,name,visit_number',
                'requestedByUser:id,name',
                'appliedByUser:id,name',
                'paymentMethod',
            ])
            ->latest('created_at');

        if ($status === 'pending') {
            $query->pending();
        } elseif ($status === 'applied') {
            $query->applied();
        }

        if ($shiftId = $request->input('shift_id')) {
            $query->whereHas('labRequest.doctorVisit', fn ($q) => $q->where('shift_id', $shiftId));
        }

        if ($patientName = $request->input('patient_name')) {
            $query->whereHas(
                'labRequest.doctorVisit.patient',
                fn ($q) => $q->where('name', 'like', '%'.$patientName.'%')
            );
        }

        return response()->json([
            'data' => LabRequestRefundResource::collection($query->get()),
        ]);
    }

    /**
     * Request a refund for a paid lab request. The money is not reversed
     * yet — only applying the request (below) does that.
     */
    public function store(Request $request, LabRequest $labrequest): JsonResponse
    {
        if (! $request->user()->can('طلب استرجاع فحص')) {
            return response()->json(['message' => 'غير مصرح لك بطلب استرجاع هذا الفحص.'], 403);
        }

        if ($resp = $this->shiftLockResponse($labrequest->doctorVisit?->generalShift)) {
            return $resp;
        }

        if ($labrequest->refunded_at !== null) {
            return response()->json(['message' => 'هذا الفحص مسترد بالفعل.'], 422);
        }

        if ((float) $labrequest->amount_paid <= 0) {
            return response()->json(['message' => 'لا يوجد مبلغ مدفوع لاسترداده.'], 422);
        }

        if ($labrequest->refundRequests()->pending()->exists()) {
            return response()->json(['message' => 'يوجد طلب استرجاع معلق لهذا الفحص بالفعل.'], 422);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        $refund = LabRequestRefund::create([
            'lab_request_id' => $labrequest->id,
            'amount' => $labrequest->amount_paid,
            'reason' => $validated['reason'] ?? null,
            'requested_by' => Auth::id(),
        ]);

        return response()->json([
            'data' => new LabRequestRefundResource($refund->load(['labRequest', 'requestedByUser:id,name'])),
        ], 201);
    }

    /**
     * Apply a pending refund request: reverses the lab request's payment
     * and records who processed the refund and through which method.
     */
    public function apply(Request $request, LabRequestRefund $refund): JsonResponse
    {
        if (! $request->user()->can('تطبيق استرجاع فحص')) {
            return response()->json(['message' => 'غير مصرح لك بتطبيق استرجاع هذا الفحص.'], 403);
        }

        if ($refund->applied_at !== null) {
            return response()->json(['message' => 'تم تطبيق هذا الاسترجاع بالفعل.'], 422);
        }

        $labrequest = $refund->labRequest;

        if ($resp = $this->shiftLockResponse($labrequest->doctorVisit?->generalShift)) {
            return $resp;
        }

        $validated = $request->validate([
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);

        DB::beginTransaction();
        try {
            $currentShift = Shift::open()->latest('created_at')->first();

            $refund->update([
                'payment_method_id' => $validated['payment_method_id'],
                'applied_by' => Auth::id(),
                'applied_at' => now(),
                'shift_id' => $currentShift?->id,
            ]);

            $labrequest->update([
                'amount_paid' => 0,
                'is_paid' => false,
                'refunded_at' => now(),
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to apply lab request refund: '.$e->getMessage());

            return response()->json(['message' => 'فشل تطبيق الاسترجاع.'.$e->getMessage()], 500);
        }

        return response()->json([
            'data' => new LabRequestRefundResource($refund->load(['labRequest', 'requestedByUser:id,name', 'appliedByUser:id,name', 'paymentMethod'])),
        ]);
    }
}
