<?php

namespace App\Services\Pdf;

use App\Models\LabRequestRefund;
use App\Models\Patient;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use TCPDF;

class LabShiftReport
{
    /**
     * Generate the Lab Shift PDF report content.
     * Returns raw PDF bytes as a string (TCPDF 'S' output mode).
     */
    public function generate(Shift $shift): string
    {
        // --- Data Retrieval ---
        $userIds = DB::table('labrequests')
            ->join('patients', 'patients.id', '=', 'labrequests.pid')
            ->where('patients.shift_id', $shift->id)
            ->whereNotNull('labrequests.user_deposited')
            ->distinct()
            ->pluck('labrequests.user_deposited');

        $refundingUserIds = LabRequestRefund::query()
            ->where('shift_id', $shift->id)
            ->whereNotNull('applied_at')
            ->distinct()
            ->pluck('applied_by');

        $depositingUsers = User::whereIn('id', $userIds->merge($refundingUserIds)->unique())->get();

        $patientsWithLabRequests = Patient::where('shift_id', $shift->id)
            ->whereHas('labrequests')
            ->with(['labrequests', 'doctor', 'company'])
            ->orderBy('visit_number', 'asc')
            ->get();

        // --- PDF Initialization and Configuration ---
        $pdf = new TCPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);

        $pdf->SetCreator(config('app.name', 'Your Application Name'));
        $pdf->SetAuthor(config('app.name', 'Your Application Name'));
        $pdf->SetTitle('تقرير المختبر للوردية رقم: '.$shift->id);
        $pdf->SetSubject('ملخص إيرادات وتفاصيل فحوصات المختبر');
        $pdf->SetKeywords('مختبر, تقرير, وردية, فحوصات, مالي');

        // Header & Footer
        $logoPath = public_path('path/to/your/logo.png');
        $headerLogoWidth = 15;
        $headerTitle = config('app.name', 'اسم المختبر/العيادة');
        $headerString = 'تقرير المختبر للوردية رقم: '.$shift->id."\n".
                        'تاريخ: '.$shift->created_at->format('Y/m/d').' - '.
                        'الوقت: '.$shift->created_at->format('H:i A');
        // $pdf->SetFont('arial', '', 10);
        if (file_exists($logoPath)) {
            $pdf->SetHeaderData($logoPath, $headerLogoWidth, $headerTitle, $headerString);
        } else {
            $pdf->SetHeaderData('', 0, $headerTitle, $headerString);
        }

        $pdf->setHeaderFont(['arial', '', 10]);
        $pdf->setFooterFont(['arial', '', 10]);

