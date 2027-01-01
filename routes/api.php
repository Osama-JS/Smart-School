<?php

use App\Http\Controllers\Api\AttendanceApiController;
use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\MobileFeaturesController;
use App\Http\Controllers\Api\MobileNotificationApprovalController;
use App\Http\Controllers\Api\V1\BranchManagerController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\ClassAttendanceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Attendance Geolocation System
|--------------------------------------------------------------------------
*/

// Public route to test API is working
Route::get('/ping', fn() => response()->json(['status' => 'ok', 'message' => 'Smart School API']));

// Meta WhatsApp Cloud API Webhook (public, secured via verify_token + X-Hub-Signature-256)
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');

// Users & Branch Managers API (wrapped in web middleware to access session, named with api. prefix to prevent conflicts)
Route::middleware('web')->name('api.')->group(function () {
    // Branch Managers API
    Route::get('/branch-managers', [BranchManagerController::class, 'index'])->name('branch-managers');

    // Users API (granular user permissions with 'إدارة المستخدمين' umbrella)
    Route::middleware('permission:إدارة المستخدمين|عرض المستخدمين')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    });
    Route::middleware('permission:إدارة المستخدمين|إضافة مستخدم')->group(function () {
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
    });
    Route::middleware('permission:إدارة المستخدمين|تعديل مستخدم')->group(function () {
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update'])->name('users.update');
    });
    Route::middleware('permission:إدارة المستخدمين|حذف مستخدم')->group(function () {
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});

// Mobile App Authentication API
Route::prefix('mobile')->group(function () {
    Route::post('/login', [MobileAuthController::class, 'login']);
    
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [MobileAuthController::class, 'logout']);
        Route::post('/change-password', [MobileAuthController::class, 'changePassword']);
        Route::get('/profile', [MobileAuthController::class, 'getProfile']);
        Route::get('/linked-accounts', [MobileAuthController::class, 'getLinkedAccounts']);
        Route::post('/switch-account/{user}', [MobileAuthController::class, 'switchAccount']);
        Route::post('/user/device-token', [\App\Http\Controllers\NotificationController::class, 'saveFcmToken']);

        // Mobile Notification Approvals & Campaigns
        Route::prefix('notifications/approvals')
            ->middleware('permission:اعتماد الإشعارات|الاعتماد النهائي للإشعارات')
            ->group(function () {
                Route::get('/', [MobileNotificationApprovalController::class, 'index']);
                Route::get('/count', [MobileNotificationApprovalController::class, 'pendingCount']);
                Route::post('/bulk-approve', [MobileNotificationApprovalController::class, 'bulkApprove']);
                Route::get('/{step}', [MobileNotificationApprovalController::class, 'show']);
                Route::post('/{step}/approve', [MobileNotificationApprovalController::class, 'approve']);
                Route::post('/{step}/reject', [MobileNotificationApprovalController::class, 'reject']);
                Route::post('/{step}/return', [MobileNotificationApprovalController::class, 'returnForEdit']);
            });

        Route::prefix('notifications/campaigns')
            ->middleware('permission:إنشاء إشعار|إرسال إشعار مباشر|عرض الإشعارات المرسلة')
            ->group(function () {
                Route::get('/', [MobileNotificationApprovalController::class, 'myCampaigns']);
                Route::post('/preview', [MobileNotificationApprovalController::class, 'previewCampaign']);
                Route::post('/', [MobileNotificationApprovalController::class, 'storeCampaign']);
            });
    });
});

// Attendance API (Protected by Sanctum)
Route::middleware('auth:sanctum')->prefix('attendance')->group(function () {
    Route::get('/today-shifts', [AttendanceApiController::class, 'getTodayShifts']);
    Route::post('/check-in',  [AttendanceApiController::class, 'checkIn']);
    Route::post('/check-out', [AttendanceApiController::class, 'checkOut']);
    Route::get('/report/{employeeId}', [AttendanceApiController::class, 'employeeReport'])->name('api.attendance.employee-report');
});

