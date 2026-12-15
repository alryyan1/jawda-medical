<?php

use App\Http\Controllers\Api\AnalysisController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BindingController;
use App\Http\Controllers\Api\CashDenominationController;
use App\Http\Controllers\Api\ChildGroupController;
use App\Http\Controllers\Api\ChildTestController;
use App\Http\Controllers\Api\ChildTestOptionController;
use App\Http\Controllers\Api\ClinicWorkspaceController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CompanyMainTestController;
use App\Http\Controllers\Api\CompanyRelationController;
use App\Http\Controllers\Api\CompanyReportController;
use App\Http\Controllers\Api\CompanyServiceController;
use App\Http\Controllers\Api\ContainerController;
use App\Http\Controllers\Api\CostController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceChildTestNormalRangeController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DoctorLabTestProfileController;
use App\Http\Controllers\Api\DoctorServiceController;
use App\Http\Controllers\Api\DoctorShiftController;
use App\Http\Controllers\Api\DoctorVisitController;
use App\Http\Controllers\Api\ExcelController;
use App\Http\Controllers\Api\FieldTextSuggestionController;
use App\Http\Controllers\Api\HL7MessageController;
use App\Http\Controllers\Api\HL7MessageInsertController;
use App\Http\Controllers\Api\ImageProxyController;
use App\Http\Controllers\Api\Lab2LabController;
use App\Http\Controllers\Api\LabRequestController;
use App\Http\Controllers\Api\LabRequestDiscountReportController;
use App\Http\Controllers\Api\LabRequestRefundController;
use App\Http\Controllers\Api\MainTestController;
use App\Http\Controllers\Api\MedicalAttachmentController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PartyController;
use App\Http\Controllers\Api\PartyServiceCostController;
use App\Http\Controllers\Api\PatientAppointmentController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PatientMedicalHistoryController;
use App\Http\Controllers\Api\PatientPhoneReportController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RequestedServiceCostController;
use App\Http\Controllers\Api\RequestedServiceDepositController;
use App\Http\Controllers\Api\RequestedServiceDiagnosisController;
use App\Http\Controllers\Api\RequestedServiceRefundController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SampleCollectionController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\ServiceGroupController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SettingUploadController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\SpecialistController;
use App\Http\Controllers\Api\SubcompanyController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserDocSelectionController;
use App\Http\Controllers\Api\UserPatientActivityReportController;
use App\Http\Controllers\Api\VisitDiagnosisController;
use App\Http\Controllers\Api\VisitDocumentsWhatsAppController;
use App\Http\Controllers\Api\VisitDoseController;
use App\Http\Controllers\Api\VisitIntakeOutputController;
use App\Http\Controllers\Api\VisitMedicalReportController;
use App\Http\Controllers\Api\VisitPrescriptionController;
use App\Http\Controllers\Api\VisitServiceController;
use App\Http\Controllers\Api\VisitVitalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/
/*
    |--------------------------------------------------------------------------
    | Doctor Specific Service Configuration Routes
    |--------------------------------------------------------------------------
    */

Route::get('/doctors/{doctor}/configured-services', [DoctorServiceController::class, 'index']);
Route::get('/doctors/{doctor}/available-services-for-config', [DoctorServiceController::class, 'availableServices']);
Route::post('/doctors/{doctor}/configure-service', [DoctorServiceController::class, 'store']);
Route::put('/doctors/{doctor}/configure-service/{service}', [DoctorServiceController::class, 'update']);
Route::delete('/doctors/{doctor}/configure-service/{service}', [DoctorServiceController::class, 'destroy']);
Route::delete('/doctors/{doctor}/configure-services', [DoctorServiceController::class, 'destroyAll']);
Route::post('/doctors/{doctor}/configure-services/by-group', [DoctorServiceController::class, 'bulkStoreByGroup']);
/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

