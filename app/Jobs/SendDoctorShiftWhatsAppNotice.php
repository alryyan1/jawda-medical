<?php

namespace App\Jobs;

use App\Models\DoctorShift;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Notifies a doctor over WhatsApp with a summary of one of their shift
 * sessions (date, patient count, and net entitlement), using the doctor's
 * own phone number unless a phone number is supplied explicitly (e.g.
 * edited by staff before sending). Backed by the approved
 * "doctor_shift_summary" template (see CreateDoctorShiftWhatsAppTemplate) —
 * being a template, not a free-form message, it can be delivered
 * proactively at any time. Dispatched (queued) via send() for the
 * financial-summary dialog's "send via WhatsApp" action so the caller can
 * report the outcome back to the user.
 */
class SendDoctorShiftWhatsAppNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const TEMPLATE_NAME = 'doctor_shift_summary';

    public const TEMPLATE_LANGUAGE = 'ar';

    public function __construct(public int $doctorShiftId, public ?string $phoneOverride = null) {}

    public function handle(): void
    {
        $this->send();
    }

    /**
     * @return array{success: bool, error?: string, data?: mixed, message_id?: string}
     */
    public function send(): array
    {
        $doctorShift = DoctorShift::with('doctor')->find($this->doctorShiftId);

        if (! $doctorShift) {
            return ['success' => false, 'error' => 'وردية الطبيب غير موجودة.'];
        }

        if (! $doctorShift->doctor) {
            return ['success' => false, 'error' => 'لا يوجد طبيب مرتبط بهذه الوردية.'];
        }

        $phone = $this->phoneOverride ?: $doctorShift->doctor->phone;
        $formattedPhone = WhatsAppCloudApiService::formatPhoneNumber($phone ?? '');

        if (! $formattedPhone) {
            return ['success' => false, 'error' => 'لا يوجد رقم هاتف صالح لإرسال الملخص إليه.'];
        }

        $financials = $doctorShift->financialSummaryFast();
        $patientsCount = $doctorShift->visits()->count();
        $shiftDate = ($doctorShift->start_time ?? $doctorShift->created_at)->format('Y-m-d');

        $components = [
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $doctorShift->doctor->name],
                    ['type' => 'text', 'text' => $shiftDate],
                    ['type' => 'text', 'text' => (string) $patientsCount],
                    ['type' => 'text', 'text' => number_format($financials['total_doctor_share'], 2)],
                ],
            ],
        ];

        try {
            $result = (new WhatsAppCloudApiService)->sendTemplateMessage(
                $formattedPhone,
                self::TEMPLATE_NAME,
                self::TEMPLATE_LANGUAGE,
                $components
            );

            if (! $result['success']) {
                Log::error('SendDoctorShiftWhatsAppNotice failed: '.($result['error'] ?? 'Unknown error'));
            }

            return $result;
        } catch (\Throwable $e) {
            Log::error('SendDoctorShiftWhatsAppNotice failed: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
