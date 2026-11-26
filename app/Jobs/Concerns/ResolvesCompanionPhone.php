<?php

namespace App\Jobs\Concerns;

use App\Services\JawdaInpatientClient;
use Illuminate\Support\Facades\Log;

/**
 * Shared by the "send via WhatsApp" jobs: resolves the phone number to
 * notify — an explicit override (e.g. edited by the nurse before sending)
 * takes priority, otherwise falls back to the admitted patient's companion
 * (مرافق) contact stored on the admission in the separate jawda-inpatient
 * system.
 */
trait ResolvesCompanionPhone
{
    /**
     * @return array{success: bool, phone?: string, error?: string}
     */
    protected function resolveCompanionPhone(
        ?int $admissionId,
        ?string $phoneOverride,
        JawdaInpatientClient $jawdaInpatientClient
    ): array {
        if ($phoneOverride) {
            return ['success' => true, 'phone' => $phoneOverride];
        }

        if (! $admissionId) {
            return ['success' => false, 'error' => 'الزيارة غير مرتبطة بتنويم، ولا يوجد رقم هاتف للمرافق.'];
        }

        try {
            $contact = $jawdaInpatientClient->getCompanionContact($admissionId);
        } catch (\Throwable $e) {
            Log::warning(static::class.': failed to fetch companion contact', [
                'admission_id' => $admissionId,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => 'فشل الحصول على رقم هاتف المرافق.'];
        }

        $phone = $contact['phone'] ?? '';

        if (! $phone) {
            return ['success' => false, 'error' => 'لا يوجد رقم هاتف مسجل للمرافق.'];
        }

        return ['success' => true, 'phone' => $phone];
    }
}
