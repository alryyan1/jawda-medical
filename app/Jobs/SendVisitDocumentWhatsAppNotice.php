<?php

namespace App\Jobs;

use App\Jobs\Concerns\ResolvesCompanionPhone;
use App\Models\DoctorVisit;
use App\Models\PatientMedicalHistory;
use App\Models\VisitMedicalReport;
use App\Services\JawdaInpatientClient;
use App\Services\Pdf\LabResultReport;
use App\Services\Pdf\PatientMedicalHistoryPdf;
use App\Services\Pdf\VisitMedicalReportPdf;
use App\Services\Pdf\VisitPrescriptionsPdf;
use App\Services\Pdf\VisitShortStayAdmissionPdf;
use App\Services\Pdf\VisitSummaryPdf;
use App\Services\Pdf\VisitVitalsPdf;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends any one of a doctor visit's printable documents (prescriptions, lab
 * report, vitals, medical history, visit summary, general admission report,
 * or medical report) as a PDF to the admitted patient's companion (مرافق)
 * over WhatsApp — one shared pipeline for every document type shown in the
 * doctor portal's "المستندات" print menu, each backed by its own approved
 * WhatsApp template (see CreateDocumentWhatsAppTemplates).
 *
 * Every template here is a DOCUMENT-header template with a single body
 * variable (the patient's name), so — being a template, not a free-form
 * message — it can be delivered proactively at any time, regardless of
 * whether the companion's 24-hour conversation window is currently open.
 */
class SendVisitDocumentWhatsAppNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, ResolvesCompanionPhone, SerializesModels;

    public const TEMPLATE_LANGUAGE = 'ar';

    /**
     * @var array<string, array{template: string, filename: string}>
     */
    public const DOCUMENT_TYPES = [
        'prescriptions' => ['template' => 'prescriptions_notification', 'filename' => 'الوصفات الطبية.pdf'],
        'lab' => ['template' => 'lab_report_notification', 'filename' => 'نتيجة المختبر.pdf'],
        'vitals' => ['template' => 'vitals_notification', 'filename' => 'العلامات الحيوية.pdf'],
        'medical_history' => ['template' => 'medical_history_notification', 'filename' => 'التاريخ المرضي.pdf'],
        'summary' => ['template' => 'visit_summary_notification', 'filename' => 'ملخص الزيارة.pdf'],
        'admission_report' => ['template' => 'admission_report_notification', 'filename' => 'تقرير الإقامة العام.pdf'],
        'medical_report' => ['template' => 'medical_report_notification', 'filename' => 'التقرير الطبي.pdf'],
    ];

    public function __construct(
        public string $documentType,
        public int $visitId,
        public ?string $phoneOverride = null
    ) {}

    public function handle(JawdaInpatientClient $jawdaInpatientClient): void
    {
        $this->send($jawdaInpatientClient);
    }

    /**
     * @return array{success: bool, error?: string, data?: mixed, message_id?: string}
     */
    public function send(JawdaInpatientClient $jawdaInpatientClient): array
    {
        if (! isset(self::DOCUMENT_TYPES[$this->documentType])) {
            return ['success' => false, 'error' => 'نوع مستند غير معروف.'];
        }

        $visit = DoctorVisit::with(['patient', 'doctor'])->find($this->visitId);

        if (! $visit) {
            return ['success' => false, 'error' => 'الزيارة غير موجودة.'];
        }

        $phoneResolution = $this->resolveCompanionPhone($visit->admission_id, $this->phoneOverride, $jawdaInpatientClient);

        if (! $phoneResolution['success']) {
            return $phoneResolution;
        }

        $formattedPhone = WhatsAppCloudApiService::formatPhoneNumber($phoneResolution['phone']);

        if (! $formattedPhone) {
            return ['success' => false, 'error' => 'لا يوجد رقم هاتف صالح لإرسال المستند إليه.'];
        }

        try {
            $pdfContent = $this->generateDocument($visit);
        } catch (\Throwable $e) {
            Log::error('SendVisitDocumentWhatsAppNotice: failed to generate document', [
                'document_type' => $this->documentType,
                'visit_id' => $this->visitId,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => 'فشل إنشاء ملف المستند.'];
        }

        $config = self::DOCUMENT_TYPES[$this->documentType];
        $patientName = $visit->patient?->name ?? 'عزيزنا المريض';

        try {
            $service = new WhatsAppCloudApiService;

            $result = $service->sendDocumentViaTemplate(
                $formattedPhone,
                $pdfContent,
                $config['filename'],
                $config['template'],
                self::TEMPLATE_LANGUAGE,
                [$patientName],
                $service->getAccessToken()
            );

            if (! $result['success']) {
                Log::error('SendVisitDocumentWhatsAppNotice failed: '.($result['error'] ?? 'Unknown error'));
            }

            return $result;
        } catch (\Throwable $e) {
            Log::error('SendVisitDocumentWhatsAppNotice failed: '.$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    protected function generateDocument(DoctorVisit $visit): string
    {
        return match ($this->documentType) {
            'prescriptions' => (new VisitPrescriptionsPdf($visit->load('prescriptions.items')))->generate(),
            'vitals' => (new VisitVitalsPdf($visit))->generate(),
            'lab' => (new LabResultReport)->generate($visit, false, true),
            'summary' => (new VisitSummaryPdf($visit->load([
                'diagnosis.user', 'attachments', 'requestedServices.service', 'vitals', 'prescriptions.items',
            ])))->generate(),
            'admission_report' => (new VisitShortStayAdmissionPdf($visit->load(['vitals', 'doses', 'intakeOutputs'])))->generate(),
            'medical_history' => $this->generateMedicalHistoryDocument($visit),
            'medical_report' => $this->generateMedicalReportDocument($visit),
        };
    }

    protected function generateMedicalHistoryDocument(DoctorVisit $visit): string
    {
        $patient = $visit->patient;

        $history = PatientMedicalHistory::whereIn('patient_id', $patient->siblingPatientIds())
            ->latest('updated_at')
            ->first()
            ?? PatientMedicalHistory::create(['patient_id' => $patient->id]);

        return (new PatientMedicalHistoryPdf($patient, $history))->generate();
    }

    protected function generateMedicalReportDocument(DoctorVisit $visit): string
    {
        $report = VisitMedicalReport::firstOrCreate(
            ['doctor_visit_id' => $visit->id],
            ['user_id' => $visit->user_id, 'content' => null, 'complete' => false, 'is_printed' => false]
        );
        $report->load(['user', 'doctorVisit.patient', 'doctorVisit.doctor']);

        return (new VisitMedicalReportPdf($report))->generate();
    }
}
