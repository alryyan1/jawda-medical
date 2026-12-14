<?php

namespace App\Services\Pdf;

use App\Models\DoctorShift;
use App\Models\Setting;
use Illuminate\Support\Facades\URL;
use TCPDF;

/**
 * ClinicShiftReport
 *
 * A professional and compact PDF report for doctor shifts.
 */
class ClinicShiftReport extends TCPDF
{
    protected DoctorShift $doctorShift;

    protected float $pageUsableWidth;

    // Formal, restrained palette — black text on white/gray, a single muted
    // navy reserved for the interactive "حصة الطبيب" link.
    protected const COLOR_TEXT = [20, 20, 20];

    protected const COLOR_MUTED = [90, 90, 90];

    protected const COLOR_LINK = [30, 60, 110];

    protected const COLOR_HEADER_FILL = [222, 222, 222];

    protected const COLOR_ALT_FILL = [244, 244, 244];

    protected const COLOR_BORDER = [0, 0, 0];

    public function __construct(DoctorShift $doctorShift)
    {
        // 'L' for Landscape, 'mm' for millimeters, 'A4' for page format
        parent::__construct('L', 'mm', 'A4', true, 'UTF-8', false);

        $this->doctorShift = $doctorShift;

        // Metadata
        $this->setCreator('Jawda Medical');
        $this->setAuthor('Jawda Medical System');
        $this->setTitle('تقرير مناوبة طبيب #'.$this->doctorShift->id);

        // Margins
        $this->setMargins(10, 36, 10); // L, T, R
        $this->setHeaderMargin(5);
        $this->setFooterMargin(12);

        // Auto page break
        $this->setAutoPageBreak(true, 15);

        // Language settings (Arabic support)
        $this->setLanguageArray([
            'a_meta_charset' => 'UTF-8',
            'a_meta_dir' => 'rtl',
            'a_meta_language' => 'ar',
            'w_page' => 'صفحة',
        ]);
        $this->setRTL(true);

        $this->pageUsableWidth = $this->getPageWidth() - $this->getMargins()['left'] - $this->getMargins()['right'];
    }

    /**
     * Custom Header
     */
    public function Header()
    {
        $settings = Setting::first();
        $logo_name = $settings?->header_base64;
        $logo_path = public_path();

        // Logo
        if ($logo_name && file_exists($logo_path.'/'.$logo_name)) {
            $this->Image($logo_path.'/'.$logo_name, $this->getPageWidth() - 40, 5, 30);
        }

        $this->SetY(8);
        $this->setFont('arial', 'B', 16);
        $this->SetTextColorArray(self::COLOR_TEXT);
        $this->Cell($this->pageUsableWidth, 8, 'التقرير المالي لمناوبة الطبيب', 0, 1, 'C');

        $this->setFont('arial', '', 10);
        $this->SetTextColorArray(self::COLOR_MUTED);
        $doctorLabel = $this->doctorShift->doctor->name ?? '-';
        $specialistLabel = $this->doctorShift->doctor->specialist->name ?? null;
        $cashPercentage = $this->doctorShift->snap_doctor_cash_percentage ?? $this->doctorShift->doctor->cash_percentage;
        $insurancePercentage = $this->doctorShift->snap_doctor_insurance_percentage ?? $this->doctorShift->doctor->company_percentage;
        $percentageLabel = 'نقدي '.number_format($cashPercentage, 1).'% — تأمين '.number_format($insurancePercentage, 1).'%';
        $subtitle = 'د. '.$doctorLabel.' ('.$percentageLabel.')'.($specialistLabel ? ' — '.$specialistLabel : '').'   |   مناوبة رقم '.$this->doctorShift->id;
        $this->Cell($this->pageUsableWidth, 6, $subtitle, 0, 1, 'C');

        $this->Ln(2);

        // --- Info bar: bordered form-style boxes ---
        $this->SetDrawColorArray(self::COLOR_BORDER);
        $this->SetLineWidth(0.15);
        $this->SetFillColor(250, 250, 250);
        $this->setFont('arial', '', 9.5);
        $this->SetTextColorArray(self::COLOR_TEXT);

        $fields = [
            'التاريخ: '.$this->doctorShift->created_at->format('Y-m-d'),
            'المستخدم: '.($this->doctorShift->user->username ?? '-'),
            'الطبيب: '.$doctorLabel,
            'وقت الفتح: '.$this->doctorShift->created_at->format('h:i A'),
        ];

        $colWidth = $this->pageUsableWidth / count($fields);
        foreach ($fields as $i => $text) {
            $this->Cell($colWidth, 8, $text, 1, $i === count($fields) - 1 ? 1 : 0, 'C', true);
        }

        $this->Ln(2);
    }

