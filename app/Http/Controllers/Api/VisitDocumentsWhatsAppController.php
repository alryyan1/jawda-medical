<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendVisitDocumentWhatsAppNotice;
use App\Models\DoctorVisit;
use App\Services\JawdaInpatientClient;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VisitDocumentsWhatsAppController extends Controller
{
    /**
     * POST /doctor-visits/{doctorVisit}/send-document-whatsapp
     *
     * Sends one of the visit's printable documents (see
     * SendVisitDocumentWhatsAppNotice::DOCUMENT_TYPES) as a PDF to the
     * admitted patient's companion over WhatsApp, via an approved
     * DOCUMENT-header template — the direct, synchronous counterpart to the
     * interactive sendMenu() flow below.
     */
    public function sendDocument(Request $request, DoctorVisit $doctorVisit, JawdaInpatientClient $jawdaInpatientClient): JsonResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in(array_keys(SendVisitDocumentWhatsAppNotice::DOCUMENT_TYPES))],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $result = (new SendVisitDocumentWhatsAppNotice($validated['document_type'], $doctorVisit->id, $validated['phone'] ?? null))
            ->send($jawdaInpatientClient);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * POST /doctor-visits/{doctorVisit}/send-documents-whatsapp
     *
     * Sends the "visit_documents_menu" WhatsApp template: four quick-reply
     * buttons (medical report / diagnosis / prescription / lab result). Tapping
     * one has WhatsApp deliver a button-reply webhook back to us, which
     * WhatsAppCloudApiController::handleIncomingMessage() answers with the
     * matching generated PDF as a document message.
     *
     * NOTE: the "visit_documents_menu" template itself is managed in Meta's
     * WhatsApp Business Manager, not in this codebase — it must be approved
     * there with a matching 4th quick-reply button (e.g. "نتيجة المختبر")
     * before this 4th button parameter will actually be delivered.
     */
    public function sendMenu(DoctorVisit $doctorVisit): JsonResponse
    {
        $doctorVisit->loadMissing('patient');
        $patient = $doctorVisit->patient;

        $formattedPhone = $patient ? WhatsAppCloudApiService::formatPhoneNumber($patient->phone ?? '') : null;

        if (! $formattedPhone) {
            return response()->json([
                'success' => false,
                'error' => 'رقم هاتف المريض غير صالح.',
            ], 422);
        }

        $components = [
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $patient->name ?: 'عزيزنا المريض'],
                    ['type' => 'text', 'text' => (string) $doctorVisit->id],
                ],
            ],
            $this->quickReplyButton(0, "medical_report:{$doctorVisit->id}"),
            $this->quickReplyButton(1, "diagnosis:{$doctorVisit->id}"),
            $this->quickReplyButton(2, "prescription:{$doctorVisit->id}"),
            $this->quickReplyButton(3, "lab_result:{$doctorVisit->id}"),
        ];

        $result = (new WhatsAppCloudApiService)->sendTemplateMessage(
            $formattedPhone,
            'visit_documents_menu',
            'ar',
            $components
        );

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * @return array<string, mixed>
     */
    protected function quickReplyButton(int $index, string $payload): array
    {
        return [
            'type' => 'button',
            'sub_type' => 'quick_reply',
            'index' => (string) $index,
            'parameters' => [
                ['type' => 'payload', 'payload' => $payload],
            ],
        ];
    }
}