// Mobile Features API
Route::middleware('auth:sanctum')->prefix('mobile/features')->group(function () {
    // Shared: News & Announcements
    Route::get('/news', [\App\Http\Controllers\Api\MobileNewsController::class, 'index']);
    Route::get('/news/{id}', [\App\Http\Controllers\Api\MobileNewsController::class, 'show']);
    Route::post('/news/{id}/like', [\App\Http\Controllers\Api\MobileNewsController::class, 'toggleLike']);
    Route::post('/news/{id}/comment', [\App\Http\Controllers\Api\MobileNewsController::class, 'addComment']);
    Route::delete('/news/{id}/comment/{commentId}', [\App\Http\Controllers\Api\MobileNewsController::class, 'deleteComment']);

    // Shared: Quick Tasks (To-Do List)
    Route::get('/quick-tasks', [\App\Http\Controllers\Api\MobileQuickTaskController::class, 'index']);
    Route::post('/quick-tasks', [\App\Http\Controllers\Api\MobileQuickTaskController::class, 'store']);
    Route::patch('/quick-tasks/{id}/toggle', [\App\Http\Controllers\Api\MobileQuickTaskController::class, 'toggle']);
    Route::delete('/quick-tasks/{id}', [\App\Http\Controllers\Api\MobileQuickTaskController::class, 'destroy']);


    // Teacher
    Route::get('/timetable', [MobileFeaturesController::class, 'getTimetable']);
    Route::get('/preparations', [MobileFeaturesController::class, 'getPreparations']);
    Route::get('/preparations/form-data', [MobileFeaturesController::class, 'getPreparationFormData']);
    Route::post('/preparations', [MobileFeaturesController::class, 'storePreparation']);
    Route::put('/preparations/{lessonPreparation}', [MobileFeaturesController::class, 'updatePreparation']);
    Route::post('/preparations/{lessonPreparation}/update', [MobileFeaturesController::class, 'updatePreparation']);
    Route::delete('/preparations/{lessonPreparation}', [MobileFeaturesController::class, 'deletePreparation']);
    
    // Teacher Class Attendance
    Route::get('/class-attendance/form-data', [ClassAttendanceController::class, 'getFormData']);
    Route::get('/class-attendance/students', [ClassAttendanceController::class, 'getStudents']);
    Route::post('/class-attendance', [ClassAttendanceController::class, 'store']);
    Route::get('/teacher/class-attendances/today', [ClassAttendanceController::class, 'getTeacherTodaySchedule']);
    Route::post('/teacher/class-attendances/get-students', [ClassAttendanceController::class, 'getStudents']);
    Route::post('/teacher/class-attendances/save', [ClassAttendanceController::class, 'store']);

    // Academic Daily Student Attendance (matching academic/attendances)
    Route::get('/academic/attendances', [MobileFeaturesController::class, 'getDailyAttendancesList']);
    Route::get('/academic/attendances/form-data', [MobileFeaturesController::class, 'getDailyAttendanceFormData']);
    Route::get('/academic/attendances/students', [MobileFeaturesController::class, 'getDailyAttendanceStudents']);
    Route::post('/academic/attendances/save', [MobileFeaturesController::class, 'saveDailyAttendance']);

    // HR / Employee Requests
    Route::get('/requests', [MobileFeaturesController::class, 'getEmployeeRequests']);
    Route::post('/requests', [MobileFeaturesController::class, 'storeEmployeeRequest']);

    // Attendance Review (Admin)
    Route::get('/attendance-review', [MobileFeaturesController::class, 'getAttendanceReview']);

    // Classroom Visits
    Route::get('/classroom-visits/my', [MobileFeaturesController::class, 'getMyClassroomVisits']);
    Route::get('/classroom-visits', [MobileFeaturesController::class, 'getManageClassroomVisits']);
    Route::post('/classroom-visits', [MobileFeaturesController::class, 'storeClassroomVisit']);

    // Employee Violations / Infractions
    Route::get('/infractions', [MobileFeaturesController::class, 'getInfractions']);
    Route::post('/infractions/{id}/sign', [MobileFeaturesController::class, 'signInfraction']);

    // Employee Achievements
    Route::get('/achievements', [MobileFeaturesController::class, 'getAchievements']);
    Route::post('/achievements/{id}/sign', [MobileFeaturesController::class, 'signAchievement']);

    // Student App Routes
    Route::get('/student/grades', [\App\Http\Controllers\Api\StudentAppController::class, 'getMonthlyGrades']);
    Route::get('/student/semester-results', [\App\Http\Controllers\Api\StudentAppController::class, 'getSemesterResults']);
    Route::get('/student/attendance', [\App\Http\Controllers\Api\StudentAppController::class, 'getAttendance']);
    Route::get('/student/timetable', [\App\Http\Controllers\Api\StudentAppController::class, 'getTimetable']);
    Route::get('/student/exam-schedules', [\App\Http\Controllers\Api\StudentAppController::class, 'getExamSchedules']);
    Route::get('/student/homework', [\App\Http\Controllers\Api\StudentAppController::class, 'getHomework']);
    Route::get('/student/library', [\App\Http\Controllers\Api\StudentAppController::class, 'getLibraryItems']);
    Route::get('/student/discipline', [\App\Http\Controllers\Api\StudentAppController::class, 'getDiscipline']);
    Route::post('/student/pledges/{pledge}/sign', [\App\Http\Controllers\Api\StudentAppController::class, 'signPledge']);
    Route::get('/student/achievements', [\App\Http\Controllers\Api\StudentAppController::class, 'getAchievements']);
    // Parent App Routes
    Route::get('/parent/children', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildren']);
    Route::get('/parent/children/{student_id}/grades', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildGrades']);
    Route::get('/parent/children/{student_id}/semester-results', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildSemesterResults']);
    Route::get('/parent/children/{student_id}/attendance', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildAttendance']);
    Route::get('/parent/children/{student_id}/timetable', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildTimetable']);
    Route::get('/parent/children/{student_id}/exam-schedules', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildExamSchedules']);
    Route::get('/parent/children/{student_id}/homework', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildHomework']);
    Route::get('/parent/children/{student_id}/medical-record', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildMedicalRecord']);
    Route::put('/parent/children/{student_id}/medical-record', [\App\Http\Controllers\Api\ParentAppController::class, 'updateChildMedicalRecord']);
    Route::get('/parent/children/{student_id}/clinic-visits', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildClinicVisits']);
    Route::get('/parent/children/{student_id}/discipline', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildDiscipline']);
    Route::post('/parent/children/{student_id}/pledges/{pledge}/sign', [\App\Http\Controllers\Api\ParentAppController::class, 'signChildPledge']);
    Route::get('/parent/children/{student_id}/achievements', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildAchievements']);
    Route::get('/parent/children/{student_id}/summons', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildSummons']);
    Route::get('/parent/children/{student_id}/visits', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildVisits']);
    Route::get('/parent/children/{student_id}/library', [\App\Http\Controllers\Api\ParentAppController::class, 'getChildLibraryItems']);
    Route::get('/parent/library', [\App\Http\Controllers\Api\ParentAppController::class, 'getGeneralLibraryItems']);
    // Notifications (reusing NotificationController JSON responses)
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
    Route::get('/notifications/all', [\App\Http\Controllers\NotificationController::class, 'myNotifications']);
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);
    Route::post('/user/device-token', [\App\Http\Controllers\NotificationController::class, 'saveFcmToken']);
    Route::post('/notifications/fcm-token', [\App\Http\Controllers\NotificationController::class, 'saveFcmToken']);

    // My Reports
    Route::get('/my-reports/templates', [MobileFeaturesController::class, 'getMyReportTemplates']);
    Route::get('/my-reports/templates/{id}', [MobileFeaturesController::class, 'getReportTemplateDetails']);
    Route::post('/my-reports/submit/{id}', [MobileFeaturesController::class, 'submitReport']);
    Route::get('/my-reports', [MobileFeaturesController::class, 'getMyReports']);
    Route::get('/my-reports/reports', [MobileFeaturesController::class, 'getMyReports']);

    // Admin / Manager Employee Reports Management
    Route::get('/admin-reports', [MobileFeaturesController::class, 'getAdminReports']);
    Route::get('/admin-reports/{report}', [MobileFeaturesController::class, 'getAdminReportDetails']);
    Route::post('/admin-reports/{report}/review', [MobileFeaturesController::class, 'reviewAdminReport']);
    Route::delete('/admin-reports/{report}', [MobileFeaturesController::class, 'deleteAdminReport']);

    // Teacher Study Plans
    Route::get('/study-plans', [MobileFeaturesController::class, 'getStudyPlans']);
    Route::get('/study-plans/{studyPlan}', [MobileFeaturesController::class, 'getStudyPlanDetails']);
    Route::post('/study-plans/{studyPlan}/comments', [MobileFeaturesController::class, 'storeStudyPlanComment']);

    // Teacher Monthly Grades Entry
    Route::get('/teacher/monthly-grades/form-data', [MobileFeaturesController::class, 'getMonthlyGradesFormData']);
    Route::get('/teacher/monthly-grades/students', [MobileFeaturesController::class, 'getMonthlyGradesStudents']);
    Route::post('/teacher/monthly-grades', [MobileFeaturesController::class, 'storeMonthlyGrades']);
    Route::post('/teacher/monthly-grades/weekly', [MobileFeaturesController::class, 'saveWeeklyMonthlyGrades']);
    Route::post('/teacher/monthly-grades/submit', [MobileFeaturesController::class, 'submitFinalMonthlyGrades']);

    // Teacher Exam Invigilation Schedules
    Route::get('/teacher/my-exam-schedules', [MobileFeaturesController::class, 'getTeacherExamSchedules']);

    // Teacher Class Coverages / Substitutes
    Route::get('/teacher/my-coverages', [MobileFeaturesController::class, 'getTeacherCoverages']);

    // Classroom Visits Management (Supervisor & Academic)
    Route::get('/classroom-visits', [MobileFeaturesController::class, 'getClassroomVisits']);
    Route::get('/classroom-visits/form-data', [MobileFeaturesController::class, 'getClassroomVisitsFormData']);
    Route::post('/classroom-visits', [MobileFeaturesController::class, 'storeClassroomVisit']);
    Route::put('/classroom-visits/{classroomVisit}', [MobileFeaturesController::class, 'updateClassroomVisit']);
    Route::post('/classroom-visits/{classroomVisit}/update', [MobileFeaturesController::class, 'updateClassroomVisit']);
    Route::delete('/classroom-visits/{classroomVisit}', [MobileFeaturesController::class, 'destroyClassroomVisit']);
    Route::post('/classroom-visits/{classroomVisit}/delete', [MobileFeaturesController::class, 'destroyClassroomVisit']);
    Route::post('/classroom-visits/{classroomVisit}/approve', [MobileFeaturesController::class, 'approveClassroomVisit']);

    // Teacher's Classroom Visits (My Visits)
    Route::get('/classroom-visits/my', [MobileFeaturesController::class, 'getMyClassroomVisits']);
    Route::post('/classroom-visits/{classroomVisit}/teacher-sign', [MobileFeaturesController::class, 'signClassroomVisit']);

    // Teacher Digital Library
    Route::get('/teacher/library', [MobileFeaturesController::class, 'getTeacherLibraryItems']);
    Route::post('/teacher/library', [MobileFeaturesController::class, 'storeLibraryItem']);
    Route::post('/teacher/library/{id}/bookmark', [MobileFeaturesController::class, 'toggleLibraryBookmark']);

    // Leave Balances (Employee)
    Route::get('/leave-balances', [MobileFeaturesController::class, 'getLeaveBalances']);

    // Digital Signing on Infractions & Achievements
    Route::post('/infractions/{id}/sign', [MobileFeaturesController::class, 'signInfraction']);
    Route::post('/achievements/{id}/sign', [MobileFeaturesController::class, 'signAchievement']);

    // Employee Appraisals & KPIs
    Route::get('/appraisals', [MobileFeaturesController::class, 'getAppraisals']);
    Route::get('/appraisals/{id}', [MobileFeaturesController::class, 'getAppraisalDetails']);
    Route::post('/appraisals/{id}/submit-self', [MobileFeaturesController::class, 'submitAppraisalSelf']);
    Route::post('/appraisals/{id}/submit-manager', [MobileFeaturesController::class, 'submitAppraisalManager']);
    Route::post('/appraisals/{id}/evaluators', [MobileFeaturesController::class, 'addAppraisalEvaluator']);
    Route::delete('/appraisals/{id}/evaluators/{evaluatorId}', [MobileFeaturesController::class, 'removeAppraisalEvaluator']);
    Route::post('/appraisals/{id}/return', [MobileFeaturesController::class, 'returnAppraisalFromMobile']);
    Route::post('/appraisals/{id}/approve-hr', [MobileFeaturesController::class, 'approveAppraisalHrFromMobile']);
    Route::post('/appraisals/{id}/scores/{score}/goals', [MobileFeaturesController::class, 'storeAppraisalGoal']);
    Route::post('/appraisals/{id}/goals/{goal}/progress', [MobileFeaturesController::class, 'updateAppraisalGoalProgress']);
    Route::put('/appraisals/{id}/goals/{goal}/progress', [MobileFeaturesController::class, 'updateAppraisalGoalProgress']);
    Route::delete('/appraisals/{id}/goals/{goal}', [MobileFeaturesController::class, 'destroyAppraisalGoal']);

    // Staff & Teacher Meetings
    Route::get('/meetings', [MobileFeaturesController::class, 'getMeetings']);
    Route::post('/meetings/{id}/attendance', [MobileFeaturesController::class, 'confirmMeetingAttendance']);
    Route::post('/meetings/{id}/complete', [MobileFeaturesController::class, 'completeMeetingFromMobile']);

    // Teacher Parent Interactions (Summons & Visits)
    Route::get('/teacher/parent-summons', [MobileFeaturesController::class, 'getTeacherParentSummons']);
    Route::post('/teacher/parent-summons', [MobileFeaturesController::class, 'storeTeacherParentSummon']);
    Route::get('/teacher/parent-visits/form-data', [MobileFeaturesController::class, 'getParentVisitsFormData']);
    Route::get('/teacher/parent-visits', [MobileFeaturesController::class, 'getTeacherParentVisits']);
    Route::post('/teacher/parent-visits', [MobileFeaturesController::class, 'storeTeacherParentVisit']);
    Route::put('/teacher/parent-visits/{id}', [MobileFeaturesController::class, 'updateTeacherParentVisit']);
    Route::post('/teacher/parent-visits/{id}/update', [MobileFeaturesController::class, 'updateTeacherParentVisit']);
    Route::delete('/teacher/parent-visits/{id}', [MobileFeaturesController::class, 'destroyTeacherParentVisit']);
    Route::post('/teacher/parent-visits/{id}/delete', [MobileFeaturesController::class, 'destroyTeacherParentVisit']);
    Route::post('/teacher/parent-visits/{id}/convert-achievement', [MobileFeaturesController::class, 'convertParentVisitToAchievement']);
    Route::post('/teacher/parent-visits/{id}/convert-violation', [MobileFeaturesController::class, 'convertParentVisitToViolation']);
    Route::get('/teacher/students-list', [MobileFeaturesController::class, 'getTeacherStudentsList']);

    // Teacher Follow-up Books
    Route::get('/teacher/followup-books', [MobileFeaturesController::class, 'getTeacherFollowupBooks']);
    Route::post('/teacher/followup-books', [MobileFeaturesController::class, 'storeTeacherFollowupBook']);

    // Academic Supervision & Operations (Preparations, Follow-up Books, Coverages, Master Timetable, Evaluations)
    Route::get('/academic/preparations', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getAcademicPreparations']);
    Route::post('/academic/preparations/{lessonPreparation}/review', [\App\Http\Controllers\Api\MobileAcademicController::class, 'reviewAcademicPreparation']);
    Route::get('/academic/followup-books', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getAcademicFollowupBooks']);
    Route::post('/academic/followup-books/{followupBook}/review', [\App\Http\Controllers\Api\MobileAcademicController::class, 'reviewAcademicFollowupBook']);
    Route::delete('/academic/followup-books/{followupBook}', [\App\Http\Controllers\Api\MobileAcademicController::class, 'destroyAcademicFollowupBook']);
    Route::get('/academic/coverages', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getAcademicCoverages']);
    Route::get('/academic/coverages/form-data', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getAcademicCoveragesFormData']);
    Route::post('/academic/coverages', [\App\Http\Controllers\Api\MobileAcademicController::class, 'storeAcademicCoverage']);
    Route::delete('/academic/coverages/{coverage}', [\App\Http\Controllers\Api\MobileAcademicController::class, 'destroyAcademicCoverage']);
    Route::get('/academic/master-timetable', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getMasterTimetable']);
    Route::get('/academic/evaluations/students/form-data', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getStudentEvaluationsFormData']);
    Route::get('/academic/evaluations/students', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getStudentEvaluations']);
    Route::post('/academic/evaluations/students', [\App\Http\Controllers\Api\MobileAcademicController::class, 'storeStudentEvaluations']);
    Route::get('/academic/evaluations/teachers/form-data', [\App\Http\Controllers\Api\MobileAcademicController::class, 'getTeacherEvaluationsFormData']);
    Route::post('/academic/evaluations/teachers', [\App\Http\Controllers\Api\MobileAcademicController::class, 'storeTeacherEvaluations']);

    // Leave Balances & Leave Consumption History
    Route::get('/leave-balances', [MobileFeaturesController::class, 'getMyLeaveBalances']);
    Route::get('/my-leave-balances', [MobileFeaturesController::class, 'getMyLeaveBalances']);

    // Student & Parent Finance API
    Route::get('/student/finance', [\App\Http\Controllers\Api\MobileFinanceController::class, 'studentFinance']);
    Route::get('/parent/finance/summary', [\App\Http\Controllers\Api\MobileFinanceController::class, 'parentSummary']);
    Route::get('/parent/children/{student_id}/finance', [\App\Http\Controllers\Api\MobileFinanceController::class, 'parentChildFinance']);
    Route::post('/parent/children/{student_id}/finance/bank-transfer', [\App\Http\Controllers\Api\MobileFinanceController::class, 'parentSubmitBankTransfer']);

    // Student Transportation API (access enforced inside controller for permission holders OR active transport_staff)
    Route::prefix('transport')
        ->group(function () {
            Route::get('/monitoring', [\App\Http\Controllers\Api\MobileTransportController::class, 'monitoring']);
            Route::get('/trips', [\App\Http\Controllers\Api\MobileTransportController::class, 'myTrips']);
            Route::get('/trips/{trip}', [\App\Http\Controllers\Api\MobileTransportController::class, 'showTrip']);
            Route::post('/trips/{trip}/start', [\App\Http\Controllers\Api\MobileTransportController::class, 'startTrip']);
            Route::post('/trips/{trip}/attendance', [\App\Http\Controllers\Api\MobileTransportController::class, 'recordAttendance']);
            Route::post('/trips/{trip}/scan-qr', [\App\Http\Controllers\Api\MobileTransportController::class, 'scanQr']);
            Route::post('/trips/{trip}/complete', [\App\Http\Controllers\Api\MobileTransportController::class, 'completeTrip']);
        });
    Route::get('/student/transport', [\App\Http\Controllers\Api\MobileTransportController::class, 'studentTransport']);
    Route::get('/parent/children/{student_id}/transport', [\App\Http\Controllers\Api\MobileTransportController::class, 'parentChildTransport']);

    // Unified Reports Center API (strictly permission-gated via ReportCenterPermissions)
    Route::prefix('reports-center')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'dashboard']);
        Route::get('/chart', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'chart']);
        Route::post('/reports/{reportKey}/preview', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'previewReport']);
        Route::post('/reports/{reportKey}/pdf', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'downloadReportPdf']);
        Route::post('/reports/{reportKey}/signed-url', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'signedUrl']);

        Route::get('/custom/meta', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'customMeta']);
        Route::post('/custom/generate', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'generateCustom']);
        Route::post('/custom/pdf', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'downloadCustomPdf']);
        Route::post('/templates', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'storeTemplate']);
        Route::delete('/templates/{template}', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'deleteTemplate']);

        Route::get('/design-settings', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'getDesignSettings']);
        Route::post('/design-settings', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'updateDesignSettings']);
    });
});

// Signed temporary PDF stream for mobile in-app WebView/download fallback
Route::get('/mobile/reports-center/signed-pdf/{reportKey}', [\App\Http\Controllers\Api\MobileReportCenterController::class, 'streamSignedPdf'])
    ->middleware('signed')
    ->name('mobile.reports.signed-pdf');