    /**
     * Custom Footer
     */
    public function Footer()
    {
        $this->SetY(-16);

        $this->SetDrawColorArray(self::COLOR_BORDER);
        $this->SetLineWidth(0.1);
        $this->Line(10, $this->GetY(), $this->getPageWidth() - 10, $this->GetY());
        $this->Ln(2);

        $this->setFont('arial', '', 8);
        $this->SetTextColorArray(self::COLOR_MUTED);
        $this->Cell(0, 8, 'صفحة '.$this->getAliasNumPage().' من '.$this->getAliasNbPages(), 0, 0, 'C');
        $this->Cell(0, 8, 'تم الإنشاء في: '.date('Y-m-d H:i:s'), 0, 0, 'L');
        $this->Cell(0, 8, 'Jawda Medical', 0, 0, 'R');
    }

    /**
     * Main report generation entry point
     */
    public function generate(): string
    {
        $this->AddPage();

        // --- 1. Financial Summary Block ---
        $this->renderFinancialSummary();

        // --- 2. Patients Table ---
        $this->renderPatientsTable();

        return $this->Output('clinic_report_'.$this->doctorShift->id.'.pdf', 'S');
    }

    /**
     * Financial summary: two bordered tables side by side splitting the
     * page — one for cash (non-insurance) patients, one for insurance /
     * company patients — see renderTwoColumnTables().
     */
    protected function renderFinancialSummary(): void
    {
        $cashCredit = $this->doctorShift->doctor_credit_cash();
        $companyCredit = $this->doctorShift->doctor_credit_company();

        // "المدفوع" here means all non-insurance patients' payments, cash and
        // bank combined — not the cash-only bucket. Refunds clear the
        // underlying deposits, so without adding it back this would read as
        // "never paid" instead of "paid, then refunded". Insurance patients
        // are never refunded, so their table has no refund column — its
        // basis is the billed service amount, not a collected payment.
        $refundedCash = $this->doctorShift->total_refunded_cash();
        $grossCashPaid = $this->doctorShift->clinic_cash() + $this->doctorShift->clinic_bank() + $refundedCash;
        $grossInsuranceAmount = $this->doctorShift->total_services_insurance();

        $this->renderTwoColumnTables(
            [
                'title' => 'المرضى غير التأمين',
                'headers' => ['عدد المرضى', 'المدفوع', 'المسترجع', 'صافي الاستحقاق النقدي'],
                'values' => [
                    (string) $this->doctorShift->count_cash(),
                    number_format($grossCashPaid, 1),
                    number_format($refundedCash, 1),
                    number_format($cashCredit, 1),
                ],
            ],
            [
                'title' => 'مرضى التأمين / الشركات',
                'headers' => ['عدد المرضى', 'اجمالي المبلغ', 'الاستحقاق من التأمين'],
                'values' => [
                    (string) $this->doctorShift->count_insurance(),
                    number_format($grossInsuranceAmount, 1),
                    number_format($companyCredit, 1),
                ],
            ]
        );

        $this->Ln(5);
    }