/*
|--------------------------------------------------------------------------
| HL7 Client Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/
Route::get('/hl7-client/status', [\App\Http\Controllers\Api\HL7ClientController::class, 'status']);
Route::post('/hl7-client/start', [\App\Http\Controllers\Api\HL7ClientController::class, 'start']);
Route::post('/hl7-client/stop', [\App\Http\Controllers\Api\HL7ClientController::class, 'stop']);
Route::post('/hl7-client/toggle', [\App\Http\Controllers\Api\HL7ClientController::class, 'toggle']);

// Public PDF route for Doctors List (opens in new tab)
Route::get('/reports/doctors-list/pdf', [ReportController::class, 'exportDoctorsListToPdf']);

// Public route — doctor names are not sensitive; used for Finance settings mapping
Route::get('/all-doctors', [DoctorController::class, 'allDoctors']);

// Public route — server-to-server patient search for the inpatient system's admission dialog
Route::get('/public/patients-search', [PatientController::class, 'publicSearch']);

// Public route — server-to-server patient registration from the inpatient admission system
Route::post('/public/admission-patients', [PatientController::class, 'storeFromAdmission'])->middleware('throttle:30,1');

Route::get('/lab/pending-queue', [LabRequestController::class, 'getLabPendingQueue']);
// Registered before the apiResource so the literal path is not captured by main-tests/{main_test}
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/main-tests/export-prices-excel', [MainTestController::class, 'exportPricesExcel']);
    Route::post('/main-tests/import-prices-excel', [MainTestController::class, 'importPricesExcel']);
});
Route::apiResource('main-tests', MainTestController::class);
Route::get('/visits/{visit}/lab-requests', [LabRequestController::class, 'indexForVisit']);

Route::middleware('auth:sanctum')->group(function () {
    // SMS
    Route::post('/sms/send', [SmsController::class, 'send']);
    /*
      |--------------------------------------------------------------------------
      | User Authentication & Profile Routes
      |--------------------------------------------------------------------------
      */
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/get-users', [UserController::class, 'index']);
    Route::post('/logout', [AuthController::class, 'logout']);

    /*
      |--------------------------------------------------------------------------
      | User & Role Management Routes
      |--------------------------------------------------------------------------
      */
    Route::get('roles-list', [UserController::class, 'getRolesList']);
    Route::get('users-list', [UserController::class, 'indexList']);
    Route::get('permissions-list', [RoleController::class, 'getPermissionsList']);
    // Specific routes must come before apiResource to avoid route model binding conflicts
    Route::get('/users/with-shift-transactions', [UserController::class, 'getUsersWithShiftTransactions']);
    Route::get('/users/shift-patient-transactions', [UserController::class, 'getUserShiftPatientTransactions']);
    Route::get('/users/lab-deposits-for-shift', [UserController::class, 'getUsersWithLabDepositsForShift']);
    Route::apiResource('users', UserController::class);
    Route::apiResource('roles', RoleController::class);
    Route::post('/users/{user}/update-password', [UserController::class, 'updatePassword']);

    /*
      |--------------------------------------------------------------------------
      | Medical Staff Routes (Doctors & Specialists)
      |--------------------------------------------------------------------------
      */
    // Specialists
    Route::get('specialists-list', [SpecialistController::class, 'indexList']);
    Route::apiResource('specialists', SpecialistController::class);

    // Doctors
    Route::get('doctors-list', [DoctorController::class, 'indexList']);
    Route::apiResource('doctors', DoctorController::class);

    // Favorite Doctors Management
    Route::get('/favorite-doctors', [UserDocSelectionController::class, 'index']);
    Route::get('/doctors-with-favorites', [UserDocSelectionController::class, 'getDoctorsWithFavorites']);
    Route::post('/favorite-doctors', [UserDocSelectionController::class, 'store']);
    Route::post('/favorite-doctors/toggle', [UserDocSelectionController::class, 'toggle']);
    Route::delete('/favorite-doctors/{docId}', [UserDocSelectionController::class, 'destroy']);

    /*
      |--------------------------------------------------------------------------
      | Shift Management Routes
      |--------------------------------------------------------------------------
      */
    // General Shifts
    Route::get('/shifts/all', [ShiftController::class, 'getAllShifts']);
    Route::get('/shifts/current-open', [ShiftController::class, 'getCurrentOpenShift']);
    Route::get('/shifts/current-shift', [ShiftController::class, 'getCurrentShift']);
    Route::post('/shifts/open', [ShiftController::class, 'openShift']);
    Route::put('/shifts/{shift}/close', [ShiftController::class, 'closeShift']);
    Route::put('/shifts/{shift}/financials', [ShiftController::class, 'updateFinancials']);
    Route::apiResource('shifts', ShiftController::class)->except(['store', 'update', 'destroy']);

    // Doctor Shifts
    Route::get('/active-doctor-shifts', [DoctorShiftController::class, 'getActiveShifts']);
    Route::get('/doctors-with-shift-status', [DoctorShiftController::class, 'getDoctorsWithShiftStatus']);
    Route::post('/doctor-shifts/start', [DoctorShiftController::class, 'startShift']);
    Route::post('/doctor-shifts/compute-snapshot-batch', [DoctorShiftController::class, 'computeSnapshotBatch']);
    Route::put('/doctor-shifts/{doctorShift}/end', [DoctorShiftController::class, 'endShift']);
    Route::get('/doctor-shifts/{doctorShift}/financial-summary', [DoctorShiftController::class, 'showFinancialSummary']);
    Route::post('/doctor-shifts/{doctorShift}/send-whatsapp', [DoctorShiftController::class, 'sendWhatsapp']);
    Route::get('/doctor-shifts/{doctorShift}/adjacent', [DoctorShiftController::class, 'adjacent']);
    Route::get('/doctor-shifts/{doctorShift}/users-payment-summary', [DoctorShiftController::class, 'usersPaymentSummary']);
    Route::get('/doctor-shifts/{doctorShift}/users-insurance-payment-summary', [DoctorShiftController::class, 'usersInsurancePaymentSummary']);
    Route::get('/doctor-shifts/{doctorShift}/users-who-payed-doctor', [DoctorShiftController::class, 'usersWhoPayedDoctor']);
    Route::apiResource('doctor-shifts', DoctorShiftController::class)->except(['store', 'update']);

    /*
      |--------------------------------------------------------------------------
      | Patient & Visit Management Routes
      |--------------------------------------------------------------------------
      */

    // New route for searching visits by patient name for autocomplete:
    Route::get('/doctor-visits/search-by-patient', [PatientController::class, 'searchRecentDoctorVisitsByPatientName']);
    Route::get('/patients/recent-lab-activity', [PatientController::class, 'getRecentLabActivityPatients']);

    Route::get('/patients/search-existing', [PatientController::class, 'searchExisting']);
    Route::get('/patients/lab2lab-today-saved-ids', [Lab2LabController::class, 'todaySavedObjectIds']);
    Route::post('/patients/{doctorVisit}/store-visit-from-history', [PatientController::class, 'storeVisitFromHistory']);
    // Patients
    Route::apiResource('patients', PatientController::class);
    Route::get('/clinic-active-patients', [ClinicWorkspaceController::class, 'getActivePatients']);
    Route::get('/clinic-active-patients/counts-by-day', [ClinicWorkspaceController::class, 'getPatientCountsByDay']);
    Route::get('/patients/{patient}/medical-history', [PatientMedicalHistoryController::class, 'show']);
    Route::put('/patients/{patient}/medical-history', [PatientMedicalHistoryController::class, 'update']);
    Route::get('/patients/{patient}/medical-history-pdf', [PatientMedicalHistoryController::class, 'generatePdf']);

    // Field text suggestions (per-field word autocomplete for clinical notes)
    Route::get('/field-text-suggestions/{fieldKey}', [FieldTextSuggestionController::class, 'index']);
    Route::post('/field-text-suggestions', [FieldTextSuggestionController::class, 'store']);

    // Doctor Visits
    Route::get('/visits-summary', [DoctorVisitController::class, 'summaryIndex']);
    Route::get('/doctor-visits/trashed', [DoctorVisitController::class, 'trashed']);
    Route::post('/doctor-visits/{id}/restore', [DoctorVisitController::class, 'restore']);
    Route::put('/doctor-visits/{doctorVisit}/status', [DoctorVisitController::class, 'updateStatus']);
    Route::apiResource('doctor-visits', DoctorVisitController::class);

    // Visit Services
    Route::get('/visits/{visit}/available-services', [VisitServiceController::class, 'getAvailableServices']);
    Route::get('/visits/{visit}/requested-services', [VisitServiceController::class, 'getRequestedServices']);
    Route::post('/visits/{visit}/request-services', [VisitServiceController::class, 'addRequestedServices']);
    Route::put('/requested-services/{requestedService}', [VisitServiceController::class, 'updateRequestedService']);
    Route::delete('/visits/{visit}/requested-services/{requestedService}', [VisitServiceController::class, 'removeRequestedService']);
    Route::post('/visits/{visit}/requested-services/{requestedService}/unpay', [VisitServiceController::class, 'unpayRequestedService']);

    // Diagnosis routes
    Route::get('/requested-services/{requestedService}/diagnosis', [RequestedServiceDiagnosisController::class, 'show']);
    Route::post('/requested-services/{requestedService}/diagnosis', [RequestedServiceDiagnosisController::class, 'store']);
    Route::put('/requested-service-diagnoses/{diagnosis}', [RequestedServiceDiagnosisController::class, 'update']);
    Route::get('/requested-service-diagnoses/{diagnosis}/pdf', [RequestedServiceDiagnosisController::class, 'generatePdf']);
    Route::post('/requested-services/{requestedService}/deposits', [RequestedServiceDepositController::class, 'store']);

    // Medical attachments (Doctor Portal medical file)
    Route::get('/patients/{patient}/attachments', [MedicalAttachmentController::class, 'index']);
    Route::post('/doctor-visits/{doctorVisit}/attachments', [MedicalAttachmentController::class, 'store']);
    Route::delete('/attachments/{attachment}', [MedicalAttachmentController::class, 'destroy']);

    // Visit diagnosis / clinical note (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/diagnosis', [VisitDiagnosisController::class, 'show']);
    Route::post('/doctor-visits/{doctorVisit}/diagnosis', [VisitDiagnosisController::class, 'store']);
    Route::put('/visit-diagnoses/{visitDiagnosis}', [VisitDiagnosisController::class, 'update']);
    Route::get('/visit-diagnoses/{visitDiagnosis}/pdf', [VisitDiagnosisController::class, 'generatePdf']);

    // Visit medical report (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/medical-report', [VisitMedicalReportController::class, 'show']);
    Route::post('/doctor-visits/{doctorVisit}/medical-report', [VisitMedicalReportController::class, 'store']);
    Route::get('/doctor-visits/{doctorVisit}/medical-reports', [VisitMedicalReportController::class, 'fileHistory']);
    Route::put('/visit-medical-reports/{visitMedicalReport}', [VisitMedicalReportController::class, 'update']);
    Route::get('/visit-medical-reports/{visitMedicalReport}/pdf', [VisitMedicalReportController::class, 'generatePdf']);

    // Patient appointments (Doctor Portal medical file)
    Route::get('/patients/{patient}/appointments', [PatientAppointmentController::class, 'index']);
    Route::post('/patients/{patient}/appointments', [PatientAppointmentController::class, 'store']);
    Route::post('/patient-appointments/{patientAppointment}/resend-whatsapp', [PatientAppointmentController::class, 'resendWhatsapp']);
    Route::put('/patient-appointments/{patientAppointment}/cancel', [PatientAppointmentController::class, 'cancel']);

    // Visit documents WhatsApp menu (Doctor Portal medical file)
    Route::post('/doctor-visits/{doctorVisit}/send-documents-whatsapp', [VisitDocumentsWhatsAppController::class, 'sendMenu']);
    Route::post('/doctor-visits/{doctorVisit}/send-document-whatsapp', [VisitDocumentsWhatsAppController::class, 'sendDocument']);

    // Visit prescriptions (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/prescriptions', [VisitPrescriptionController::class, 'index']);
    Route::post('/doctor-visits/{doctorVisit}/prescriptions', [VisitPrescriptionController::class, 'store']);
    Route::put('/visit-prescriptions/{visitPrescription}', [VisitPrescriptionController::class, 'update']);
    Route::delete('/visit-prescriptions/{visitPrescription}', [VisitPrescriptionController::class, 'destroy']);
    Route::get('/visit-prescriptions/{visitPrescription}/pdf', [VisitPrescriptionController::class, 'generatePdf']);
    Route::get('/doctor-visits/{doctorVisit}/prescriptions-pdf', [VisitPrescriptionController::class, 'generateAllPdf']);

    // Visit vitals (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/vitals', [VisitVitalController::class, 'index']);
    Route::post('/doctor-visits/{doctorVisit}/vitals', [VisitVitalController::class, 'store']);
    Route::put('/doctor-visits/{doctorVisit}/vitals/{vital}', [VisitVitalController::class, 'update']);
    Route::delete('/doctor-visits/{doctorVisit}/vitals/{vital}', [VisitVitalController::class, 'destroy']);
    Route::get('/patients/{patient}/vitals-trend', [VisitVitalController::class, 'trend']);
    Route::get('/doctor-visits/{doctorVisit}/vitals-pdf', [VisitVitalController::class, 'generatePdf']);

    // Visit doses / MAR (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/doses', [VisitDoseController::class, 'index']);
    Route::post('/doctor-visits/{doctorVisit}/doses', [VisitDoseController::class, 'store']);
    Route::put('/doctor-visits/{doctorVisit}/doses/{dose}', [VisitDoseController::class, 'update']);
    Route::delete('/doctor-visits/{doctorVisit}/doses/{dose}', [VisitDoseController::class, 'destroy']);
    Route::post('/doctor-visits/{doctorVisit}/doses/{dose}/send-whatsapp', [VisitDoseController::class, 'sendWhatsapp']);
    Route::get('/doctor-visits/{doctorVisit}/companion-contact', [VisitDoseController::class, 'companionContact']);

    // Visit intake/output (fluid balance) chart (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/intake-outputs', [VisitIntakeOutputController::class, 'index']);
    Route::post('/doctor-visits/{doctorVisit}/intake-outputs', [VisitIntakeOutputController::class, 'store']);
    Route::put('/doctor-visits/{doctorVisit}/intake-outputs/{intakeOutput}', [VisitIntakeOutputController::class, 'update']);
    Route::delete('/doctor-visits/{doctorVisit}/intake-outputs/{intakeOutput}', [VisitIntakeOutputController::class, 'destroy']);

    // Visit summary PDF (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/summary-pdf', [DoctorVisitController::class, 'generateSummaryPdf']);

    // Short stay admission chart PDF — admission summary, medications (MAR), vitals monitoring, intake/output
    Route::get('/doctor-visits/{doctorVisit}/short-stay-admission-pdf', [DoctorVisitController::class, 'generateShortStayAdmissionPdf']);

    // Other visits sharing the same File (Doctor Portal medical file)
    Route::get('/doctor-visits/{doctorVisit}/same-file', [DoctorVisitController::class, 'sameFile']);

    // Requested Service Costs
    Route::get('/requested-services/{requestedService}/costs', [RequestedServiceCostController::class, 'indexForRequestedService']);
    Route::post('/requested-services/{requestedService}/costs', [RequestedServiceCostController::class, 'store']);
    Route::put('/requested-service-costs/{requestedServiceCost}', [RequestedServiceCostController::class, 'update']);
    Route::delete('/requested-service-costs/{requestedServiceCost}', [RequestedServiceCostController::class, 'destroy']);
    Route::get('/reports/patient-service-costs', [RequestedServiceCostController::class, 'report']);
    Route::get('/reports/patient-service-costs/pdf', [RequestedServiceCostController::class, 'reportPdf']);
    Route::get('/reports/lab-request-discounts', [LabRequestDiscountReportController::class, 'report']);
    Route::get('/reports/lab-request-discounts/pdf', [LabRequestDiscountReportController::class, 'reportPdf']);
    Route::get('/reports/lab-request-discounts/excel', [LabRequestDiscountReportController::class, 'reportExcel']);
    Route::get('/reports/patient-phones', [PatientPhoneReportController::class, 'report']);
    Route::get('/reports/patient-phones/excel', [PatientPhoneReportController::class, 'reportExcel']);
    Route::get('/reports/user-patient-activity', [UserPatientActivityReportController::class, 'report']);
    Route::get('/reports/user-patient-activity/pdf', [UserPatientActivityReportController::class, 'reportPdf']);

    /*
      |--------------------------------------------------------------------------
      | Company & Service Management Routes
      |--------------------------------------------------------------------------
      */
    // Companies
    Route::get('companies-list', [CompanyController::class, 'indexList']);
    Route::apiResource('companies', CompanyController::class);
    Route::post('companies/activate-all', [CompanyController::class, 'activateAll']);
    Route::put('companies/{company}/firestore-id', [CompanyController::class, 'updateFirestoreId']);

    // Company Services
    Route::get('companies/{company}/contracted-services', [CompanyServiceController::class, 'index']);
    Route::get('companies/{company}/available-services', [CompanyServiceController::class, 'availableServices']);
    Route::post('companies/{company}/contracted-services', [CompanyServiceController::class, 'store']);
    Route::put('companies/{company}/contracted-services/{service}', [CompanyServiceController::class, 'update']);
    Route::delete('companies/{company}/contracted-services/{service}', [CompanyServiceController::class, 'destroy']);
    Route::post('companies/{company}/contracted-services/import-all', [CompanyServiceController::class, 'importAllServices']);

    // Parties
    Route::get('parties-list', [PartyController::class, 'indexList']);
    Route::apiResource('parties', PartyController::class);

    // Party Service Costs
    Route::get('parties/{party}/service-costs', [PartyServiceCostController::class, 'index']);
    Route::get('parties/{party}/available-services', [PartyServiceCostController::class, 'availableServices']);
    Route::post('parties/{party}/service-costs', [PartyServiceCostController::class, 'store']);
    Route::put('parties/{party}/service-costs/{service}', [PartyServiceCostController::class, 'update']);
    Route::delete('parties/{party}/service-costs/{service}', [PartyServiceCostController::class, 'destroy']);
    Route::post('parties/{party}/service-costs/import-by-group', [PartyServiceCostController::class, 'importByServiceGroup']);

    // Services & Service Groups
    Route::get('service-groups-list', [ServiceGroupController::class, 'indexList']);
    Route::get('/service-groups-with-services', [ServiceGroupController::class, 'getGroupsWithServices']);
    Route::get('services-list', [ServiceController::class, 'indexList']);
    Route::get('services/trashed', [ServiceController::class, 'trashed']);
    Route::post('services/{id}/restore', [ServiceController::class, 'restore']);
    Route::get('services/export-prices-excel', [ServiceController::class, 'exportPricesExcel']);
    Route::post('services/import-prices-excel', [ServiceController::class, 'importPricesExcel']);
    Route::apiResource('services', ServiceController::class);

    /*
      |--------------------------------------------------------------------------
      | Finance & Settings Routes
      |--------------------------------------------------------------------------
      */
    Route::get('/user/current-shift-income-summary', [UserController::class, 'getCurrentUserShiftIncomeSummary']);

    Route::post('/settings/upload', [SettingUploadController::class, 'upload']);
    // Settings
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::post('/settings', [SettingsController::class, 'update']);

    // Payment Methods
    Route::get('/payment-methods', [PaymentMethodController::class, 'index']);
    Route::post('/payment-methods', [PaymentMethodController::class, 'store']);
    Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update']);
    Route::delete('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy']);

    // Bindings Management (CBC, Chemistry, Hormone)
    Route::get('/bindings', [BindingController::class, 'index']);
    Route::get('/bindings/table-columns', [BindingController::class, 'getTableColumns']);
    Route::get('/bindings/table-data', [BindingController::class, 'getTableData']);
    Route::post('/bindings', [BindingController::class, 'store']);
    Route::put('/bindings/{id}', [BindingController::class, 'update']);
    Route::delete('/bindings/{id}', [BindingController::class, 'destroy']);
    Route::delete('/bindings/table-record/{id}', [BindingController::class, 'deleteTableRecord']);

    Route::get('/reports/doctor-shifts/pdf', [ReportController::class, 'doctorShiftsReportPdf']);
    Route::get('/reports/doctor-shifts/excel', [ExcelController::class, 'doctorShiftsReportExcel']);
    Route::get('/reports/specialist-shifts/excel', [ExcelController::class, 'specialistShiftsReportExcel']);
    Route::get('/reports/service-statistics', [ReportController::class, 'serviceStatistics']);

    Route::get('containers-list', [ContainerController::class, 'indexList']);
    Route::post('containers', [ContainerController::class, 'store']); // For quick add dialog
    // Route::apiResource('containers', ContainerController::class); // If full CRUD for containers

    Route::apiResource('offers', OfferController::class);
    Route::get('offers-main-tests', [OfferController::class, 'getMainTests']);
    Route::get('units-list', [UnitController::class, 'indexList']);
    Route::post('units', [UnitController::class, 'store']);
    Route::get('child-groups-list', [ChildGroupController::class, 'indexList']);
    Route::post('child-groups', [ChildGroupController::class, 'store']);

    // Nested resource for child tests under a main test
    Route::apiResource('main-tests.child-tests', ChildTestController::class)->shallow();
    // Get all child tests (for autocomplete)
    Route::get('/child-tests', [ChildTestController::class, 'getAll']);
    // JSON params dedicated endpoints for child tests
    Route::get('/child-tests/{child_test}/json-params', [\App\Http\Controllers\Api\ChildTestController::class, 'getJsonParams']);
    Route::put('/child-tests/{child_test}/json-params', [\App\Http\Controllers\Api\ChildTestController::class, 'updateJsonParams']);
    Route::put('/batch-update-prices', [MainTestController::class, 'batchUpdatePrices']);
    Route::post('/main-tests/batch-delete', [MainTestController::class, 'batchDeleteTests']); // Using POST for body with IDs
    Route::get('/reports/lab-price-list/pdf', [ReportController::class, 'generatePriceListPdf']);
    Route::get('/reports/price-list-pdf', [MainTestController::class, 'generatePriceListPdf']);

    Route::get('packages-list', [PackageController::class, 'indexList']);
    Route::apiResource('packages', PackageController::class);

    // Routes for managing main test contracts of a specific company
    Route::get('companies/{company}/contracted-main-tests', [CompanyMainTestController::class, 'index']);
    Route::get('companies/{company}/available-main-tests', [CompanyMainTestController::class, 'availableMainTests']);
    Route::post('companies/{company}/contracted-main-tests', [CompanyMainTestController::class, 'store']);
    Route::post('companies/{company}/contracted-main-tests/import-all', [CompanyMainTestController::class, 'importAllMainTests']);
    Route::get('companies/{company}/contracted-main-tests/export-excel', [CompanyMainTestController::class, 'exportContractsExcel']);
    Route::post('companies/{company}/contracted-main-tests/import-excel', [CompanyMainTestController::class, 'importContractsExcel']);
    Route::post('companies/{targetCompany}/copy-main-test-contracts-from/{sourceCompany}', [CompanyMainTestController::class, 'copyContractsFrom']);
    // Note: For update and destroy, Laravel's route model binding will bind {main_test} to a MainTest instance
    Route::put('companies/{company}/contracted-main-tests/{main_test}', [CompanyMainTestController::class, 'update']);
    Route::delete('companies/{company}/contracted-main-tests/{main_test}', [CompanyMainTestController::class, 'destroy']);
    // Example for a dedicated route to assign tests if needed, though update handles it
    // Route::post('packages/{package}/assign-tests', [PackageController::class, 'assignTests']);

    Route::get('/reports/company/{company}/service-contracts/pdf', [ReportController::class, 'generateCompanyServiceContractPdf']);
    Route::get('/reports/company/{company}/test-contracts/pdf', [ReportController::class, 'generateCompanyMainTestContractPdf']);

    // Lab Requests
    // Removed: container barcode and print-all-samples endpoints
    Route::get('/visits/{visit}/available-lab-tests', [LabRequestController::class, 'availableTestsForVisit']);
    Route::get('/visits/{visit}/top-requested-lab-tests', [LabRequestController::class, 'topRequestedTestsForVisit']);
    Route::post('/visits/{visit}/lab-requests-batch', [LabRequestController::class, 'storeBatchForVisit']);
    Route::post('/visits/{visit}/lab-requests/notify-lab', [LabRequestController::class, 'notifyLabReception']);
    Route::post('/discount-lab-requests', [\App\Http\Controllers\DiscountLabRequestController::class, 'store']);

    // Doctor-owned saved lab test profiles/panels (Doctor Portal)
    Route::get('/doctor-lab-test-profiles', [DoctorLabTestProfileController::class, 'index']);
    Route::post('/doctor-lab-test-profiles', [DoctorLabTestProfileController::class, 'store']);
    Route::put('/doctor-lab-test-profiles/{profile}', [DoctorLabTestProfileController::class, 'update']);
    Route::delete('/doctor-lab-test-profiles/{profile}', [DoctorLabTestProfileController::class, 'destroy']);

    Route::put('/labrequests/{labrequest}', [LabRequestController::class, 'update']);
    Route::delete('/labrequests/{labrequest}', [LabRequestController::class, 'destroy']);
    Route::post('/labrequests/{labrequest}/pay', [LabRequestController::class, 'recordPayment']);
    Route::post('/labrequests/{labrequest}/refund-requests', [LabRequestRefundController::class, 'store']);
    Route::get('/lab-request-refunds', [LabRequestRefundController::class, 'index']);
    Route::post('/lab-request-refunds/{refund}/apply', [LabRequestRefundController::class, 'apply']);
    Route::post('/requested-services/{requestedService}/refund-requests', [RequestedServiceRefundController::class, 'store']);
    Route::get('/requested-service-refunds', [RequestedServiceRefundController::class, 'index']);
    Route::post('/requested-service-refunds/{refund}/apply', [RequestedServiceRefundController::class, 'apply']);
    Route::post('/labrequests/{labrequest}/authorize', [LabRequestController::class, 'authorizeResults']);
    Route::post('/labrequests/{labRequest}/upload-image', [LabRequestController::class, 'uploadImage']);
    Route::delete('/labrequests/{labRequest}/remove-image', [LabRequestController::class, 'removeImage']);

    Route::get('/lab/ready-for-print-queue', [LabRequestController::class, 'getLabReadyForPrintQueue']);
    Route::get('/lab/unfinished-results-queue', [LabRequestController::class, 'getLabUnfinishedResultsQueue']);
    Route::get('/lab/queue-item/{visitId}', [LabRequestController::class, 'getSinglePatientLabQueueItem']);

    // This is the endpoint that ResultEntryPanel uses to get all data for one LabRequest
    Route::get('/labrequests/{labrequest}/for-result-entry', [LabRequestController::class, 'getLabRequestForEntry']);

    Route::post('/labrequests/{requestedResult}/results', [LabRequestController::class, 'saveSingleResult']);
    Route::patch('/labrequests/{labrequest}/childtests/{child_test}/result', [LabRequestController::class, 'saveSingleResult']);
    Route::patch('/labrequests/{labrequest}/childtests/{child_test}/normal-range', [LabRequestController::class, 'updateNormalRange']);
    Route::patch('/labrequests/{labrequest}/comment', [LabRequestController::class, 'updateComment']);

    // Comment suggestions endpoints
    Route::get('/lab/comment-suggestions', [LabRequestController::class, 'getCommentSuggestions']);
    Route::post('/lab/comment-suggestions', [LabRequestController::class, 'addCommentSuggestion']);

    // Organism suggestions endpoints
    Route::get('/lab/suggestions', [LabRequestController::class, 'getSuggestions']);
    Route::post('/lab/suggestions', [LabRequestController::class, 'addSuggestion']);

    // Generic LabRequest CRUD (if needed separately from visit context for some actions)
    Route::apiResource('labrequests', LabRequestController::class)->except(['index', 'store']);
    Route::post('/main-tests/{main_test}/child-tests/batch-update-order', [ChildTestController::class, 'batchUpdateOrder'])->middleware('auth:sanctum');
    Route::apiResource('child-tests.options', ChildTestOptionController::class)->shallow()->except(['show']);
    Route::get('/cost-categories-list', [CostController::class, 'getCostCategories']);
    Route::post('/cost-categories', [CostController::class, 'storeCostCategory']);
    Route::put('/cost-categories/{costCategory}', [CostController::class, 'updateCostCategory']);
    // api/main-tests/find/123
    Route::get('/main-tests/find/{identifier}', [MainTestController::class, 'findByIdOrCode']);
    Route::delete('/visits/{visit}/lab-requests/clear-pending', [LabRequestController::class, 'clearPendingRequests'])->middleware('auth:sanctum');
    Route::post('/labrequests/{labrequest}/unpay', [LabRequestController::class, 'unpay'])->middleware('auth:sanctum');
    Route::post('/costs', [CostController::class, 'store']); // For the dialog
    Route::put('/costs/{cost}', [CostController::class, 'update']);
    Route::delete('/costs/{cost}', [CostController::class, 'destroy']); // For deleting costs
    // The route api/visits/48/lab-requests/batch-pay could not be found
    Route::post('/visits/{visit}/lab-requests/batch-pay', [LabRequestController::class, 'batchPayLabRequests'])->middleware('auth:sanctum');
    // Route::apiResource('costs', CostController::class); // For full CRUD page later
    // The `except(['index', 'store'])` means GET /labrequests/{labrequest} (for show) SHOULD be defined by apiResource.
    Route::get('/reports/monthly-lab-income/pdf', [ReportController::class, 'generateMonthlyLabIncomePdf']);
    Route::get('/dashboard/summary', [DashboardController::class, 'getSummary'])->middleware('auth:sanctum');
    Route::get('/dashboard/financial-summary', [DashboardController::class, 'getFinancialSummary'])->middleware('auth:sanctum');
    Route::get('/shifts/{shift}/financial-summary', [ShiftController::class, 'getFinancialSummary'])->middleware('auth:sanctum');
    Route::get('/subcompanies-list', [SubcompanyController::class, 'indexList'])->middleware('auth:sanctum');
    Route::post('/subcompanies', [SubcompanyController::class, 'store'])->middleware('auth:sanctum');
    // Routes: /company-relations-list and POST /company-relations.
    Route::get('/company-relations-list', [CompanyRelationController::class, 'indexList'])->middleware('auth:sanctum');
    // the route api/companies/1/relations could not be found
    Route::post('/companies/{company}/relations', [CompanyRelationController::class, 'store'])->middleware('auth:sanctum');

    // "The route api/company-relations could not be found."
    Route::apiResource('company-relations', CompanyRelationController::class);
    // he route api/companies/1/subcompanies could not be found."
    // Route::get('/companies/{company}/subcompanies', [SubcompanyController::class, 'indexList'])->middleware('auth:sanctum');
    Route::apiResource('/companies/{company}/subcompanies', SubcompanyController::class);

    // "The route api/reports/monthly-lab-income could not be found."
    Route::get('/reports/monthly-lab-income', [ReportController::class, 'monthlyLabIncome']);
    Route::get('/reports/department-revenue-expenses', [ReportController::class, 'departmentRevenueExpenses']);
    Route::get('/reports/department-revenue-expenses/pdf', [ReportController::class, 'generateDepartmentRevenueExpensesPdf']);
    Route::get('/reports/monthly-shifts-summary', [ReportController::class, 'monthlyShiftsSummary']);
    // api/reports/clinic-report/1/financial-summary/pdf
    Route::get('/reports/doctor-shifts/{doctorShift}/financial-summary/pdf', [ReportController::class, 'clinicReport']);
    // The route api/reports/clinic-shift-summary/pdf could not be found.
    Route::get('/reports/clinic-shift-summary/pdf', [ReportController::class, 'allclinicsReportNew']);
    Route::get('/reports/clinic-shift/profit-loss/pdf', [ReportController::class, 'shiftProfitLossPdf']);
    Route::get('/reports/clinic-shift/revenue/pdf', [ReportController::class, 'shiftRevenuePdf']);
    Route::get('/reports/clinic-shift/expenses/pdf', [ReportController::class, 'shiftExpensesPdf']);
    Route::get('/reports/clinic-shift/insurance-stats/pdf', [ReportController::class, 'shiftInsuranceStatsPdf']);
    Route::get('/reports/clinic-shift/lab-stats/pdf', [ReportController::class, 'shiftLabStatsPdf']);
    Route::get('/reports/clinic-shift/discounts/pdf', [ReportController::class, 'shiftDiscountsPdf']);
    Route::get('/reports/clinic-shift/doctor-lab/pdf', [ReportController::class, 'shiftDoctorLabPdf']);
    // ...
    Route::get('/visits/{visit}/lab-thermal-receipt/pdf', [LabRequestController::class, 'generateLabThermalReceiptPdf']);
    Route::get('/reports/costs/pdf', [ReportController::class, 'generateCostsReportPdf']);
    Route::get('/reports/costs/excel', [ExcelController::class, 'exportCostsReportToExcel']);
    // Route for fetching costs for the list page (if not using a full apiResource for costs)
    Route::get('/costs-report-data', [CostController::class, 'index']); // Using CostController@index for data
    Route::get('/reports/costs-by-day', [CostController::class, 'costsByDay']); // Daily costs report
    Route::get('/reports/costs-by-day/pdf', [CostController::class, 'costsByDayPdf']); // Daily costs PDF
    Route::get('/reports/costs-by-day/excel', [CostController::class, 'costsByDayExcel']); // Daily costs Excel
    // Route::
    Route::get('/reports/lab-test-statistics', [ReportController::class, 'labTestStatistics']);
    Route::get('/reports/test-result-statistics', [ReportController::class, 'testResultStatistics']);
    Route::get('/reports/lab-general', [ReportController::class, 'labGeneral']);
    Route::get('/reports/lab-general/pdf', [ReportController::class, 'generateLabGeneralReportPdf']);

    /*
      |--------------------------------------------------------------------------
      | Service Costing Routes
      |--------------------------------------------------------------------------
      */

    // Deposits for a specific Requested Service
    Route::get('/requested-services/{requested_service}/deposits', [RequestedServiceDepositController::class, 'indexForRequestedService']); // list deposits for one service
    // POST to '/requested-services/{requested_service}/deposits' is already handled by RequestedServiceDepositController@store

    // Direct CRUD on the deposit records themselves by their own ID
    Route::put('/requested-service-deposits/{requestedServiceDeposit}', [RequestedServiceDepositController::class, 'update']);
    Route::delete('/requested-service-deposits/{requestedServiceDeposit}', [RequestedServiceDepositController::class, 'destroy']);

    // Jobs Management Routes
    Route::prefix('jobs-management')->group(function () {
        Route::get('/failed', [\App\Http\Controllers\Api\JobsManagementController::class, 'getFailedJobs']);
        Route::get('/pending', [\App\Http\Controllers\Api\JobsManagementController::class, 'getPendingJobs']);
        Route::get('/statistics', [\App\Http\Controllers\Api\JobsManagementController::class, 'getStatistics']);
        Route::get('/queues', [\App\Http\Controllers\Api\JobsManagementController::class, 'getQueues']);
        Route::post('/retry/{id}', [\App\Http\Controllers\Api\JobsManagementController::class, 'retryJob']);
        Route::post('/retry-all', [\App\Http\Controllers\Api\JobsManagementController::class, 'retryAllJobs']);
        // Failed jobs deletion
        Route::delete('/failed/{id}', [\App\Http\Controllers\Api\JobsManagementController::class, 'deleteFailedJob']);
        Route::delete('/failed', [\App\Http\Controllers\Api\JobsManagementController::class, 'deleteAllFailedJobs']);
        Route::post('/failed/delete-by-queue', [\App\Http\Controllers\Api\JobsManagementController::class, 'deleteFailedJobsByQueue']);
        Route::post('/failed/delete-by-ids', [\App\Http\Controllers\Api\JobsManagementController::class, 'deleteFailedJobsByIds']);
        // Pending jobs deletion
        Route::delete('/pending/{id}', [\App\Http\Controllers\Api\JobsManagementController::class, 'deletePendingJob']);
        Route::delete('/pending', [\App\Http\Controllers\Api\JobsManagementController::class, 'deleteAllPendingJobs']);
        Route::post('/pending/delete-by-queue', [\App\Http\Controllers\Api\JobsManagementController::class, 'deletePendingJobsByQueue']);
        Route::post('/pending/delete-by-ids', [\App\Http\Controllers\Api\JobsManagementController::class, 'deletePendingJobsByIds']);
    });

    Route::post('companies/{targetCompany}/copy-contracts-from/{sourceCompany}', [CompanyServiceController::class, 'copyContractsFrom']); // NEW ROUTE
    Route::get('/excel/reclaim', [ExcelController::class, 'reclaim']);
    Route::get('/reports/monthly-service-deposits-income', [ReportController::class, 'monthlyServiceDepositsIncome']);
    /*
      |--------------------------------------------------------------------------
      | Patient Specific Actions (ensure these are within the auth:sanctum group)
      |--------------------------------------------------------------------------
      */
    // Existing search and store-from-history routes for patients
    Route::get('/patients/search-existing', [PatientController::class, 'searchExisting']);
    Route::post('/patients/{patient}/store-visit-from-history', [PatientController::class, 'storeVisitFromHistory']);

    // NEW: Route for patient visit history
    Route::get('/patients/{patient}/visit-history', [PatientController::class, 'visitHistory']);

    // NEW: Route for patient lab history by phone number
    Route::get('/patients/{patient}/lab-history', [PatientController::class, 'getLabHistory']);

    // NEW: Route for creating clinic visit from history
    Route::post('/doctor-visits/{doctorVisit}/create-clinic-visit-from-history', [PatientController::class, 'createClinicVisitFromHistory']);

    Route::apiResource('patients', PatientController::class); // This should already be there

    /*
      |--------------------------------------------------------------------------
      | Doctor Visit Specific Actions (ensure these are within the auth:sanctum group)
      |--------------------------------------------------------------------------
      */
    // Existing status update and apiResource for doctor visits
    Route::put('/doctor-visits/{doctorVisit}/status', [DoctorVisitController::class, 'updateStatus']);
    Route::apiResource('doctor-visits', DoctorVisitController::class);

    // NEW: Route for reassigning a doctor visit to a different shift
    Route::post('/doctor-visits/{doctorVisit}/reassign-shift', [DoctorVisitController::class, 'reassignToShift']);

    // NEW: Route for creating a new visit for a patient by copying their data to a new shift
    Route::post('/patients/{sourcePatient}/copy-to-new-visit', [DoctorVisitController::class, 'createCopiedVisitForNewShift']);
    Route::post('/labrequests/{labrequest}/set-default-results', [LabRequestController::class, 'setDefaultResults']);
    Route::post('/labrequests/{labrequest}/populate-cbc-from-sysmex', [LabRequestController::class, 'populateCbcResultsFromSysmex']);
    Route::post('/labrequests/{labrequest}/add-organism', [LabRequestController::class, 'addOrganism']);
    Route::get('/labrequests/{labrequest}/organisms', [LabRequestController::class, 'getOrganisms']);
    Route::patch('/requested-organisms/{organism}', [LabRequestController::class, 'updateOrganism']);
    Route::delete('/requested-organisms/{organism}', [LabRequestController::class, 'deleteOrganism']);
    Route::patch('/patients/{patient}/toggle-result-lock', [PatientController::class, 'toggleResultLock']);
    Route::patch('/patients/{patient}/authenticate-results', [PatientController::class, 'authenticateResults']);
    Route::get('/patients/{patient}/result-url', [PatientController::class, 'getResultUrl']);
    Route::post('/patients/{patient}/upload-to-firebase', [PatientController::class, 'uploadToFirebase']);
    Route::patch('/patients/{patient}/toggle-authentication', [PatientController::class, 'toggleAuthentication']);

    Route::get('/reports/monthly-service-deposits-income/pdf', [ReportController::class, 'exportMonthlyServiceDepositsIncomePdf']);
    Route::get('/reports/monthly-service-deposits-income/excel', [ExcelController::class, 'exportMonthlyServiceDepositsIncomeExcel']);
    Route::put('/doctor-shifts/{doctorShift}/update-proofing-flags', [DoctorShiftController::class, 'updateProofingFlags']);
    Route::put('/doctor-shifts/{doctorShift}/reopen', [DoctorShiftController::class, 'reopen']);
    Route::put('/doctor-shifts/{doctorShift}/mark-journal', [DoctorShiftController::class, 'markJournal']);

    Route::get('/analysis/summary', [AnalysisController::class, 'getAnalysisData']);

    Route::get('/reports/doctor-reclaims/pdf', [ReportController::class, 'generateDoctorReclaimsPdf']);
    Route::get('/reports/doctor-statistics', [ReportController::class, 'doctorStatisticsReport']);
    Route::get('/reports/doctor-statistics/pdf', [ReportController::class, 'exportDoctorStatisticsPdf']);
    Route::get('/reports/company-performance', [ReportController::class, 'companyPerformanceReport']);
    Route::get('/reports/company-performance/pdf', [ReportController::class, 'exportCompanyPerformancePdf']);
    Route::get('/reports/doctor-company-entitlement', [ReportController::class, 'doctorCompanyEntitlementReport']);
    Route::get('/reports/doctor-company-entitlement/pdf', [ReportController::class, 'exportDoctorCompanyEntitlementPdf']);
    // Companies PDF
    Route::get('/reports/companies/pdf', [CompanyReportController::class, 'exportAllCompaniesPdf']);
    Route::get('/reports/yearly-income-comparison', [ReportController::class, 'yearlyIncomeComparisonByMonth']);
    Route::get('/reports/yearly-patient-frequency', [ReportController::class, 'yearlyPatientFrequencyByMonth']);
    // Route::get('/reports/yearly-patient-frequency/pdf', [ReportController::class, 'exportYearlyPatientFrequencyPdf']); // For future PDF

    Route::post('/visits/{visit}/send-whatsapp-report', [ReportController::class, 'sendVisitReportViaWhatsApp']);
    Route::get('/search/patient-visits', [PatientController::class, 'searchPatientVisitsForAutocomplete']);
    Route::post('/patients/{doctorVisit}/create-lab-visit', [PatientController::class, 'createLabVisitForExistingPatient']);

    Route::post('/patients/store-from-lab', [PatientController::class, 'storeFromLab']);
    Route::post('/patients/save-from-online-lab', [Lab2LabController::class, 'saveFromOnlineLab']);

    Route::get('/visits/{doctorvisit}/lab-barcode/pdf', [ReportController::class, 'printBarcodeWithViewer']);
    // Devices
    Route::get('/devices-list', [DeviceController::class, 'indexList']);
    Route::post('/devices', [DeviceController::class, 'store']);
    Route::put('/devices/{device}', [DeviceController::class, 'update']);
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy']);
    // NEW route for lab reception queue
    Route::get('/lab/reception-queue', [LabRequestController::class, 'getNewlyRegisteredLabPendingQueue']);
    // Device Specific Normal Ranges for Child Tests
    Route::get('/child-tests/{child_test}/devices/{device}/normal-range', [DeviceChildTestNormalRangeController::class, 'getNormalRange']);
    Route::post('/child-tests/{child_test}/devices/{device}/normal-range', [DeviceChildTestNormalRangeController::class, 'storeOrUpdateNormalRange']);
    Route::get('/child-tests/{child_test}/device-normal-ranges', [DeviceChildTestNormalRangeController::class, 'listForChildTest']);
    Route::get('/visits/{visit}/lab-thermal-receipt/pdf', [LabRequestController::class, 'generateLabThermalReceiptPdf']);
    Route::get('/visits/{visit}/lab-invoice/pdf', [ReportController::class, 'generateLabInvoicePdf']);
    Route::get('/visits/{visit}/lab-sample-labels/pdf', [ReportController::class, 'generateLabSampleLabelPdf']);
    Route::post('/visits/{doctorvisit}/print-barcode', [PatientController::class, 'printBarcode']); // For Zebra printer barcode printing
    Route::get('/visits/{doctorvisit}/lab-report/pdf', [ReportController::class, 'result']); // For "View Report Preview"
    Route::post('/visits/{doctorvisit}/lab-report/mark-printed', [ReportController::class, 'markReportPrinted']); // Mark report as printed
    Route::get('service-groups-list', [ServiceGroupController::class, 'indexList']); // For dropdowns
    Route::apiResource('service-groups', ServiceGroupController::class);
    Route::prefix('sample-collection')->group(function () {
        Route::get('/queue', [SampleCollectionController::class, 'getQueue']);
        Route::patch('/labrequests/{labrequest}/mark-collected', [SampleCollectionController::class, 'markSampleCollected']);
        Route::post('/visits/{visit}/mark-all-collected', [SampleCollectionController::class, 'markAllSamplesCollectedForVisit']);
        Route::patch('/labrequests/{labrequest}/generate-sample-id', [SampleCollectionController::class, 'generateSampleIdForRequest']);
        Route::post('/visits/{visit}/mark-patient-collected', [SampleCollectionController::class, 'markPatientSampleCollectedForVisit']);
    });
    Route::get('specialists-list', [SpecialistController::class, 'indexList']);
    Route::apiResource('specialists', SpecialistController::class);

    Route::get('/reports/services-list/excel', [ExcelController::class, 'exportServicesListToExcel']);
    // NEW route for the PDF services list export
    Route::get('/reports/services-list/pdf', [ReportController::class, 'exportServicesListToPdf']);
    Route::post('/services/activate-all', [ServiceController::class, 'activateAll']);
    Route::get('/user/current-shift-lab-income-summary', [UserController::class, 'getCurrentUserLabIncomeSummary']);
    Route::get('/cash-denominations', [CashDenominationController::class, 'getDenominationsForShift']);
    Route::post('/cash-denominations', [CashDenominationController::class, 'saveDenominationCounts']);

    /*
      |--------------------------------------------------------------------------
      | HL7 Messages Routes
      |--------------------------------------------------------------------------
      */
    Route::get('/hl7-messages', [HL7MessageController::class, 'index']);
    Route::get('/hl7-messages/{id}', [HL7MessageController::class, 'show']);
    Route::delete('/hl7-messages/{id}', [HL7MessageController::class, 'destroy']);
    Route::get('/hl7-messages/recent', [HL7MessageController::class, 'recent']);
    Route::get('/hl7-messages/devices', [HL7MessageController::class, 'devices']);
    Route::get('/hl7-messages/statistics', [HL7MessageController::class, 'statistics']);

    // HL7 Message Insert Routes
    Route::post('/hl7-messages/insert', [HL7MessageInsertController::class, 'store']);
    Route::post('/hl7-messages/insert-batch', [HL7MessageInsertController::class, 'storeBatch']);

    /*
      |--------------------------------------------------------------------------
      | WhatsApp Cloud API Routes
      |--------------------------------------------------------------------------
      */
    Route::prefix('whatsapp-cloud')->group(function () {
        Route::post('/send-text', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendTextMessage']);
        Route::post('/send-template', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendTemplateMessage']);
        Route::post('/send-document', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendDocument']);
        Route::post('/send-image', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendImage']);
        Route::post('/send-audio', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendAudio']);
        Route::post('/send-video', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendVideo']);
        Route::post('/send-location', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'sendLocation']);
        Route::get('/phone-numbers', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'getPhoneNumbers']);
        Route::get('/templates', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'getTemplates']);
        Route::get('/configured', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'isConfigured']);
    });
});

