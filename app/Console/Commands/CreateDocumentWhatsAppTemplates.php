<?php

namespace App\Console\Commands;

use App\Jobs\SendVisitDocumentWhatsAppNotice;
use App\Models\DoctorVisit;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

/**
 * One-time (per WhatsApp Business Account) setup: submits every document
 * template named in SendVisitDocumentWhatsAppNotice::DOCUMENT_TYPES for
 * Meta's review, skipping any that already exist (so it's safe to re-run,
 * e.g. after adding a new document type). Each template is a DOCUMENT
 * header + a one-variable body (the patient's name) — see BODY_TEXT below
 * for the exact wording submitted per type.
 *
 * A template cannot send anything until it shows status APPROVED — check
 * with WhatsAppCloudApiService::getTemplates().
 */
class CreateDocumentWhatsAppTemplates extends Command
{
    protected $signature = 'whatsapp:create-document-templates';

    protected $description = 'Submit every missing visit-document WhatsApp template for Meta review';

    /**
     * @var array<string, string>
     */
    protected const BODY_TEXT = [
        'prescriptions' => '🏥 نفيدكم بأن الوصفة الطبية الخاصة بالمريض {{1}} جاهزة. يرجى الاطلاع عليها في الملف المرفق.',
        'lab' => '🏥 نفيدكم بأن نتيجة المختبر الخاصة بالمريض {{1}} جاهزة. يرجى الاطلاع عليها في الملف المرفق.',
        'vitals' => '🏥 نفيدكم بأن تقرير العلامات الحيوية الخاص بالمريض {{1}} جاهز. يرجى الاطلاع عليه في الملف المرفق.',
        'medical_history' => '🏥 نفيدكم بأن ملف التاريخ المرضي الخاص بالمريض {{1}} جاهز. يرجى الاطلاع عليه في الملف المرفق.',
        'summary' => '🏥 نفيدكم بأن ملخص الزيارة الخاص بالمريض {{1}} جاهز. يرجى الاطلاع عليه في الملف المرفق.',
        'admission_report' => '🏥 نفيدكم بأن تقرير الإقامة الخاص بالمريض {{1}} جاهز. يرجى الاطلاع عليه في الملف المرفق.',
        'medical_report' => '🏥 نفيدكم بأن التقرير الطبي الخاص بالمريض {{1}} أصبح جاهزاً. يرجى الاطلاع عليه في الملف المرفق.',
    ];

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

        $visit = DoctorVisit::with(['patient', 'doctor'])->first();

        if (! $visit) {
            $this->error('No existing DoctorVisit found to generate sample PDFs from.');

            return self::FAILURE;
        }

        foreach (SendVisitDocumentWhatsAppNotice::DOCUMENT_TYPES as $type => $config) {
            $templateName = $config['template'];

            if (in_array($templateName, $existingNames, true)) {
                $this->line("{$templateName}: already exists, skipping.");

                continue;
            }

            $this->info("{$templateName}: generating sample PDF ({$type})...");

            try {
                $job = new SendVisitDocumentWhatsAppNotice($type, $visit->id);
                $method = new \ReflectionMethod($job, 'generateDocument');
                $method->setAccessible(true);
                $samplePdf = $method->invoke($job, $visit);
            } catch (\Throwable $e) {
                $this->error("{$templateName}: failed to generate sample PDF - {$e->getMessage()}");

                continue;
            }

            $upload = $service->uploadTemplateHeaderExample($samplePdf, 'application/pdf');

            if (! $upload['success']) {
                $this->error("{$templateName}: failed to upload example - ".($upload['error'] ?? 'unknown error'));

                continue;
            }

            $result = $service->createTemplate(
                name: $templateName,
                languageCode: SendVisitDocumentWhatsAppNotice::TEMPLATE_LANGUAGE,
                components: [
                    [
                        'type' => 'HEADER',
                        'format' => 'DOCUMENT',
                        'example' => ['header_handle' => [$upload['handle']]],
                    ],
                    [
                        'type' => 'BODY',
                        'text' => self::BODY_TEXT[$type],
                        'example' => ['body_text' => [['أحمد محمد']]],
                    ],
                ],
            );

            if (! $result['success']) {
                $this->error("{$templateName}: failed to create - ".($result['error'] ?? 'unknown error'));

                continue;
            }

            $this->info("{$templateName}: submitted, status ".($result['data']['status'] ?? 'PENDING'));
        }

        $this->info('Done. Templates must show APPROVED in Meta Business Manager before sends will succeed.');

        return self::SUCCESS;
    }
}