    /**
     * Renders two bordered summary tables side by side, splitting the page
     * in half. $firstTable is drawn first — under this report's RTL cell
     * flow that places it on the right (the natural first-read position for
     * Arabic), with $secondTable to its left.
     *
     * @param  array{title: string, headers: string[], values: string[]}  $firstTable
     * @param  array{title: string, headers: string[], values: string[]}  $secondTable
     */
    protected function renderTwoColumnTables(array $firstTable, array $secondTable): void
    {
        $gap = 6.0;
        $tableWidth = ($this->pageUsableWidth - $gap) / 2;
        $firstColWidth = $tableWidth / count($firstTable['headers']);
        $secondColWidth = $tableWidth / count($secondTable['headers']);

        $this->SetDrawColorArray(self::COLOR_BORDER);
        $this->SetLineWidth(0.15);

        // Title row
        $this->setFont('arial', 'B', 11);
        $this->SetFillColor(235, 235, 235);
        $this->SetTextColorArray(self::COLOR_TEXT);
        $this->Cell($tableWidth, 8, $firstTable['title'], 1, 0, 'C', true);
        $this->Cell($gap, 8, '', 0, 0);
        $this->Cell($tableWidth, 8, $secondTable['title'], 1, 1, 'C', true);

        // Header row
        $this->setFont('arial', 'B', 10);
        $this->SetFillColorArray(self::COLOR_HEADER_FILL);
        foreach ($firstTable['headers'] as $label) {
            $this->Cell($firstColWidth, 8, $label, 1, 0, 'C', true);
        }
        $this->Cell($gap, 8, '', 0, 0);
        foreach ($secondTable['headers'] as $i => $label) {
            $isLast = $i === count($secondTable['headers']) - 1;
            $this->Cell($secondColWidth, 8, $label, 1, $isLast ? 1 : 0, 'C', true);
        }

        // Value row
        $this->setFont('arial', 'B', 13);
        $this->SetFillColor(255, 255, 255);
        foreach ($firstTable['values'] as $value) {
            $this->Cell($firstColWidth, 10, $value, 1, 0, 'C', true);
        }
        $this->Cell($gap, 10, '', 0, 0);
        foreach ($secondTable['values'] as $i => $value) {
            $isLast = $i === count($secondTable['values']) - 1;
            $this->Cell($secondColWidth, 10, $value, 1, $isLast ? 1 : 0, 'C', true);
        }
    }

