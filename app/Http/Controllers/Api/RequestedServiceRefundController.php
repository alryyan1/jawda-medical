<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RequestedServiceRefundResource;
use App\Models\RequestedService;
use App\Models\RequestedServiceRefund;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RequestedServiceRefundController extends Controller
{
    /**
     * Returns an error response when the visit's general shift is locked, null otherwise.
     */
    private function shiftLockResponse(?Shift $shift): ?JsonResponse
    {
        $isLatestOpenShift = $shift && ! $shift->is_closed && $shift->id === (int) Shift::max('id');
        if ($isLatestOpenShift) {
            return null;
        }

        return response()->json(['message' => 'لا يمكن تعديل طلبات استرجاع الخدمة — الوردية ليست الحالية أو مغلقة.'], 400);
    }

    /**
     * List refund requests, defaulting to pending ones awaiting approval.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->can('تطبيق استرجاع خدمه')) {
            return response()->json(['message' => 'غير مصرح لك بعرض طلبات الاسترجاع.'], 403);
        }

        $status = $request->input('status', 'pending');

        $query = RequestedServiceRefund::query()
            ->with([
                'requestedService.service:id,name',
                'requestedService.doctorVisit:id,patient_id,shift_id',
                'requestedService.doctorVisit.patient:id,name',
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
            $query->whereHas('requestedService.doctorVisit', fn ($q) => $q->where('shift_id', $shiftId));
        }

        if ($patientName = $request->input('patient_name')) {
            $query->whereHas(
                'requestedService.doctorVisit.patient',
                fn ($q) => $q->where('name', 'like', '%'.$patientName.'%')
            );
        }

        return response()->json([
            'data' => RequestedServiceRefundResource::collection($query->get()),
        ]);
    }

    /**
     * Request a refund for a paid requested service. The money is not
     * reversed yet — only applying the request (below) does that.
     */
    public function store(Request $request, RequestedService $requestedService): JsonResponse
    {
        if (! $request->user()->can('طلب استرجاع خدمه')) {
            return response()->json(['message' => 'غير مصرح لك بطلب استرجاع هذه الخدمة.'], 403);
        }

        if ($resp = $this->shiftLockResponse($requestedService->doctorVisit?->generalShift)) {
            return $resp;
        }

        if ($requestedService->refunded_at !== null) {
            return response()->json(['message' => 'هذه الخدمة مستردة بالفعل.'], 422);
        }

        if ((float) $requestedService->amount_paid <= 0) {
            return response()->json(['message' => 'لا يوجد مبلغ مدفوع لاسترداده.'], 422);
        }

        if ($requestedService->refundRequests()->pending()->exists()) {
            return response()->json(['message' => 'يوجد طلب استرجاع معلق لهذه الخدمة بالفعل.'], 422);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        $refund = RequestedServiceRefund::create([
            'requested_service_id' => $requestedService->id,
            'amount' => $requestedService->amount_paid,
            'reason' => $validated['reason'] ?? null,
            'requested_by' => Auth::id(),
        ]);

        return response()->json([
            'data' => new RequestedServiceRefundResource($refund->load(['requestedService.service:id,name', 'requestedByUser:id,name'])),
        ], 201);
    }

    /**
     * Apply a pending refund request: reverses the requested service's
     * deposits and records who processed the refund and through which method.
     */
    public function apply(Request $request, RequestedServiceRefund $refund): JsonResponse
    {
        if (! $request->user()->can('تطبيق استرجاع خدمه')) {
            return response()->json(['message' => 'غير مصرح لك بتطبيق استرجاع هذه الخدمة.'], 403);
        }

        if ($refund->applied_at !== null) {
            return response()->json(['message' => 'تم تطبيق هذا الاسترجاع بالفعل.'], 422);
        }

        $requestedService = $refund->requestedService;

        if ($resp = $this->shiftLockResponse($requestedService->doctorVisit?->generalShift)) {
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

            // amount_paid is derived from the sum of deposits, so reversing the
            // payment means clearing the deposits themselves, not the column.
            $requestedService->deposits()->delete();

            $requestedService->update([
                'amount_paid' => 0,
                'is_paid' => false,
                'refunded_at' => now(),
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to apply requested service refund: '.$e->getMessage());

            return response()->json(['message' => 'فشل تطبيق الاسترجاع.'.$e->getMessage()], 500);
        }

        return response()->json([
            'data' => new RequestedServiceRefundResource($refund->load(['requestedService.service:id,name', 'requestedByUser:id,name', 'appliedByUser:id,name', 'paymentMethod'])),
        ]);
    }
}
