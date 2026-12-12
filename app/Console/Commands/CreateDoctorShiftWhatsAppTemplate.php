<?php

namespace App\Console\Commands;

use App\Jobs\SendDoctorShiftWhatsAppNotice;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

/**
 * One-time (per WhatsApp Business Account) setup: submits the
 * "doctor_shift_summary" WhatsApp template for Meta's review — a BODY-only
 * template (no header/media) sent to a doctor's own phone number with
 * their shift's date, patient count, and net entitlement. Safe to re-run;
 * skips if the template already exists.
 *
 * A template cannot send anything until it shows status APPROVED — check
 * with WhatsAppCloudApiService::getTemplates().
 */
class CreateDoctorShiftWhatsAppTemplate extends Command
{
    protected $signature = 'whatsapp:create-doctor-shift-template';

    protected $description = 'Submit the "doctor_shift_summary" WhatsApp template for Meta review';

    protected const BODY_TEXT = '🏥 د. {{1}}، ملخص الوردية بتاريخ {{2}}: عدد المرضى {{3}}، صافي مستحقاتكم {{4}} جنيه. نشكر تعاونكم معنا.';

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

        if (in_array(SendDoctorShiftWhatsAppNotice::TEMPLATE_NAME, $existingNames, true)) {
            $this->line(SendDoctorShiftWhatsAppNotice::TEMPLATE_NAME.': already exists, skipping.');

            return self::SUCCESS;
        }

        $result = $service->createTemplate(
            name: SendDoctorShiftWhatsAppNotice::TEMPLATE_NAME,
            languageCode: SendDoctorShiftWhatsAppNotice::TEMPLATE_LANGUAGE,
            components: [
                [
                    'type' => 'BODY',
                    'text' => self::BODY_TEXT,
                    'example' => ['body_text' => [['أحمد محمد', '2026-12-12', '18', '4500.00']]],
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