// Image proxy for cross-origin images -> base64
Route::get('/image-proxy/base64', [ImageProxyController::class, 'fetchBase64']);

// Add missing routes for LabRequestsColumn functionality
Route::patch('/labrequests/{labrequest}/discount', [LabRequestController::class, 'updateDiscount'])->middleware('auth:sanctum');
Route::post('/doctor-visits/{visit}/pay-all-lab-requests', [LabRequestController::class, 'payAllLabRequests'])->middleware('auth:sanctum');
Route::post('/lab-requests/{labrequest}/cancel-payment', [LabRequestController::class, 'cancelPayment'])->middleware('auth:sanctum');
Route::patch('/labrequests/{labrequest}/toggle-bankak', [LabRequestController::class, 'toggleBankak'])->middleware('auth:sanctum');
Route::patch('/doctor-visits/{visit}/update-all-lab-requests-bankak', [LabRequestController::class, 'updateAllLabRequestsBankak'])->middleware('auth:sanctum');
Route::get('/lab-requests/visit/{visit}/thermal-receipt-pdf', [LabRequestController::class, 'generateLabThermalReceiptPdf']);
// Signed-URL route — no auth token needed, link is embedded inside the clinic shift PDF
Route::get('/reports/doctor-shifts/{doctorShift}/doctor-credit-breakdown/pdf', [ReportController::class, 'doctorCreditBreakdownPdf'])->name('reports.doctor-credit-breakdown');
Route::get('/visits/{visit}/thermal-receipt/pdf', [ReportController::class, 'generateThermalServiceReceipt']);
Route::get('/visits/{visit}/clinic-invoice/pdf', [ReportController::class, 'generateClinicInvoicePdf']);
Route::get('/visits/{visit}/requested-services/{requestedService}/thermal-receipt/pdf', [ReportController::class, 'generateSingleServiceThermalReceipt']);
Route::post('/reports/cash-reconciliation/pdf', [ReportController::class, 'generateCashReconciliationPdf'])->middleware('auth:sanctum');

// Firestore update endpoints
Route::post('/firestore/update-document', [App\Http\Controllers\Api\FirestoreController::class, 'updateFirestoreDocument'])->middleware('auth:sanctum');
Route::post('/firestore/update-patient-pdf', [App\Http\Controllers\Api\FirestoreController::class, 'updatePatientPdf']);

// WhatsApp Cloud API Webhook endpoints (no CSRF protection needed)
Route::get('/whatsapp-cloud/webhook', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'verifyWebhook']);
Route::post('/whatsapp-cloud/webhook', [\App\Http\Controllers\Api\WhatsAppCloudApiController::class, 'webhook']);

Route::post('populatePatientChemistryData/{doctorvisit}', [PatientController::class, 'populatePatientChemistryData']);
Route::post('populatePatientHormoneData/{doctorvisit}', [PatientController::class, 'populatePatientHormoneData']);

Route::post('/sendWhatsappDirectPdfReport', [PatientController::class, 'sendWhatsappDirectPdfReport']);
Route::post('/sendWhatsappDirectWithoutUpload', [PatientController::class, 'sendWhatsappDirectWithoutUpload']);