        // Margins, Auto Page Breaks, Language, Font
        $pdf->SetMargins(10, 25, 10);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 15);

        $lg = [];
        $lg['a_meta_charset'] = 'UTF-8';
        $lg['a_meta_dir'] = 'rtl';
        $lg['a_meta_language'] = 'ar';
        $lg['w_page'] = 'صفحة';
        $pdf->setLanguageArray($lg);
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);

        $pdf->setFont('arial', '', 18);

        // Colors
        $discountTextColor = [200, 0, 0];
        $defaultTextColor = [0, 0, 0];
        $headerFillColor = [220, 220, 220];
        $groupHeaderFillColor = [51, 65, 85]; // slate-700
        $groupHeaderTextColor = [255, 255, 255];
        $subHeaderFillColor = [226, 232, 240]; // slate-200
        $netFillColor = [236, 253, 245]; // emerald-50
        $refundTextColor = [185, 28, 28];
        $netTextColor = [4, 120, 87]; // emerald-700
        $rowFillColor1 = [255, 255, 255];
        $rowFillColor2 = [248, 250, 252]; // slate-50

        // --- Page 1: Summary by Depositing User ---
        $pdf->AddPage();
        $pageWidth = $pdf->getPageWidth() - $pdf->getMargins()['left'] - $pdf->getMargins()['right'];

        $pdf->SetFont('arial', 'B', 18);
        $pdf->Cell(0, 10, 'ملخص إيرادات المختبر حسب المستخدم (المحصل)', 0, 1, 'C');
        $pdf->Ln(2);

        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetLineWidth(0.2);

        $startX = $pdf->getMargins()['left'];
        $userColWidth = $pageWidth * 0.15;
        $discountColWidth = $pageWidth * 0.10;
        $subColWidth = ($pageWidth - $userColWidth - $discountColWidth) / 6;
        $groupColWidth = $subColWidth * 2;

        if ($depositingUsers->count() > 0) {
            // --- Grouped header: two rows, group labels spanning bank+cash sub-columns ---
            $headerY = $pdf->GetY();
            $pdf->SetFont('arial', 'B', 12);
            $pdf->SetTextColorArray($groupHeaderTextColor);
            $pdf->SetFillColorArray($groupHeaderFillColor);
            $pdf->Cell($userColWidth, 14, 'المستخدم المحصل', 1, 0, 'C', 1);
            $pdf->Cell($discountColWidth, 14, 'إجمالي التخفيض', 1, 0, 'C', 1);
            $pdf->Cell($groupColWidth, 7, 'المدفوع', 1, 0, 'C', 1);
            $pdf->Cell($groupColWidth, 7, 'المرتجع', 1, 0, 'C', 1);
            $pdf->Cell($groupColWidth, 7, 'الصافي', 1, 0, 'C', 1);

            $pdf->SetXY($startX + $userColWidth + $discountColWidth, $headerY + 7);
            $pdf->SetFont('arial', 'B', 11);
            $pdf->SetFillColorArray($subHeaderFillColor);
            $pdf->SetTextColorArray($defaultTextColor);
            for ($i = 0; $i < 3; $i++) {
                $pdf->Cell($subColWidth, 7, 'بنكك', 1, 0, 'C', 1);
                $pdf->Cell($subColWidth, 7, 'نقدي', 1, 0, 'C', 1);
            }
            $pdf->Ln();

            $pdf->SetFont('arial', '', 12);
            $rowNum = 0;

            foreach ($depositingUsers as $user) {
                $paidBank = $shift->bankakLab($user->id);
                $paidCash = $shift->paidLab($user->id) - $paidBank;
                $totalDiscount = $shift->totalLabDiscount($user->id);
                $refundBank = $shift->refundedLabBank($user->id);
                $refundCash = $shift->refundedLab($user->id) - $refundBank;
                $netBank = $paidBank - $refundBank;
                $netCash = $paidCash - $refundCash;

                $rowFill = $rowNum % 2 === 0 ? $rowFillColor1 : $rowFillColor2;
                $rowNum++;

                $pdf->SetFillColorArray($rowFill);
                $pdf->SetTextColorArray($defaultTextColor);
                $pdf->Cell($userColWidth, 7, $user->username, 1, 0, 'R', 1);

                $pdf->SetTextColorArray($totalDiscount > 0 ? $discountTextColor : $defaultTextColor);
                $pdf->Cell($discountColWidth, 7, number_format($totalDiscount, 2), 1, 0, 'C', 1);

                $pdf->SetTextColorArray($defaultTextColor);
                $pdf->Cell($subColWidth, 7, number_format($paidBank, 2), 1, 0, 'C', 1);
                $pdf->Cell($subColWidth, 7, number_format($paidCash, 2), 1, 0, 'C', 1);

                $pdf->SetTextColorArray($refundTextColor);
                $pdf->Cell($subColWidth, 7, $refundBank > 0 ? '-'.number_format($refundBank, 2) : '0.00', 1, 0, 'C', 1);
                $pdf->Cell($subColWidth, 7, $refundCash > 0 ? '-'.number_format($refundCash, 2) : '0.00', 1, 0, 'C', 1);

                $pdf->SetFillColorArray($netFillColor);
                $pdf->SetTextColorArray($netTextColor);
                $pdf->SetFont('arial', 'B', 12);
                $pdf->Cell($subColWidth, 7, number_format($netBank, 2), 1, 0, 'C', 1);
                $pdf->Cell($subColWidth, 7, number_format($netCash, 2), 1, 1, 'C', 1);
                $pdf->SetFont('arial', '', 12);
            }

            // Grand Totals
            $grandPaidBank = $shift->bankakLab();
            $grandPaidCash = $shift->paidLab() - $grandPaidBank;
            $grandTotalDiscount = $shift->totalLabDiscount();
            $grandRefundBank = $shift->refundedLabBank();
            $grandRefundCash = $shift->refundedLab() - $grandRefundBank;
            $grandNetBank = $grandPaidBank - $grandRefundBank;
            $grandNetCash = $grandPaidCash - $grandRefundCash;

            $pdf->SetFont('arial', 'B', 12);
            $pdf->SetFillColorArray($headerFillColor);
            $pdf->SetTextColorArray($defaultTextColor);
            $pdf->Cell($userColWidth, 8, 'الإجمالي العام', 1, 0, 'C', 1);

            $pdf->SetTextColorArray($grandTotalDiscount > 0 ? $discountTextColor : $defaultTextColor);
            $pdf->Cell($discountColWidth, 8, number_format($grandTotalDiscount, 2), 1, 0, 'C', 1);

            $pdf->SetTextColorArray($defaultTextColor);
            $pdf->Cell($subColWidth, 8, number_format($grandPaidBank, 2), 1, 0, 'C', 1);
            $pdf->Cell($subColWidth, 8, number_format($grandPaidCash, 2), 1, 0, 'C', 1);

            $pdf->SetTextColorArray($refundTextColor);
            $pdf->Cell($subColWidth, 8, $grandRefundBank > 0 ? '-'.number_format($grandRefundBank, 2) : '0.00', 1, 0, 'C', 1);
            $pdf->Cell($subColWidth, 8, $grandRefundCash > 0 ? '-'.number_format($grandRefundCash, 2) : '0.00', 1, 0, 'C', 1);

            $pdf->SetFillColorArray($netFillColor);
            $pdf->SetTextColorArray($netTextColor);
            $pdf->Cell($subColWidth, 8, number_format($grandNetBank, 2), 1, 0, 'C', 1);
            $pdf->Cell($subColWidth, 8, number_format($grandNetCash, 2), 1, 1, 'C', 1);
            $pdf->SetTextColorArray($defaultTextColor);
        } else {
            $pdf->SetFont('arial', '', 10);
            $pdf->Cell(0, 7, 'لا توجد بيانات متحصلين لعرضها لهذه الوردية.', 0, 1, 'C');
        }

        $pdf->Ln(5);

        // --- Page 2: Detailed Lab Requests ---
        if ($patientsWithLabRequests->count() > 0) {
            $pdf->AddPage();
            $pageWidthDetails = $pdf->getPageWidth() - $pdf->getMargins()['left'] - $pdf->getMargins()['right'];

            $pdf->SetFont('arial', 'B', 18);
            $pdf->Cell(0, 10, 'تفاصيل طلبات المختبر للمرضى', 0, 1, 'C');
            $pdf->Ln(2);

            $pdf->SetFont('arial', 'B', 12);
            $colWidths = [
                'visit_no' => $pageWidthDetails * 0.05,
                'name' => $pageWidthDetails * 0.18,
                'doctor' => $pageWidthDetails * 0.12,
                'total_val' => $pageWidthDetails * 0.08,
                'paid' => $pageWidthDetails * 0.08,
                'discount' => $pageWidthDetails * 0.07,
                'bank' => $pageWidthDetails * 0.07,
                'company' => $pageWidthDetails * 0.10,
                'tests' => $pageWidthDetails * 0.25,
            ];

            $pdf->SetFillColorArray($headerFillColor);
            $pdf->SetTextColorArray($defaultTextColor);
            $pdf->Cell($colWidths['visit_no'], 7, 'رقم ', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['name'], 7, 'اسم المريض', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['doctor'], 7, 'الطبيب المعالج', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['total_val'], 7, 'إجمالي القيمة', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['paid'], 7, 'المدفوع', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['discount'], 7, 'التخفيض', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['bank'], 7, 'بنكك', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['company'], 7, 'الشركة/الجهة', 1, 0, 'C', 1);
            $pdf->Cell($colWidths['tests'], 7, 'الفحوصات المطلوبة', 1, 1, 'C', 1);

            $pdf->SetFont('arial', '', 10);
            $rowNum = 1;
            $alternateFillColor1 = [255, 255, 255];
            $alternateFillColor2 = [245, 245, 245];

            foreach ($patientsWithLabRequests as $patient) {
                $currentFillColor = ($rowNum % 2 == 0) ? $alternateFillColor2 : $alternateFillColor1;
                $pdf->SetFillColorArray($currentFillColor);
                $fillRow = true;

                $visitNumber = $patient->visit_number ?? 'N/A';
                $patientName = $patient->name ?? 'N/A';
                $doctorName = $patient->doctor->name ?? 'N/A';
                $totalLabValue = $patient->total_lab_value_unpaid();
                $paidLabForPatient = $patient->paid_lab();
                $discountAmount = $patient->discountAmount();
                $labBank = $patient->lab_bank();
                $companyName = $patient->company->name ?? 'نقدي';
                $testsConcatenated = $patient->tests_concatinated();

                $cellHeight = 6;
                $testStringHeight = $pdf->getStringHeight($colWidths['tests'], $testsConcatenated, false, true, '', 1);
                if ($testStringHeight > $cellHeight) {
                    $cellHeight = $testStringHeight;
                }

                $pdf->SetTextColorArray($defaultTextColor);
                $pdf->Cell($colWidths['visit_no'], $cellHeight, $visitNumber, 1, 0, 'C', $fillRow);
                $pdf->Cell($colWidths['name'], $cellHeight, $patientName, 1, 0, 'R', $fillRow);
                $pdf->Cell($colWidths['doctor'], $cellHeight, $doctorName, 1, 0, 'R', $fillRow);
                $pdf->Cell($colWidths['total_val'], $cellHeight, number_format($totalLabValue, 2), 1, 0, 'C', $fillRow);
                $pdf->Cell($colWidths['paid'], $cellHeight, number_format($paidLabForPatient, 2), 1, 0, 'C', $fillRow);

                if ($discountAmount > 0) {
                    $pdf->SetTextColorArray($discountTextColor);
                }
                $pdf->Cell($colWidths['discount'], $cellHeight, number_format($discountAmount, 2), 1, 0, 'C', $fillRow);
                $pdf->SetTextColorArray($defaultTextColor);

                $pdf->Cell($colWidths['bank'], $cellHeight, number_format($labBank, 2), 1, 0, 'C', $fillRow);
                $pdf->Cell($colWidths['company'], $cellHeight, $companyName, 1, 0, 'R', $fillRow);

                $currentY = $pdf->GetY();
                $pdf->MultiCell($colWidths['tests'], $cellHeight, $testsConcatenated, 1, 'R', $fillRow, 1, $pdf->GetX(), $currentY, true, 0, false, true, $cellHeight, 'M');

                $rowNum++;
            }
        } else {
            if ($pdf->getPage() == 1 && $depositingUsers->count() > 0) {
                $pdf->AddPage();
                $pdf->SetFont('arial', 'B', 18);
                $pdf->Cell(0, 10, 'تفاصيل طلبات المختبر للمرضى', 0, 1, 'C');
                $pdf->Ln(2);
            }
            $pdf->SetFont('arial', '', 10);
            $pdf->Cell(0, 7, 'لا توجد تفاصيل طلبات مختبر لعرضها لهذه الوردية.', 0, 1, 'C');
        }

        // Footer info
        $pdf->Ln(10);
        $pdf->SetFont('arial', '', 8);
        $pdf->Cell(0, 5, 'تم إنشاء هذا التقرير بواسطة: '.config('app.name', 'نظام إدارة المختبر'), 0, 1, 'L');
        $pdf->Cell(0, 5, 'تاريخ الإنشاء: '.now()->format('Y/m/d H:i:s'), 0, 1, 'L');

        $fileName = 'LabReport_Shift_'.$shift->id.'_'.now()->format('Ymd_His').'.pdf';

        return $pdf->Output($fileName, 'S');
    }
}