    protected function renderPatientsTable(): void
    {
        // Table Columns
        $cols = [
            ['w' => 10, 't' => 'رقم', 'a' => 'C'],
            ['w' => 42, 't' => 'اسم المريض', 'a' => 'C'],
            ['w' => 14, 't' => 'مسترجع', 'a' => 'C'],
            ['w' => 26, 't' => 'الشركة', 'a' => 'C'],
            ['w' => 20, 't' => 'إجمالي', 'a' => 'C'],
            ['w' => 20, 't' => 'نقداً', 'a' => 'C'],
            ['w' => 20, 't' => 'بنك', 'a' => 'C'],
            ['w' => 24, 't' => 'التخفيض', 'a' => 'C'],
            ['w' => 22, 't' => 'حصة الطبيب', 'a' => 'C'],
            ['w' => 22, 't' => 'صافي المركز', 'a' => 'C'],
            ['w' => 0,  't' => 'الخدمات *', 'a' => 'C'],
        ];

        $sumW = 0;
        foreach (array_slice($cols, 0, -1) as $c) {
            $sumW += $c['w'];
        }
        $cols[count($cols) - 1]['w'] = $this->pageUsableWidth - $sumW;

        // Draw Header
        $this->setFont('arial', 'B', 10);
        $this->SetFillColorArray(self::COLOR_HEADER_FILL);
        $this->SetTextColorArray(self::COLOR_TEXT);
        $this->SetDrawColorArray(self::COLOR_BORDER);
        $this->SetLineWidth(0.15);

        foreach ($cols as $c) {
            $this->Cell($c['w'], 9, $c['t'], 'TB', 0, 'C', true);
        }
        $this->Ln();

        // Data Rows
        $this->setFont('arial', '', 9);
        $this->SetLineWidth(0.1);

        $visits = $this->doctorShift->visits->reverse()->filter(fn ($v) => $v->only_lab == 0);

        $rowNum = 0;
        $alternateFillColor1 = [255, 255, 255];
        $alternateFillColor2 = self::COLOR_ALT_FILL;

        foreach ($visits as $visit) {
            $rowNum++;
            $currentFillColor = ($rowNum % 2 == 0) ? $alternateFillColor2 : $alternateFillColor1;
            $isInsurance = (bool) $visit->patient->company_id;
            $this->SetFillColorArray($currentFillColor);
            $this->SetTextColorArray(self::COLOR_TEXT);

            $h = 7;
            $currentDoctor = $this->doctorShift->doctor;

            $doctorCredit = $currentDoctor->doctor_credit($visit, $this->doctorShift);

            $totalDiscount = 0;
            $servicesHtml = '';

            foreach ($visit->requestedServices as $idx => $rs) {
                $serviceName = $rs->service?->name ?? 'خدمة غير معروفة';

                $servicesHtml .= $serviceName;

                if ($idx < count($visit->requestedServices) - 1) {
                    $servicesHtml .= ' - ';
                }

                $price = (float) $rs->price * (int) $rs->count;
                $totalDiscount += (float) $rs->discount;
                $totalDiscount += $price * ((int) ($rs->discount_per ?? 0) / 100);
            }

            $netCenter = $visit->total_paid_services() - $doctorCredit;

            // Signed URL for this specific visit's breakdown — valid 7 days, no auth token needed
            $visitBreakdownUrl = URL::signedRoute(
                'reports.doctor-credit-breakdown',
                ['doctorShift' => $this->doctorShift->id, 'visit' => $visit->id],
                now()->addDays(7)
            );

            $companyName = $visit->patient->company->name ?? '-';
            if ($isInsurance) {
                $companyName .= ' (تأمين)';
            }

            $refundedAmount = $visit->totalRefundedServices();
            $hasRefund = $refundedAmount > 0;

            // Applying a refund clears the underlying deposits, zeroing what
            // this visit reads as paid — add it back here so the row still
            // shows what was actually collected (the ✓ column above already
            // flags that it was refunded, instead of this column silently
            // reading as "never paid"). Refunded amounts are reconstructed
            // into the cash bucket, matching the summary tables above.
            $rowData = [
                $visit->number,
                $visit->patient->name ?? '-',
                $hasRefund ? "\u{2713}" : '',
                $companyName,
                number_format($visit->total_services($currentDoctor), 1),
                number_format($visit->total_paid_services() - $visit->bankak_service() + $refundedAmount, 1),
                number_format($visit->bankak_service(), 1),
                number_format($totalDiscount, 1),
                number_format($doctorCredit, 1),  // index 8 — will be rendered as clickable
                number_format($netCenter, 1),
            ];

            $startY = $this->GetY();

            // Calc max height for cell
            $servicesTextForHeight = strip_tags($servicesHtml);
            $servicesLines = $this->getNumLines($servicesTextForHeight, $cols[10]['w']);
            $rowHeight = max($h, $servicesLines * 5) + 2;

            // Check page break
            if ($startY + $rowHeight > $this->getPageHeight() - $this->getMargins()['bottom']) {
                $this->AddPage();
                $startY = $this->GetY();
            }

            foreach ($rowData as $i => $val) {
                $align = in_array($i, [4, 5, 6, 7, 8, 9]) ? 'C' : $cols[$i]['a'];

                if ($i === 8) {
                    // Cell() has a built-in $link param — simpler and RTL-safe
                    // $this->SetTextColorArray(self::COLOR_LINK);
                    // $this->setFont('arial', 'BU', 9);
                    $this->Cell($cols[$i]['w'], $rowHeight, $val, 'B', 0, 'C', true, $visitBreakdownUrl);
                    $this->setFont('arial', '', 9);
                    // $this->SetTextColorArray(self::COLOR_TEXT);
                } elseif ($i === 3 && $isInsurance) {
                    // $this->setFont('arial', 'I', 8.5);
                    $this->MultiCell($cols[$i]['w'], $rowHeight, $val, 'B', $align, true, 0, null, null, true, 0, false, true, $rowHeight, 'M');
                    $this->setFont('arial', '', 9);
                } elseif ($i === 2 && $val !== '') {
                    // "arial" (WGL4 charset) doesn't include the check mark glyph —
                    // dejavusansb does, and is already bundled with TCPDF.
                    $this->setFont('dejavusansb', '', 10);
                    $this->MultiCell($cols[$i]['w'], $rowHeight, $val, 'B', $align, true, 0, null, null, true, 0, false, true, $rowHeight, 'M');
                    $this->setFont('arial', '', 9);
                } else {
                    $this->MultiCell($cols[$i]['w'], $rowHeight, $val, 'B', $align, true, 0, null, null, true, 0, false, true, $rowHeight, 'M');
                }
            }

            // Services with dynamic height and HTML support for strikethrough
            $this->SetTextColorArray(self::COLOR_MUTED);
            $currentX = $this->GetX();
            $currentY = $this->GetY();

            // Draw background and border first for the services cell
            $this->Cell($cols[10]['w'], $rowHeight, '', 'B', 0, 'R', true);

            // Now write HTML content over it
            $this->SetXY($currentX, $currentY);
            $this->writeHTMLCell($cols[10]['w'], $rowHeight, $currentX, $currentY, $servicesHtml, 0, 1, false, true, 'R', true);

            $this->SetTextColorArray(self::COLOR_TEXT);
        }

        // Totals Row
        $this->setFont('arial', 'B', 10);
        $this->SetFillColorArray(self::COLOR_HEADER_FILL);
        $this->SetTextColorArray(self::COLOR_TEXT);
        $this->SetLineWidth(0.15);

        $totalServices = $this->doctorShift->total_services();
        $totalPaid = $this->doctorShift->total_paid_services();
        $totalBank = $this->doctorShift->total_bank();
        $totalRefundedCash = $this->doctorShift->total_refunded_cash();

        $grandDiscount = 0;
        foreach ($visits as $v) {
            foreach ($v->requestedServices as $rs) {
                $price = (float) $rs->price * (int) $rs->count;
                $grandDiscount += (float) $rs->discount;
                $grandDiscount += $price * ((int) ($rs->discount_per ?? 0) / 100);
            }
        }

        $totalDoctor = $this->doctorShift->doctor_credit_cash() + $this->doctorShift->doctor_credit_company();
        $totalNetCenter = $totalPaid - $totalDoctor;

        $this->Cell($cols[0]['w'] + $cols[1]['w'] + $cols[2]['w'] + $cols[3]['w'], 9, 'الإجمالي العام للمناوبة', 'TB', 0, 'C', true);
        $this->Cell($cols[4]['w'], 9, number_format($totalServices, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[5]['w'], 9, number_format($totalPaid - $totalBank + $totalRefundedCash, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[6]['w'], 9, number_format($totalBank, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[7]['w'], 9, number_format($grandDiscount, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[8]['w'], 9, number_format($totalDoctor, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[9]['w'], 9, number_format($totalNetCenter, 1), 'TB', 0, 'C', true);
        $this->Cell($cols[10]['w'], 9, '', 'TB', 1, 'C', true);

        // Hint below totals row
        $this->setFont('arial', 'I', 8);
        $this->SetTextColorArray(self::COLOR_MUTED);
        $this->Cell(0, 6, '* اضغط على خلية حصة الطبيب (نص مسطّر) في أي صف لفتح تفاصيل الاحتساب للمريض', 0, 1, 'R');
        $this->Ln(4);
    }
}
