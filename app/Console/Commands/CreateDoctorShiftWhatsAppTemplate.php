<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\DoctorShiftController;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

/**
 * One-time (per WhatsApp Business Account) setup: submits the
 * "doctor_shift_summary_v4" WhatsApp template for Meta's review — a
 * BODY-only template (no header/media) sent to a doctor's own phone number
 * with the cash/insurance patient-count and entitlement breakdown for one of
 * their shifts, plus the total entitlement, laid out line-by-line with
 * emoji labels for readability. Safe to re-run; skips if the template
 * already exists.
 *
 * Still only the transactional facts, one per line (no greeting/thanks):
 * the original "doctor_shift_summary" template was rejected by Meta and
 * recategorized as MARKETING for reading as a courtesy message rather than
 * a strict account update, so later versions keep the wording itself plain
 * even while formatting (line breaks, bold, emoji) improved, to stay within
 * UTILITY guidelines.
 *
 * A template cannot send anything until it shows status APPROVED — check
 * with WhatsAppCloudApiService::getTemplates().
 */
class CreateDoctorShiftWhatsAppTemplate extends Command
{
    protected $signature = 'whatsapp:create-doctor-shift-template';

    protected $description = 'Submit the "doctor_shift_summary_v4" WhatsApp template for Meta review';

    protected const BODY_TEXT = "📋 *ملخص استحقاق د. {{1}}*\n\n💵 عدد مرضى الكاش: {{2}}\n💰 الاستحقاق النقدي: {{3}} جنيه\n\n🏥 عدد مرضى التأمين: {{4}}\n🧾 استحقاق التأمين: {{5}} جنيه\n\n✅ إجمالي الاستحقاق: {{6}} جنيه";

    public function handle(): int
    {
        $service = new WhatsAppCloudApiService;

        if (! $service->isConfigured()) {
            $this->error('WhatsApp Cloud API is not configured (missing token/phone number id).');

            return self::FAILURE;
        }

        $existing = $service->getTemplates();
        $existingNames = $existing['success']
            ? collect($existing['data']['data'] ?? [])->pluck('name')->all()
            : [];

        if (in_array(DoctorShiftController::WHATSAPP_SHIFT_SUMMARY_TEMPLATE, $existingNames, true)) {
            $this->line(DoctorShiftController::WHATSAPP_SHIFT_SUMMARY_TEMPLATE.': already exists, skipping.');

            return self::SUCCESS;
        }

        $result = $service->createTemplate(
            name: DoctorShiftController::WHATSAPP_SHIFT_SUMMARY_TEMPLATE,
            languageCode: DoctorShiftController::WHATSAPP_SHIFT_SUMMARY_LANGUAGE,
            components: [
                [
                    'type' => 'BODY',
                    'text' => self::BODY_TEXT,
                    'example' => ['body_text' => [['أحمد محمد', '12', '3000.00', '5', '1500.00', '4500.00']]],
                ],
            ],
        );

        if (! $result['success']) {
            $this->error('Failed to create template - '.($result['error'] ?? 'unknown error'));

            return self::FAILURE;
        }

        $this->info('Submitted, status '.($result['data']['status'] ?? 'PENDING').'. Must show APPROVED in Meta Business Manager before sends will succeed.');

        return self::SUCCESS;
    }
}
