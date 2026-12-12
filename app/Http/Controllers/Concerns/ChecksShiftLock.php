<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Shift;
use Illuminate\Http\JsonResponse;

/**
 * Lab-request actions (add, discount, payment, delete, refund, bankak) are only
 * allowed while the visit's general shift is both the most recent shift
 * and still open.
 */
trait ChecksShiftLock
{
    /**
     * Returns an error response when the shift is locked, null otherwise.
     */
    private function shiftLockResponse(?Shift $shift): ?JsonResponse
    {
        $isLatestOpenShift = $shift && ! $shift->is_closed && $shift->id === (int) Shift::max('id');
        if ($isLatestOpenShift) {
            return null;
        }

        return response()->json(['message' => 'لا يمكن تعديل طلبات المختبر — الوردية ليست الحالية أو مغلقة.'], 400);
    }
}
