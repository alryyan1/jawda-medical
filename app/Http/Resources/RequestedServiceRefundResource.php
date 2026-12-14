<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestedServiceRefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $requestedService = $this->resource->relationLoaded('requestedService') ? $this->requestedService : null;
        $visit = $requestedService && $requestedService->relationLoaded('doctorVisit') ? $requestedService->doctorVisit : null;
        $patient = $visit && $visit->relationLoaded('patient') ? $visit->patient : null;

        return [
            'id' => $this->id,
            'requested_service_id' => $this->requested_service_id,
            'service_name' => $requestedService?->service?->name,
            'doctor_visit_id' => $visit?->id,
            'visit_shift_id' => $visit?->shift_id,
            'patient_name' => $patient?->name,
            'amount' => (float) $this->amount,
            'reason' => $this->reason,
            'requested_by' => $this->requested_by,
            'requested_by_user' => $this->whenLoaded('requestedByUser', fn () => ['id' => $this->requestedByUser->id, 'name' => $this->requestedByUser->name]),
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => new PaymentMethodResource($this->whenLoaded('paymentMethod')),
            'applied_by' => $this->applied_by,
            'applied_by_user' => $this->whenLoaded('appliedByUser', fn () => $this->appliedByUser ? ['id' => $this->appliedByUser->id, 'name' => $this->appliedByUser->name] : null),
            'applied_at' => $this->applied_at?->toIso8601String(),
            'shift_id' => $this->shift_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
