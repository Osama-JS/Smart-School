<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ── Installation Routes ──
Route::get('/install', [\App\Http\Controllers\InstallController::class, 'index'])->name('install');
Route::post('/install/step', [\App\Http\Controllers\InstallController::class, 'runStep'])->name('install.step');

// ── Public Verification ──
Route::get('/verify/study-plan/{id}', [\App\Http\Controllers\StudyPlanVerificationController::class, 'show'])->name('verify.study-plan');
Route::get('/verify/finance/invoice/{invoiceId}', [\App\Http\Controllers\Finance\FinanceVerificationController::class, 'verifyInvoice'])->name('verify.finance.invoice');
Route::get('/verify/finance/receipt/{paymentId}', [\App\Http\Controllers\Finance\FinanceVerificationController::class, 'verifyReceipt'])->name('verify.finance.receipt');

// ── Signed Mobile Launch for Interactive Curricula (kaim_school WebView) ──
Route::get('/library/interactive/{libraryItem}/launch', [\App\Http\Controllers\Academic\InteractiveCurriculumController::class, 'launchSigned'])
    ->middleware('signed')
    ->name('library.interactive.signed_launch');

// ── API Documentation (Swagger UI) ──
Route::get('/docs/api', function () {
    return file_get_contents(public_path('docs/index.html'));
})->name('api.docs');

Route::get('/api/documentation', function () {
    return redirect('/docs/api');
});

// ── Public Legal & Store Compliance (Google Play & App Store) ──
Route::get('/privacy-policy', function () {
    return view('privacy-policy');
})->name('privacy.policy');

Route::get('/privacy', function () {
    return redirect()->route('privacy.policy');
});

Route::get('/account-deletion', function () {
    return redirect('/privacy-policy#account-deletion');
})->name('account.deletion');

Route::get('/privacy-policy-print', function () {
    return response()->file(public_path('privacy-policy-print.html'));
})->name('privacy.policy.print');

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ── Linked Accounts & Branch Switcher ──
    Route::get('/auth/linked-accounts', [\App\Http\Controllers\Auth\AccountSwitchController::class, 'getLinkedAccounts'])->name('auth.linked-accounts');
    Route::post('/auth/switch-account/{user}', [\App\Http\Controllers\Auth\AccountSwitchController::class, 'switchAccount'])->name('auth.switch-account');

    // ── System Logs ──
    Route::get('/admin/activity-logs', [\App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('admin.activity-logs.index');

    // ── News & Announcements ──
    Route::resource('/news', \App\Http\Controllers\NewsController::class)->except(['create', 'edit']);
    Route::post('/news/{news}/view', [\App\Http\Controllers\NewsController::class, 'recordView'])->name('news.view');
    Route::post('/news/{news}/like', [\App\Http\Controllers\NewsInteractionController::class, 'toggleLike'])->name('news.like');
    Route::post('/news/{news}/comment', [\App\Http\Controllers\NewsInteractionController::class, 'storeComment'])->name('news.comment.store');
    Route::delete('/news/comment/{comment}', [\App\Http\Controllers\NewsInteractionController::class, 'destroyComment'])->name('news.comment.destroy');

    // ── Notifications ──
    Route::prefix('notifications')->group(function () {
        Route::get('/my-notifications', [\App\Http\Controllers\NotificationController::class, 'myNotifications'])->name('notifications.my-notifications');
        Route::get('/', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
        Route::post('/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::post('/fcm-token', [\App\Http\Controllers\NotificationController::class, 'saveFcmToken'])->name('notifications.fcm-token');
    });

    Route::prefix('admin/notifications')->group(function () {
        Route::middleware('permission:إدارة إعدادات الإشعارات التلقائية')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Admin\NotificationSettingsController::class, 'index'])->name('admin.notifications.settings');
            Route::post('/settings', [\App\Http\Controllers\Admin\NotificationSettingsController::class, 'update'])->name('admin.notifications.settings.update');
        });

        Route::middleware('permission:إرسال إشعار مباشر')->group(function () {
            Route::get('/send', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'create'])->name('admin.notifications.send');
            Route::post('/send', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'store'])->name('admin.notifications.store');
        });

        Route::middleware('permission:إرسال إشعار مباشر|مراقبة الإشعارات الشاملة')->group(function () {
            Route::get('/users', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'getUsers'])->name('admin.notifications.users');
        });

        Route::middleware('permission:عرض الإشعارات المرسلة|إرسال إشعار مباشر|مراقبة الإشعارات الشاملة')->group(function () {
            Route::get('/logs', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'logs'])->name('admin.notifications.logs');
        });

        Route::middleware('permission:مراقبة الإشعارات الشاملة')->group(function () {
            Route::get('/global-monitor', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'globalMonitor'])->name('admin.notifications.global-monitor');
            Route::get('/search-users', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'searchUsers'])->name('admin.notifications.search-users');
            Route::get('/{notification}/read-details', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'readDetails'])->name('admin.notifications.read-details');
        });

        Route::middleware('permission:إعادة إرسال إشعار')->group(function () {
            Route::post('/{notification}/resend', [\App\Http\Controllers\Admin\NotificationSenderController::class, 'resendToUnread'])->name('admin.notifications.resend');
        });

        // ── الحملات وطلبات الإشعارات ──
        Route::middleware('permission:إنشاء إشعار|إرسال إشعار مباشر')->prefix('campaigns')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'index'])->name('admin.notifications.campaigns.index');
            Route::get('/create', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'create'])->name('admin.notifications.campaigns.create');
            Route::post('/', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'store'])->name('admin.notifications.campaigns.store');
            Route::post('/preview-audience', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'previewAudience'])->name('admin.notifications.campaigns.preview');
            Route::get('/selectable-users', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'selectableUsers'])->name('admin.notifications.campaigns.selectable-users');
            Route::get('/{campaign}/edit', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'edit'])->name('admin.notifications.campaigns.edit');
            Route::put('/{campaign}', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'update'])->name('admin.notifications.campaigns.update');
            Route::post('/{campaign}/submit', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'submit'])->name('admin.notifications.campaigns.submit');
            Route::post('/{campaign}/cancel', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'cancel'])->name('admin.notifications.campaigns.cancel');
        });

        Route::middleware('permission:سحب إشعار')->post('/campaigns/{campaign}/recall', [\App\Http\Controllers\Admin\NotificationCampaignController::class, 'recall'])
            ->name('admin.notifications.campaigns.recall');

        // ── صندوق الاعتمادات والتفويض ──
        Route::middleware('permission:اعتماد الإشعارات|الاعتماد النهائي للإشعارات')->prefix('approvals')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'index'])->name('admin.notifications.approvals.index');
            Route::post('/bulk-approve', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'bulkApprove'])->name('admin.notifications.approvals.bulk-approve');
            Route::post('/{step}/approve', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'approve'])->name('admin.notifications.approvals.approve');
            Route::post('/{step}/reject', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'reject'])->name('admin.notifications.approvals.reject');
            Route::post('/{step}/return', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'returnForEdit'])->name('admin.notifications.approvals.return');
            Route::post('/{step}/edit-content', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'editContent'])->name('admin.notifications.approvals.edit-content');
        });

        Route::middleware('permission:تفويض صلاحية الاعتماد')->prefix('approvals/delegations')->group(function () {
            Route::post('/', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'storeDelegation'])->name('admin.notifications.approvals.delegations.store');
            Route::post('/{delegation}/revoke', [\App\Http\Controllers\Admin\NotificationApprovalController::class, 'revokeDelegation'])->name('admin.notifications.approvals.delegations.revoke');
        });

        // ── سياسات المرسلين وقواعد الاعتماد والقوالب ──
        Route::middleware('permission:إدارة سياسات الاعتماد|إدارة قوالب الإشعارات')->get('/policies', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'index'])
            ->name('admin.notifications.policies.index');

        Route::middleware('permission:إدارة سياسات الاعتماد')->prefix('policies')->group(function () {
            Route::post('/sender/{role}', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'saveSenderPolicy'])->name('admin.notifications.policies.sender.save');
            Route::post('/rules', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'storeRule'])->name('admin.notifications.policies.rules.store');
            Route::put('/rules/{rule}', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'updateRule'])->name('admin.notifications.policies.rules.update');
            Route::post('/rules/{rule}/toggle', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'toggleRule'])->name('admin.notifications.policies.rules.toggle');
            Route::delete('/rules/{rule}', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'destroyRule'])->name('admin.notifications.policies.rules.destroy');
        });

        Route::middleware('permission:إدارة قوالب الإشعارات|إدارة سياسات الاعتماد')->prefix('policies/templates')->group(function () {
            Route::post('/', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'storeTemplate'])->name('admin.notifications.policies.templates.store');
            Route::put('/{template}', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'updateTemplate'])->name('admin.notifications.policies.templates.update');
            Route::delete('/{template}', [\App\Http\Controllers\Admin\NotificationPolicyController::class, 'destroyTemplate'])->name('admin.notifications.policies.templates.destroy');
        });
    });

    // ── Users ──
    Route::middleware('permission:إدارة المستخدمين|عرض المستخدمين')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
    });
    Route::middleware('permission:إدارة المستخدمين|إضافة مستخدم')->group(function () {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
    });
    Route::middleware('permission:إدارة المستخدمين|تعديل مستخدم')->group(function () {
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/quick-update', [UserController::class, 'quickUpdate'])->name('users.quick-update');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    });
    Route::middleware('permission:إدارة المستخدمين|حذف مستخدم')->group(function () {
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
    Route::middleware('permission:إدارة المستخدمين|تعديل مستخدم|حذف مستخدم')->group(function () {
        Route::post('/users/bulk', [UserController::class, 'bulk'])->name('users.bulk');
    });

    // ── Quick Tasks ──
    Route::post('/dashboard/quick-tasks', [\App\Http\Controllers\DashboardController::class, 'storeQuickTask'])->name('dashboard.quick-tasks.store');
    Route::patch('/dashboard/quick-tasks/{task}/toggle', [\App\Http\Controllers\DashboardController::class, 'toggleQuickTask'])->name('dashboard.quick-tasks.toggle');
    Route::delete('/dashboard/quick-tasks/{task}', [\App\Http\Controllers\DashboardController::class, 'destroyQuickTask'])->name('dashboard.quick-tasks.destroy');

    // ── User Engagement (Admin & System Admin) ──
    Route::middleware([\App\Http\Middleware\AdminEngagementAccess::class])->group(function () {
        Route::get('/admin/user-engagement', [\App\Http\Controllers\Admin\UserEngagementController::class, 'index'])->name('admin.engagement.index');
        Route::get('/admin/user-engagement/export', [\App\Http\Controllers\Admin\UserEngagementController::class, 'export'])->name('admin.engagement.export');
        Route::post('/admin/user-engagement/bulk-nudge', [\App\Http\Controllers\Admin\UserEngagementController::class, 'bulkNudge'])->name('admin.engagement.bulk-nudge');
        Route::get('/admin/user-engagement/{user}', [\App\Http\Controllers\Admin\UserEngagementController::class, 'show'])->name('admin.engagement.show');
        Route::post('/admin/user-engagement/{user}/nudge', [\App\Http\Controllers\Admin\UserEngagementController::class, 'nudge'])->name('admin.engagement.nudge');
    });

    // ── System Admin Only Routes ──
    Route::middleware([\App\Http\Middleware\SystemAdminOnly::class])->group(function () {
        // ── Permissions & Roles ──
        Route::get('/admin/permissions', [\App\Http\Controllers\Admin\PermissionController::class, 'index'])->name('admin.permissions');
        Route::post('/admin/roles', [\App\Http\Controllers\Admin\PermissionController::class, 'storeRole'])->name('admin.roles.store');
        Route::patch('/admin/roles/{role}', [\App\Http\Controllers\Admin\PermissionController::class, 'updateRole'])->name('admin.roles.update');
        Route::delete('/admin/roles/{role}', [\App\Http\Controllers\Admin\PermissionController::class, 'destroyRole'])->name('admin.roles.destroy');
        Route::post('/admin/roles/{role}/permissions', [\App\Http\Controllers\Admin\PermissionController::class, 'syncRolePermissions'])->name('admin.roles.permissions');
        Route::patch('/admin/permissions/{permission}/module', [\App\Http\Controllers\Admin\PermissionController::class, 'updateModule'])->name('admin.permissions.update-module');
        // Module management
        Route::post('/admin/permission-modules', [\App\Http\Controllers\Admin\PermissionController::class, 'storeModule'])->name('admin.permission-modules.store');
        Route::delete('/admin/permission-modules/{key}', [\App\Http\Controllers\Admin\PermissionController::class, 'destroyModule'])->name('admin.permission-modules.destroy');

        // ── Settings ──
        Route::get('/admin/settings', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('admin.settings');
        Route::post('/admin/settings', [\App\Http\Controllers\Admin\SettingsController::class, 'update'])->name('admin.settings.update');
        Route::post('/admin/settings/test-local-server', [\App\Http\Controllers\Admin\SettingsController::class, 'testLocalServerConnection'])->name('admin.settings.test-local-server');
        Route::post('/admin/settings/test-whatsapp', [\App\Http\Controllers\Admin\SettingsController::class, 'testWhatsAppConnection'])->name('admin.settings.test-whatsapp');
        Route::post('/admin/settings/test-sms', [\App\Http\Controllers\Admin\SettingsController::class, 'testSmsConnection'])->name('admin.settings.test-sms');

        // ── Backups ──
        Route::get('/admin/backups', [\App\Http\Controllers\Admin\BackupController::class, 'index'])->name('admin.backups');
        Route::post('/admin/backups', [\App\Http\Controllers\Admin\BackupController::class, 'store'])->name('admin.backups.store');
        Route::post('/admin/backups/settings', [\App\Http\Controllers\Admin\BackupController::class, 'updateSettings'])->name('admin.backups.settings');
        Route::post('/admin/backups/prune', [\App\Http\Controllers\Admin\BackupController::class, 'prune'])->name('admin.backups.prune');
        Route::post('/admin/backups/{filename}/restore', [\App\Http\Controllers\Admin\BackupController::class, 'restoreInternal'])->name('admin.backups.restore.internal');
        Route::post('/admin/backups/restore-external', [\App\Http\Controllers\Admin\BackupController::class, 'restoreExternal'])->name('admin.backups.restore.external');
        Route::get('/admin/backups/{filename}/download', [\App\Http\Controllers\Admin\BackupController::class, 'download'])->name('admin.backups.download');
        Route::delete('/admin/backups/{filename}', [\App\Http\Controllers\Admin\BackupController::class, 'destroy'])->name('admin.backups.destroy');
        Route::delete('/admin/backups', [\App\Http\Controllers\Admin\BackupController::class, 'destroyAll'])->name('admin.backups.destroy-all');

        // ── Activity Logs Retention & Pruning ──
        Route::post('/admin/activity-logs/settings', [\App\Http\Controllers\Admin\ActivityLogController::class, 'updateRetentionSettings'])->name('admin.activity-logs.settings');
        Route::post('/admin/activity-logs/prune', [\App\Http\Controllers\Admin\ActivityLogController::class, 'pruneNow'])->name('admin.activity-logs.prune');

        // ── Performance Reports ──
        Route::get('/admin/performance-reports', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'index'])->name('admin.performance.index');
        



        Route::delete('/admin/performance-reports/slow-queries', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'clearSlowQueries'])->name('admin.performance.clear-slow-queries');
        Route::post('/admin/performance-reports/retry-jobs', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'retryFailedJobs'])->name('admin.performance.retry-jobs');
        Route::delete('/admin/performance-reports/flush-jobs', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'flushFailedJobs'])->name('admin.performance.flush-jobs');
        Route::post('/admin/performance-reports/optimize', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'optimizeSystem'])->name('admin.performance.optimize');
        Route::post('/admin/performance-reports/archive', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'archiveRecords'])->name('admin.performance.archive');
        Route::get('/admin/performance-reports/archive/download/{filename}', [\App\Http\Controllers\Admin\PerformanceReportController::class, 'downloadArchive'])->name('admin.performance.archive.download');

        // ── Traffic Analytics ──
        Route::get('/admin/traffic-analytics', [\App\Http\Controllers\Admin\TrafficAnalyticsController::class, 'index'])->name('admin.traffic.index');
    });

    // ── Branches Management (System Admin & Board Chairman) ──
    Route::middleware([\App\Http\Middleware\BranchManagementAccess::class])->group(function () {
        Route::get('/hr/branches', [\App\Http\Controllers\HR\BranchController::class, 'index'])->name('hr.branches');
        Route::post('/hr/branches', [\App\Http\Controllers\HR\BranchController::class, 'store'])->name('hr.branches.store');
        Route::put('/hr/branches/{branch}', [\App\Http\Controllers\HR\BranchController::class, 'update'])->name('hr.branches.update');
        Route::delete('/hr/branches/{branch}', [\App\Http\Controllers\HR\BranchController::class, 'destroy'])->name('hr.branches.destroy');
        Route::post('/hr/branches/{branch}/assign-manager', [\App\Http\Controllers\HR\BranchController::class, 'assignManager'])->name('hr.branches.assign-manager');
        Route::post('/hr/branches/{branch}/store-manager', [\App\Http\Controllers\HR\BranchController::class, 'storeManager'])->name('hr.branches.store-manager');
        Route::put('/hr/branches/{branch}/update-manager-password', [\App\Http\Controllers\HR\BranchController::class, 'updateManagerPassword'])->name('hr.branches.update-manager-password');
    });

    // ── Board Chairman Executive Dashboard & Multi-Branch Control ──
    Route::prefix('executive')->name('executive.')->group(function () {
        // View routes (Chairman, Manage Executive, or View Executive)
        Route::middleware([\App\Http\Middleware\ChairmanOnly::class . ':view'])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Executive\ChairmanDashboardController::class, 'index'])->name('dashboard');
            Route::get('/branches/{branch}', [\App\Http\Controllers\Executive\ChairmanDashboardController::class, 'showBranch'])->name('branches.show');
            Route::get('/academic-comparison', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'academicComparison'])->name('academic-comparison');
        });

        // Export routes (Chairman, Manage Executive, or Export Executive Reports)
        Route::middleware([\App\Http\Middleware\ChairmanOnly::class . ':export'])->group(function () {
            Route::get('/report/pdf', [\App\Http\Controllers\Executive\ChairmanDashboardController::class, 'exportPdf'])->name('report.pdf');
            Route::get('/academic-comparison/pdf', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'exportAcademicComparisonPdf'])->name('academic-comparison.pdf');
        });

        // Manage routes (Chairman or Manage Executive)
        Route::middleware([\App\Http\Middleware\ChairmanOnly::class . ':manage'])->group(function () {
            Route::post('/switch-branch', [\App\Http\Controllers\Executive\ChairmanDashboardController::class, 'switchBranch'])
                ->middleware('throttle:30,1')
                ->name('switch-branch');

            // Unified Approvals Center
            Route::get('/approvals', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'approvals'])->name('approvals');
            Route::get('/approvals/{itemType}/{itemId}/details', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'approvalDetails'])
                ->whereNumber('itemId')
                ->name('approvals.details');
            Route::post('/approvals/decide', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'decideApproval'])
                ->middleware('throttle:60,1')
                ->name('approvals.decide');
            Route::post('/approvals/bulk-decide', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'bulkDecideApproval'])
                ->middleware('throttle:20,1')
                ->name('approvals.bulk-decide');

            // Official Chairman Circulars & Announcements
            Route::get('/announcements', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'announcements'])->name('announcements');
            Route::post('/announcements', [\App\Http\Controllers\Executive\ExecutivePagesController::class, 'storeAnnouncement'])
                ->middleware('throttle:10,1')
                ->name('announcements.store');
        });
    });

    // ── Academic Routes ──
    Route::middleware('permission:إدارة السنوات الدراسية')->group(function () {
        Route::get('/academic/years', [\App\Http\Controllers\Academic\AcademicYearController::class, 'index'])->name('academic.years');
        Route::post('/academic/years', [\App\Http\Controllers\Academic\AcademicYearController::class, 'store'])->name('academic.years.store');
        Route::put('/academic/years/{academicYear}', [\App\Http\Controllers\Academic\AcademicYearController::class, 'update'])->name('academic.years.update');
        Route::delete('/academic/years/{academicYear}', [\App\Http\Controllers\Academic\AcademicYearController::class, 'destroy'])->name('academic.years.destroy');
        Route::post('/academic/years/{academicYear}/toggle', [\App\Http\Controllers\Academic\AcademicYearController::class, 'toggleActive'])->name('academic.years.toggle');

        Route::post('/academic/years/{academicYear}/semesters', [\App\Http\Controllers\Academic\AcademicYearController::class, 'storeSemester'])->name('academic.semesters.store');
        Route::put('/academic/semesters/{semester}', [\App\Http\Controllers\Academic\AcademicYearController::class, 'updateSemester'])->name('academic.semesters.update');
        Route::delete('/academic/semesters/{semester}', [\App\Http\Controllers\Academic\AcademicYearController::class, 'destroySemester'])->name('academic.semesters.destroy');
        Route::post('/academic/semesters/{semester}/toggle', [\App\Http\Controllers\Academic\AcademicYearController::class, 'toggleSemesterActive'])->name('academic.semesters.toggle');
    });
        
    Route::middleware('permission:إدارة المراحل والصفوف')->group(function () {
        // Structure (Sections, Grades, Divisions)
        Route::get('/academic/structure', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'index'])->name('academic.structure');
        
        Route::post('/academic/sections', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'storeSection'])->name('academic.sections.store');
        Route::put('/academic/sections/{section}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'updateSection'])->name('academic.sections.update');
        Route::delete('/academic/sections/{section}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'destroySection'])->name('academic.sections.destroy');
        
        Route::post('/academic/grades', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'storeGrade'])->name('academic.grades.store');
        Route::put('/academic/grades/{grade}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'updateGrade'])->name('academic.grades.update');
        Route::delete('/academic/grades/{grade}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'destroyGrade'])->name('academic.grades.destroy');
        
        Route::post('/academic/divisions', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'storeDivision'])->name('academic.divisions.store');
        Route::put('/academic/divisions/{division}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'updateDivision'])->name('academic.divisions.update');
        Route::delete('/academic/divisions/{division}', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'destroyDivision'])->name('academic.divisions.destroy');
        Route::post('/academic/divisions/copy', [\App\Http\Controllers\Academic\AcademicStructureController::class, 'copyDivisions'])->name('academic.divisions.copy');
    });

    Route::middleware('permission:إدارة المواد الدراسية')->group(function () {
        // Subjects
        Route::get('/academic/subjects', [\App\Http\Controllers\Academic\SubjectController::class, 'index'])->name('academic.subjects.index');
        Route::post('/academic/subjects', [\App\Http\Controllers\Academic\SubjectController::class, 'store'])->name('academic.subjects.store');
        Route::put('/academic/subjects/{subject}', [\App\Http\Controllers\Academic\SubjectController::class, 'update'])->name('academic.subjects.update');
        Route::delete('/academic/subjects/{subject}', [\App\Http\Controllers\Academic\SubjectController::class, 'destroy'])->name('academic.subjects.destroy');
    });

    Route::middleware('permission:إدارة الجداول الدراسية')->group(function () {
        // Timetables & Periods
        Route::resource('/academic/periods', \App\Http\Controllers\Academic\DailyPeriodController::class)->names([
            'index'   => 'academic.periods',
            'store'   => 'academic.periods.store',
            'update'  => 'academic.periods.update',
            'destroy' => 'academic.periods.destroy',
        ])->except(['create', 'edit', 'show']);
        
        // Timetable Groups
        Route::post('/academic/timetable-groups', [\App\Http\Controllers\Academic\TimetableGroupController::class, 'store'])->name('academic.timetable-groups.store');
        Route::put('/academic/timetable-groups/{group}', [\App\Http\Controllers\Academic\TimetableGroupController::class, 'update'])->name('academic.timetable-groups.update');
        Route::delete('/academic/timetable-groups/{group}', [\App\Http\Controllers\Academic\TimetableGroupController::class, 'destroy'])->name('academic.timetable-groups.destroy');

        Route::get('/academic/timetable', [\App\Http\Controllers\Academic\TimetableController::class, 'index'])->name('academic.timetable');
        Route::post('/academic/timetable/assign', [\App\Http\Controllers\Academic\TimetableController::class, 'assign'])->name('academic.timetable.assign');
        Route::post('/academic/timetable/unassign', [\App\Http\Controllers\Academic\TimetableController::class, 'unassign'])->name('academic.timetable.unassign');
        Route::get('/academic/timetable/import/context', [\App\Http\Controllers\Academic\TimetableImportController::class, 'context'])->name('academic.timetable.import.context');
        Route::get('/academic/timetable/import/clone-source', [\App\Http\Controllers\Academic\TimetableImportController::class, 'cloneSource'])->name('academic.timetable.import.clone-source');
        Route::post('/academic/timetable/import/validate', [\App\Http\Controllers\Academic\TimetableImportController::class, 'validateImport'])->name('academic.timetable.import.validate');
        Route::post('/academic/timetable/import', [\App\Http\Controllers\Academic\TimetableImportController::class, 'import'])->name('academic.timetable.import');
        
        // Class Coverage (Absence & Substitution)
        Route::get('/academic/coverage', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'index'])->name('academic.coverage.index');
        Route::get('/academic/coverage/create', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'create'])->name('academic.coverage.create');
        Route::get('/academic/coverage/teacher-periods', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'getTeacherPeriods'])->name('academic.coverage.teacher-periods');
        Route::post('/academic/coverage', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'store'])->name('academic.coverage.store');
        Route::delete('/academic/coverage/{coverage}', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'destroy'])->name('academic.coverage.destroy');
        
        // Exam Schedules (management; index & print also accessible via Report Center exams permission)
        Route::resource('/academic/exam-schedules', \App\Http\Controllers\Academic\ExamScheduleController::class)->names([
            'store'   => 'academic.exam-schedules.store',
            'update'  => 'academic.exam-schedules.update',
            'show'    => 'academic.exam-schedules.show',
            'destroy' => 'academic.exam-schedules.destroy',
        ])->except(['create', 'edit', 'index']);
        Route::post('/academic/exam-schedules/{examSchedule}/items', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'updateItems'])->name('academic.exam-schedules.items.update');
        Route::post('/academic/exam-schedules/{examSchedule}/import', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'importItems'])->name('academic.exam-schedules.import');
        Route::post('/academic/exam-schedules/{examSchedule}/publish', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'publish'])->name('academic.exam-schedules.publish');
        Route::patch('/academic/exam-schedules/{examSchedule}/status', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'updateStatus'])->name('academic.exam-schedules.status');

        // Exam Halls Management (supports shared/mixed-grade halls)
        Route::resource('/academic/exam-halls', \App\Http\Controllers\Academic\ExamHallController::class)->names([
            'index'   => 'academic.exam-halls.index',
            'store'   => 'academic.exam-halls.store',
            'update'  => 'academic.exam-halls.update',
            'destroy' => 'academic.exam-halls.destroy',
        ])->except(['create', 'edit', 'show']);

        // Exam Seating & Seat Cards Printing
        Route::get('/academic/exam-schedules/{examSchedule}/seating', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'index'])->name('academic.exam-schedules.seating');
        Route::post('/academic/exam-schedules/{examSchedule}/seating/generate', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'generate'])->name('academic.exam-schedules.seating.generate');
        Route::post('/academic/exam-schedules/{examSchedule}/seating/copy-semester', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'copyFromSemester'])->name('academic.exam-schedules.seating.copy-semester');
        Route::patch('/academic/exam-schedules/{examSchedule}/seating/{assignment}', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'updateSeat'])->name('academic.exam-schedules.seating.update');
        Route::post('/academic/exam-schedules/{examSchedule}/seating/card-theme', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'saveCardTheme'])->name('academic.exam-schedules.seating.card-theme');
        Route::get('/academic/exam-schedules/{examSchedule}/print-seat-cards', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'printSeatCards'])->name('academic.exam-schedules.print-seat-cards');
        Route::get('/academic/exam-schedules/{examSchedule}/print-hall-roster', [\App\Http\Controllers\Academic\ExamSeatingController::class, 'printHallRoster'])->name('academic.exam-schedules.print-hall-roster');
    });

    // Timetable & Coverage Reports (also accessible via Report Center specialty permission)
    Route::middleware('permission:إدارة الجداول الدراسية|عرض الجداول الدراسية|عرض حصص الاحتياط|تقارير الجداول والاحتياط')->group(function () {
        Route::get('/academic/timetable-report', [\App\Http\Controllers\Academic\TimetableController::class, 'reportIndex'])->name('academic.timetable.report');
        Route::get('/academic/timetable-report/pdf', [\App\Http\Controllers\Academic\TimetableController::class, 'reportPdf'])->name('academic.timetable.report.pdf');
        Route::get('/academic/coverage-report', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'reportIndex'])->name('academic.coverage.report');
        Route::get('/academic/coverage-report/pdf', [\App\Http\Controllers\Academic\ClassCoverageController::class, 'reportPdf'])->name('academic.coverage.report.pdf');
    });

    // Exam Schedule Listing & Print (also accessible via Report Center exams permission)
    Route::middleware('permission:إدارة الجداول الدراسية|عرض جداول الاختبارات|تقارير الاختبارات والنتائج')->group(function () {
        Route::get('/academic/exam-schedules', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'index'])->name('academic.exam-schedules.index');
        Route::get('/academic/exam-schedules/{examSchedule}/print', [\App\Http\Controllers\Academic\ExamScheduleController::class, 'printSchedule'])->name('academic.exam-schedules.print');
    });

    Route::middleware('permission:إدارة الزيارات الصفية|تقارير الإشراف الأكاديمي')->group(function () {
        Route::get('/hr/reports/classroom-visits', [\App\Http\Controllers\Academic\ClassroomVisitReportController::class, 'report'])->name('hr.reports.classroom-visits');
        Route::get('/hr/reports/classroom-visits/pdf', [\App\Http\Controllers\Academic\ClassroomVisitReportController::class, 'downloadPdf'])->name('hr.reports.classroom-visits.pdf');
    });

    Route::middleware('permission:إدارة الزيارات الصفية|عرض الزيارات الصفية|تقارير الإشراف الأكاديمي')->group(function () {
        Route::get('/academic/classroom-visits/export-pdf', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'exportPdf'])->name('academic.classroom-visits.export-pdf');
        Route::get('/academic/classroom-visits/{classroomVisit}/pdf', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'exportSinglePdf'])->name('academic.classroom-visits.single-pdf');
        Route::get('/academic/classroom-visits', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'index'])->name('academic.classroom-visits');
    });

    Route::middleware('permission:إدارة الزيارات الصفية')->group(function () {
        Route::resource('/academic/classroom-visits', \App\Http\Controllers\Academic\ClassroomVisitController::class)->names([
            'store'   => 'academic.classroom-visits.store',
            'update'  => 'academic.classroom-visits.update',
            'destroy' => 'academic.classroom-visits.destroy',
        ])->except(['create', 'edit', 'show', 'index']);
        
        Route::post('/academic/classroom-visits/{classroomVisit}/approve', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'approve'])->name('academic.classroom-visits.approve');
        Route::post('/academic/classroom-visits/{classroomVisit}/teacher-sign', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'teacherSign'])->name('academic.classroom-visits.teacher-sign');
        Route::post('/academic/classroom-visits/{classroomVisit}/visiting-teacher-sign', [\App\Http\Controllers\Academic\ClassroomVisitController::class, 'visitingTeacherSign'])->name('academic.classroom-visits.visiting-teacher-sign');
    });

    Route::middleware('permission:عرض دفاتر التحضير')->group(function () {
        Route::resource('/academic/lesson-preparations', \App\Http\Controllers\Academic\LessonPreparationController::class)->names([
            'index'   => 'academic.lesson-preparations',
            'destroy' => 'academic.lesson-preparations.destroy',
        ])->only(['index', 'destroy']);
        Route::post('/academic/lesson-preparations/{lessonPreparation}/review', [\App\Http\Controllers\Academic\LessonPreparationController::class, 'review'])->name('academic.lesson-preparations.review');
    });

    Route::middleware('permission:إدارة الخطط الدراسية|عرض الخطط الدراسية|تقارير الإشراف الأكاديمي')->group(function () {
        Route::get('/hr/reports/study-plans', [\App\Http\Controllers\Academic\StudyPlanReportController::class, 'report'])->name('hr.reports.study-plans');
        Route::get('/hr/reports/study-plans/pdf', [\App\Http\Controllers\Academic\StudyPlanReportController::class, 'downloadPdf'])->name('hr.reports.study-plans.pdf');
    });

    Route::middleware('permission:إدارة الخطط الدراسية|عرض الخطط الدراسية')->group(function () {
        Route::get('/academic/study-plans/analytics', [\App\Http\Controllers\Academic\StudyPlanAnalyticsController::class, 'index'])->name('academic.study-plans.analytics');
        Route::get('/academic/study-plans', [\App\Http\Controllers\Academic\StudyPlanController::class, 'index'])->name('academic.study-plans.index');
        Route::get('/academic/study-plans/{studyPlan}', [\App\Http\Controllers\Academic\StudyPlanController::class, 'show'])->name('academic.study-plans.show');
        Route::get('/academic/study-plans/{studyPlan}/download', [\App\Http\Controllers\Academic\StudyPlanController::class, 'download'])->name('academic.study-plans.download');
    });

    Route::middleware('permission:إدارة الخطط الدراسية')->group(function () {
        Route::post('/academic/study-plans/{studyPlan}/review', [\App\Http\Controllers\Academic\StudyPlanController::class, 'review'])->name('academic.study-plans.review');
        Route::delete('/academic/study-plans/{studyPlan}', [\App\Http\Controllers\Academic\StudyPlanController::class, 'destroy'])->name('academic.study-plans.destroy');

        // Study Plan Templates
        Route::get('/academic/study-plan-templates', [\App\Http\Controllers\Academic\StudyPlanTemplateController::class, 'index'])->name('academic.study-plan-templates.index');
        Route::post('/academic/study-plan-templates', [\App\Http\Controllers\Academic\StudyPlanTemplateController::class, 'store'])->name('academic.study-plan-templates.store');
        Route::put('/academic/study-plan-templates/{studyPlanTemplate}', [\App\Http\Controllers\Academic\StudyPlanTemplateController::class, 'update'])->name('academic.study-plan-templates.update');
        Route::patch('/academic/study-plan-templates/{studyPlanTemplate}/toggle-active', [\App\Http\Controllers\Academic\StudyPlanTemplateController::class, 'toggleActive'])->name('academic.study-plan-templates.toggle-active');
        Route::delete('/academic/study-plan-templates/{studyPlanTemplate}', [\App\Http\Controllers\Academic\StudyPlanTemplateController::class, 'destroy'])->name('academic.study-plan-templates.destroy');
    });

    // ── Library & Learning Resources ──
    Route::prefix('academic/library')->name('academic.library.')->group(function () {
        // Digital Library
        Route::get('/digital/{libraryItem}/launch-interactive', [\App\Http\Controllers\Academic\InteractiveCurriculumController::class, 'launch'])->name('digital.interactive.launch');
        Route::middleware('permission:عرض المكتبة الرقمية')->group(function () {
            Route::get('/digital/interactive/catalog', [\App\Http\Controllers\Academic\InteractiveCurriculumController::class, 'catalog'])->name('digital.interactive.catalog');
            Route::post('/digital/interactive/import', [\App\Http\Controllers\Academic\InteractiveCurriculumController::class, 'import'])->name('digital.interactive.import');
            Route::get('/digital', [\App\Http\Controllers\Academic\LibraryItemController::class, 'index'])->name('digital.index');
            Route::post('/digital', [\App\Http\Controllers\Academic\LibraryItemController::class, 'store'])->name('digital.store');
            Route::post('/digital/{libraryItem}', [\App\Http\Controllers\Academic\LibraryItemController::class, 'update'])->name('digital.update');
            Route::delete('/digital/{libraryItem}', [\App\Http\Controllers\Academic\LibraryItemController::class, 'destroy'])->name('digital.destroy');
            Route::post('/digital/{libraryItem}/increment-views', [\App\Http\Controllers\Academic\LibraryItemController::class, 'incrementViews'])->name('digital.increment-views');
            Route::post('/digital/{libraryItem}/increment-downloads', [\App\Http\Controllers\Academic\LibraryItemController::class, 'incrementDownloads'])->name('digital.increment-downloads');
            Route::post('/digital/{libraryItem}/bookmark', [\App\Http\Controllers\Academic\LibraryItemController::class, 'toggleBookmark'])->name('digital.bookmark');
            Route::post('/digital/{libraryItem}/rating', [\App\Http\Controllers\Academic\LibraryItemController::class, 'submitRating'])->name('digital.rating');
        });

        // Physical Books
        Route::middleware('permission:عرض الكتب الورقية')->group(function () {
            Route::get('/books', [\App\Http\Controllers\Academic\BookController::class, 'index'])->name('books.index');
            Route::post('/books', [\App\Http\Controllers\Academic\BookController::class, 'store'])->name('books.store');
            Route::post('/books/{book}', [\App\Http\Controllers\Academic\BookController::class, 'update'])->name('books.update');
            Route::delete('/books/{book}', [\App\Http\Controllers\Academic\BookController::class, 'destroy'])->name('books.destroy');
        });

        // Borrowings
        Route::middleware('permission:عرض الاستعارات')->group(function () {
            Route::get('/borrowings', [\App\Http\Controllers\Academic\BorrowingController::class, 'index'])->name('borrowings.index');
            Route::post('/borrowings', [\App\Http\Controllers\Academic\BorrowingController::class, 'store'])->name('borrowings.store');
            Route::post('/borrowings/{borrowing}/return', [\App\Http\Controllers\Academic\BorrowingController::class, 'returnBook'])->name('borrowings.return');
            Route::delete('/borrowings/{borrowing}', [\App\Http\Controllers\Academic\BorrowingController::class, 'destroy'])->name('borrowings.destroy');
        });
    });

    // Teacher's Timetable and Classroom Visits (No specific permission needed, checking logic in controller or open to all teachers)
    Route::get('/academic/my-timetable', [\App\Http\Controllers\Academic\TimetableController::class, 'myTimetable'])->name('academic.my-timetable');
    
    // ── Parent Portal ──
    Route::prefix('parent')->name('parent.')->group(function () {
        // Dashboard
        Route::get('/dashboard', [\App\Http\Controllers\Student\StudentDashboardController::class, 'index'])->name('dashboard');
        
        // Modules (Reusing Student Controllers)
        Route::get('/timetable', [\App\Http\Controllers\Student\MyTimetableController::class, 'index'])->name('timetable');
        Route::get('/attendance', [\App\Http\Controllers\Student\MyAttendanceController::class, 'index'])->name('attendance');
        Route::get('/exam-schedule', [\App\Http\Controllers\Student\ExamScheduleController::class, 'index'])->name('exam-schedule');
        Route::get('/tasks', [\App\Http\Controllers\Student\MyTasksController::class, 'index'])->name('tasks');
        Route::get('/discipline', [\App\Http\Controllers\Student\MyDisciplineController::class, 'index'])->name('discipline');
        Route::get('/grades', [\App\Http\Controllers\Student\MyGradesController::class, 'index'])->name('grades');
        Route::get('/grades/certificate/{semester}', [\App\Http\Controllers\Student\MyGradesController::class, 'certificate'])->name('certificate');
        Route::get('/grades/certificate-monthly/{period}', [\App\Http\Controllers\Student\MyGradesController::class, 'monthlyCertificate'])->name('certificate.monthly');
        Route::get('/achievements', [\App\Http\Controllers\Student\MyAchievementsController::class, 'index'])->name('achievements');
        Route::get('/library', [\App\Http\Controllers\Student\MyLibraryController::class, 'index'])->name('library');
        Route::get('/finance', [\App\Http\Controllers\Student\MyFinanceController::class, 'index'])->name('finance');
        Route::post('/finance/bank-transfer', [\App\Http\Controllers\Student\MyFinanceController::class, 'submitBankTransfer'])->name('finance.bank-transfer');
        Route::get('/finance/receipts/{payment}/pdf', [\App\Http\Controllers\Student\MyFinanceController::class, 'receiptPdf'])->name('finance.receipt.pdf');
        Route::get('/finance/statement/pdf', [\App\Http\Controllers\Student\MyFinanceController::class, 'statementPdf'])->name('finance.statement.pdf');
        Route::get('/transport', [\App\Http\Controllers\Student\MyTransportController::class, 'index'])->name('transport');
        Route::get('/clinic', [\App\Http\Controllers\Student\MyClinicController::class, 'index'])->name('clinic');
        Route::post('/clinic/medical-record', [\App\Http\Controllers\Student\MyClinicController::class, 'updateMedicalRecord'])->name('clinic.medical-record.update');
    });

    // ── Student Portal ──
    Route::prefix('student')->name('student.')->group(function () {
        // Dashboard
        Route::get('/dashboard', [\App\Http\Controllers\Student\StudentDashboardController::class, 'index'])->name('dashboard');
        
        // Exam Schedule
        Route::get('/my-exam-schedule', [\App\Http\Controllers\Student\ExamScheduleController::class, 'index'])->name('exam-schedule');
        Route::get('/my-exam-schedule/{examSchedule}/ics', [\App\Http\Controllers\Student\ExamScheduleController::class, 'exportIcs'])->name('exam-schedule.ics');
        Route::get('/my-exam-schedule/{examSchedule}/print', [\App\Http\Controllers\Student\ExamScheduleController::class, 'printSchedule'])->name('exam-schedule.print');
        
        // Timetable
        Route::get('/my-timetable', [\App\Http\Controllers\Student\MyTimetableController::class, 'index'])->name('timetable');
        
        // Study Plans
        Route::get('/my-study-plans', [\App\Http\Controllers\Student\MyStudyPlanController::class, 'index'])->name('study-plans');
        
        // Grades & Results
        Route::get('/my-grades', [\App\Http\Controllers\Student\MyGradesController::class, 'index'])->name('grades');
        Route::get('/my-grades/certificate/{semester}', [\App\Http\Controllers\Student\MyGradesController::class, 'certificate'])->name('certificate');
        Route::get('/my-grades/certificate-monthly/{period}', [\App\Http\Controllers\Student\MyGradesController::class, 'monthlyCertificate'])->name('certificate.monthly');
        Route::get('/my-attendance', [\App\Http\Controllers\Student\MyAttendanceController::class, 'index'])->name('attendance');
        
        // Records (Attendance, Gamification, Discipline)
        Route::get('/my-records', [\App\Http\Controllers\Student\MyRecordController::class, 'index'])->name('records');

        // Tasks & Homework
        Route::get('/my-tasks', [\App\Http\Controllers\Student\MyTasksController::class, 'index'])->name('tasks');
        Route::post('/my-tasks', [\App\Http\Controllers\Student\MyTasksController::class, 'store'])->name('tasks.store');
        Route::put('/my-tasks/{task}/status', [\App\Http\Controllers\Student\MyTasksController::class, 'updateStatus'])->name('tasks.update-status');
        Route::delete('/my-tasks/{task}', [\App\Http\Controllers\Student\MyTasksController::class, 'destroy'])->name('tasks.destroy');

        // Discipline & Pledges
        Route::get('/my-discipline', [\App\Http\Controllers\Student\MyDisciplineController::class, 'index'])->name('discipline');
        Route::put('/my-discipline/pledge/{pledge}/sign', [\App\Http\Controllers\Student\MyDisciplineController::class, 'signPledge'])->name('discipline.sign-pledge');

        // Achievements
        Route::get('/my-achievements', [\App\Http\Controllers\Student\MyAchievementsController::class, 'index'])->name('achievements');

        // Library
        Route::get('/my-library', [\App\Http\Controllers\Student\MyLibraryController::class, 'index'])->name('library');

        // Finance & Installments
        Route::get('/my-finance', [\App\Http\Controllers\Student\MyFinanceController::class, 'index'])->name('finance');
        Route::get('/my-finance/receipts/{payment}/pdf', [\App\Http\Controllers\Student\MyFinanceController::class, 'receiptPdf'])->name('finance.receipt.pdf');
        Route::get('/my-finance/statement/pdf', [\App\Http\Controllers\Student\MyFinanceController::class, 'statementPdf'])->name('finance.statement.pdf');

        // Transport
        Route::get('/my-transport', [\App\Http\Controllers\Student\MyTransportController::class, 'index'])->name('transport');
    });
    // Teacher's Class Attendances (Web)
    Route::get('/teacher/class-attendances', [\App\Http\Controllers\Teacher\ClassAttendanceController::class, 'index'])->name('teacher.class-attendances.index');
    Route::post('/teacher/class-attendances/get-students', [\App\Http\Controllers\Teacher\ClassAttendanceController::class, 'getStudents'])->name('teacher.class-attendances.get-students');
    Route::post('/teacher/class-attendances', [\App\Http\Controllers\Teacher\ClassAttendanceController::class, 'store'])->name('teacher.class-attendances.store');

    // Teacher's Exam Schedule
    Route::get('/teacher/my-exam-schedules', [\App\Http\Controllers\Teacher\ExamScheduleController::class, 'index'])->name('teacher.my-exam-schedules');
    Route::get('/teacher/my-exam-schedules/{examSchedule}/print', [\App\Http\Controllers\Teacher\ExamScheduleController::class, 'print'])->name('teacher.my-exam-schedules.print');

    // Teacher's Classroom Visits
    Route::get('/teacher/my-classroom-visits', [\App\Http\Controllers\Teacher\ClassroomVisitController::class, 'index'])->name('teacher.my-classroom-visits');
    Route::post('/teacher/my-classroom-visits/{classroomVisit}/sign', [\App\Http\Controllers\Teacher\ClassroomVisitController::class, 'sign'])->name('teacher.my-classroom-visits.sign');

    // Teacher's Lesson Preparations
    Route::resource('/teacher/lesson-preparations', \App\Http\Controllers\Teacher\LessonPreparationController::class)->names([
        'index'   => 'teacher.lesson-preparations.index',
        'store'   => 'teacher.lesson-preparations.store',
        'update'  => 'teacher.lesson-preparations.update',
        'destroy' => 'teacher.lesson-preparations.destroy',
    ])->except(['create', 'show', 'edit']);

    // Teacher's Study Plans
    Route::resource('/teacher/study-plans', \App\Http\Controllers\Teacher\StudyPlanController::class)->names([
        'index'   => 'teacher.study-plans.index',
        'create'  => 'teacher.study-plans.create',
        'store'   => 'teacher.study-plans.store',
        'edit'    => 'teacher.study-plans.edit',
        'update'  => 'teacher.study-plans.update',
        'destroy' => 'teacher.study-plans.destroy',
    ])->except(['show']);
    Route::get('/teacher/study-plans/{studyPlan}/download', [\App\Http\Controllers\Teacher\StudyPlanController::class, 'download'])->name('teacher.study-plans.download');

    // Teacher's Calendar (Smart Sync)
    Route::get('/teacher/study-plans-calendar', [\App\Http\Controllers\Teacher\StudyPlanCalendarController::class, 'index'])->name('teacher.study-plans.calendar');
    // Using simple token parameter for external apps like Google Calendar to fetch without session auth
    Route::get('/teacher/study-plans-calendar/export.ics', [\App\Http\Controllers\Teacher\StudyPlanCalendarController::class, 'exportIcs'])->name('teacher.study-plans.calendar.export')->withoutMiddleware(['auth']);

    // Study Plan Comments (Accessible by both teacher and academic supervisor)
    Route::get('/study-plans/{studyPlan}/comments', [\App\Http\Controllers\StudyPlanCommentController::class, 'index'])->name('study-plan-comments.index');
    Route::post('/study-plans/{studyPlan}/comments', [\App\Http\Controllers\StudyPlanCommentController::class, 'store'])->name('study-plan-comments.store');
    Route::patch('/study-plan-comments/{studyPlanComment}/resolve', [\App\Http\Controllers\StudyPlanCommentController::class, 'resolve'])->name('study-plan-comments.resolve');

    // ── Teacher & Student Evaluations (التوجيه والمتابعة) ──
    Route::prefix('academic/evaluations')->name('academic.evaluations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Academic\EvaluationController::class, 'index'])->name('index');
        Route::get('/print', [\App\Http\Controllers\Academic\EvaluationController::class, 'print'])->name('print');

        Route::get('/students/entry', [\App\Http\Controllers\Academic\EvaluationEntryController::class, 'studentEntry'])->name('students.entry');
        Route::post('/students/entry', [\App\Http\Controllers\Academic\EvaluationEntryController::class, 'storeStudentEntry'])->name('students.store');

        Route::get('/teachers/entry', [\App\Http\Controllers\Academic\EvaluationEntryController::class, 'teacherEntry'])->name('teachers.entry');
        Route::post('/teachers/entry', [\App\Http\Controllers\Academic\EvaluationEntryController::class, 'storeTeacherEntry'])->name('teachers.store');

        Route::post('/criteria', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'storeCriteria'])->name('criteria.store');
        Route::put('/criteria/{criterion}', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'updateCriteria'])->name('criteria.update');
        Route::patch('/criteria/{criterion}/toggle', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'toggleCriteria'])->name('criteria.toggle');
        Route::delete('/criteria/{criterion}', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'destroyCriteria'])->name('criteria.destroy');

        Route::post('/settings', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/reset', [\App\Http\Controllers\Academic\EvaluationSettingsController::class, 'resetSettings'])->name('settings.reset');
    });

    // Teacher's Follow-up Books
    Route::get('/teacher/followup-books', [\App\Http\Controllers\Teacher\FollowupBookController::class, 'index'])->name('teacher.followup-books.index');
    Route::get('/teacher/followup-books/show', [\App\Http\Controllers\Teacher\FollowupBookController::class, 'show'])->name('teacher.followup-books.show');
    Route::post('/teacher/followup-books', [\App\Http\Controllers\Teacher\FollowupBookController::class, 'store'])->name('teacher.followup-books.store');

    // Academic Supervision Follow-up Books (Independent of Lesson Preparations)
    Route::prefix('academic/followup-books')->name('academic.followup-books.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Academic\FollowupBookManagementController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\Academic\FollowupBookManagementController::class, 'export'])->name('export');
        Route::post('/settings', [\App\Http\Controllers\Academic\FollowupBookManagementController::class, 'updateSettings'])->name('settings');
        Route::post('/{followupBook}/review', [\App\Http\Controllers\Academic\FollowupBookManagementController::class, 'review'])->name('review');
        Route::delete('/{followupBook}', [\App\Http\Controllers\Academic\FollowupBookManagementController::class, 'destroy'])->name('destroy');
    });

    // Admin's Lesson Preparations Discipline & Reports (Separated from Follow-up Books)
    Route::middleware('permission:إدارة دفاتر المتابعة|تقارير الإشراف الأكاديمي')->group(function () {
        Route::get('/hr/reports/lesson-preparations', [\App\Http\Controllers\Admin\FollowupBookController::class, 'report'])->name('hr.reports.lesson-preparations');
        Route::get('/hr/reports/lesson-preparations/pdf', [\App\Http\Controllers\Admin\FollowupBookController::class, 'downloadPdf'])->name('hr.reports.lesson-preparations.pdf');
        Route::get('/hr/reports/lesson-preparations/export', [\App\Http\Controllers\Admin\FollowupBookController::class, 'export'])->name('hr.reports.lesson-preparations.export');
    });

    Route::middleware('permission:إدارة دفاتر المتابعة')->group(function () {
        Route::get('/admin/followup-books/export', [\App\Http\Controllers\Admin\FollowupBookController::class, 'export'])->name('admin.followup-books.export');
        Route::get('/admin/followup-books', [\App\Http\Controllers\Admin\FollowupBookController::class, 'index'])->name('admin.followup-books.index');
        Route::get('/admin/followup-books/{teacher}/print', [\App\Http\Controllers\Admin\FollowupBookController::class, 'printPreparations'])->name('admin.followup-books.print');
        Route::get('/admin/followup-books/{teacher}', [\App\Http\Controllers\Admin\FollowupBookController::class, 'show'])->name('admin.followup-books.show');
        Route::post('/admin/followup-books/settings', [\App\Http\Controllers\Admin\FollowupBookController::class, 'updateSettings'])->name('admin.followup-books.settings');
    });

    // Follow-up Books Official Report (Independent of Lesson Preparations)
    Route::get('/hr/reports/followup-books', [\App\Http\Controllers\Academic\FollowupBookReportController::class, 'report'])->name('hr.reports.followup-books');
    Route::get('/hr/reports/followup-books/pdf', [\App\Http\Controllers\Academic\FollowupBookReportController::class, 'downloadPdf'])->name('hr.reports.followup-books.pdf');
    Route::get('/hr/reports/followup-books/export', [\App\Http\Controllers\Academic\FollowupBookReportController::class, 'export'])->name('hr.reports.followup-books.export');

    Route::middleware('permission:إدارة الطلاب')->group(function () {
        // Parents
        Route::post('/academic/parents/quick-store', [\App\Http\Controllers\Academic\ParentController::class, 'quickStore'])->name('academic.parents.quick-store');
        Route::resource('/academic/parents', \App\Http\Controllers\Academic\ParentController::class)->names([
            'index'   => 'academic.parents',
            'create'  => 'academic.parents.create',
            'store'   => 'academic.parents.store',
            'edit'    => 'academic.parents.edit',
            'update'  => 'academic.parents.update',
            'destroy' => 'academic.parents.destroy',
        ]);
        Route::post('/academic/parents/{parent}/reset-password', [\App\Http\Controllers\Academic\ParentController::class, 'resetPassword'])->name('academic.parents.reset-password');
        Route::post('/academic/parents-bulk-reset-password', [\App\Http\Controllers\Academic\ParentController::class, 'bulkResetPassword'])->name('academic.parents.bulk-reset-password');
        Route::get('/academic/parents-credentials-pdf', [\App\Http\Controllers\Academic\ParentController::class, 'downloadCredentialsPdf'])->name('academic.parents.credentials-pdf');

        // Students & Enrollments
        Route::resource('/academic/students', \App\Http\Controllers\Academic\StudentController::class)->names([
            'index'   => 'academic.students',
            'create'  => 'academic.students.create',
            'store'   => 'academic.students.store',
            'edit'    => 'academic.students.edit',
            'update'  => 'academic.students.update',
            'destroy' => 'academic.students.destroy',
        ]);
        Route::post('/academic/students/{student}/reset-password', [\App\Http\Controllers\Academic\StudentController::class, 'resetPassword'])->name('academic.students.reset-password');
        Route::post('/academic/students-bulk-reset-password', [\App\Http\Controllers\Academic\StudentController::class, 'bulkResetPassword'])->name('academic.students.bulk-reset-password');
        Route::get('/academic/students-template', [\App\Http\Controllers\Academic\StudentController::class, 'template'])->name('academic.students.template');
        Route::get('/academic/students-export', [\App\Http\Controllers\Academic\StudentController::class, 'export'])->name('academic.students.export');
        Route::get('/academic/students-credentials-batch', [\App\Http\Controllers\Academic\StudentController::class, 'batchCredentials'])->name('academic.students.credentials-batch');
        Route::get('/academic/students-credentials-pdf', [\App\Http\Controllers\Academic\StudentController::class, 'downloadCredentialsPdf'])->name('academic.students.credentials-pdf');
        Route::post('/academic/students-import', [\App\Http\Controllers\Academic\StudentController::class, 'import'])->name('academic.students.import');
        Route::get('/academic/students-import/status/{batchId}', [\App\Http\Controllers\Academic\StudentController::class, 'importStatus'])->name('academic.students.import-status');
        Route::get('/academic/students-import/credentials/{batchId}', [\App\Http\Controllers\Academic\StudentController::class, 'getBatchCredentials'])->name('academic.students.import-credentials');

        // Student Discipline System
        Route::resource('/academic/student-violation-types', \App\Http\Controllers\Academic\StudentViolationTypeController::class)->names([
            'index'   => 'academic.student-violation-types.index',
            'store'   => 'academic.student-violation-types.store',
            'update'  => 'academic.student-violation-types.update',
            'destroy' => 'academic.student-violation-types.destroy',
        ])->except(['create', 'show', 'edit']);

        Route::get('/academic/student-violations/analytics', [\App\Http\Controllers\Academic\StudentViolationController::class, 'analytics'])->name('academic.student-violations.analytics');
        Route::get('/academic/student-violations/check-repetition', [\App\Http\Controllers\Academic\StudentViolationController::class, 'checkRepetition'])->name('academic.student-violations.check-repetition');
        Route::get('/academic/student-violations/analytics', [\App\Http\Controllers\Academic\StudentViolationController::class, 'analytics'])->name('academic.student-violations.analytics');
        Route::get('/academic/student-violations/check-repetition', [\App\Http\Controllers\Academic\StudentViolationController::class, 'checkRepetition'])->name('academic.student-violations.check-repetition');
        Route::resource('/academic/student-violations', \App\Http\Controllers\Academic\StudentViolationController::class)->names([
            'index'   => 'academic.student-violations.index',
            'store'   => 'academic.student-violations.store',
            'update'  => 'academic.student-violations.update',
            'destroy' => 'academic.student-violations.destroy',
        ])->except(['create', 'edit', 'show']);
    });

    Route::middleware('permission:إدارة إنجازات الطلاب')->group(function () {
        // Student Achievements & Gamification
        Route::get('/academic/achievements/certificate/{student}', [\App\Http\Controllers\Academic\StudentAchievementController::class, 'certificate'])->name('academic.achievements.certificate');
        Route::resource('/academic/achievements', \App\Http\Controllers\Academic\StudentAchievementController::class)->names([
            'index'   => 'academic.achievements.index',
            'store'   => 'academic.achievements.store',
            'update'  => 'academic.achievements.update',
            'destroy' => 'academic.achievements.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::resource('/academic/achievement-types', \App\Http\Controllers\Academic\StudentAchievementTypeController::class)->names([
            'index'   => 'academic.achievement-types.index',
            'store'   => 'academic.achievement-types.store',
            'update'  => 'academic.achievement-types.update',
            'destroy' => 'academic.achievement-types.destroy',
        ])->except(['create', 'edit', 'show']);

        // Gamification Settings (Tiers & Badges)
        Route::get('/academic/gamification-settings', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'index'])->name('academic.gamification.index');
        Route::post('/academic/gamification-settings/tiers', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'storeTier'])->name('academic.gamification.tiers.store');
        Route::put('/academic/gamification-settings/tiers/{tier}', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'updateTier'])->name('academic.gamification.tiers.update');
        Route::delete('/academic/gamification-settings/tiers/{tier}', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'destroyTier'])->name('academic.gamification.tiers.destroy');

        Route::post('/academic/gamification-settings/badges', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'storeBadge'])->name('academic.gamification.badges.store');
        Route::put('/academic/gamification-settings/badges/{badge}', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'updateBadge'])->name('academic.gamification.badges.update');
        Route::delete('/academic/gamification-settings/badges/{badge}', [\App\Http\Controllers\Academic\GamificationSettingsController::class, 'destroyBadge'])->name('academic.gamification.badges.destroy');
    });

    // Student Attendance Reports (also accessible via Report Center specialty permission)
    Route::middleware('permission:إدارة الطلاب|إدارة غياب الطلاب|تقارير الطلاب والحضور')->group(function () {
        Route::get('/academic/weekly-attendances-report/pdf', [\App\Http\Controllers\StudentAttendanceController::class, 'downloadWeeklyAttendanceReportPdf'])->name('academic.attendances.weekly-report.pdf');
        Route::get('/academic/attendances-report', [\App\Http\Controllers\StudentAttendanceController::class, 'attendanceReport'])->name('academic.attendances.report');
        Route::get('/academic/attendances-report/pdf', [\App\Http\Controllers\StudentAttendanceController::class, 'downloadAttendanceReportPdf'])->name('academic.attendances.report.pdf');
        Route::get('/academic/class-attendances-report', [\App\Http\Controllers\StudentAttendanceController::class, 'classAttendanceReport'])->name('academic.attendances.class-report');
        Route::get('/academic/class-attendances-report/pdf', [\App\Http\Controllers\StudentAttendanceController::class, 'downloadClassAttendanceReportPdf'])->name('academic.attendances.class-report.pdf');
        Route::get('/academic/attendances/weekly-report', [\App\Http\Controllers\StudentAttendanceController::class, 'weeklyReport'])->name('academic.attendances.weekly-report');
    });

    // Guidance & Discipline Reports (also accessible via Report Center specialty permission)
    Route::middleware('permission:إدارة الطلاب|عرض الاستدعاءات|إدارة الاستدعاءات|تقارير التوجيه والإرشاد')->group(function () {
        Route::get('/academic/parent-summons/report', [\App\Http\Controllers\Academic\ParentSummonController::class, 'report'])->name('academic.parent-summons.report');
        Route::get('/academic/parent-summons/report/pdf', [\App\Http\Controllers\Academic\ParentSummonController::class, 'downloadParentSummonsReportPdf'])->name('academic.parent-summons.report.pdf');
    });
    Route::middleware('permission:إدارة الطلاب|عرض زيارات أولياء الأمور|إدارة زيارات أولياء الأمور|تقارير التوجيه والإرشاد')->group(function () {
        Route::get('/academic/parent-visits/report', [\App\Http\Controllers\Academic\ParentVisitController::class, 'report'])->name('academic.parent-visits.report');
        Route::get('/academic/parent-visits/report/pdf', [\App\Http\Controllers\Academic\ParentVisitController::class, 'downloadParentVisitsReportPdf'])->name('academic.parent-visits.report.pdf');
    });
    Route::middleware('permission:إدارة الطلاب|عرض التعهدات|إدارة التعهدات|تقارير التوجيه والإرشاد')->group(function () {
        Route::get('/academic/student-pledges/report', [\App\Http\Controllers\Academic\StudentPledgeController::class, 'report'])->name('academic.student-pledges.report');
        Route::get('/academic/student-pledges/report/pdf', [\App\Http\Controllers\Academic\StudentPledgeController::class, 'downloadStudentPledgesReportPdf'])->name('academic.student-pledges.report.pdf');
    });

    // Exams, Grades & Certificates Reports (also accessible via Report Center specialty permission)
    Route::middleware('permission:إدارة الطلاب|إدارة الدرجات|عرض درجات الطلاب|تقارير الاختبارات والنتائج')->group(function () {
        Route::get('/academic/monthly-grades-report', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'reportIndex'])->name('academic.monthly-grades.report.index');
        Route::get('/academic/monthly-grades-report/division/{division}/subject/{subject_id}/period/{period}', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'reportView'])->name('academic.monthly-grades.report.view');
        Route::get('/academic/monthly-grades-report/division/{division}/subject/{subject_id}/period/{period}/pdf', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'downloadMonthlyGradesReportPdf'])->name('academic.monthly-grades.report.pdf');
        Route::get('/academic/semester-results/report', [\App\Http\Controllers\Academic\SemesterResultController::class, 'classReport'])->name('academic.semester-results.report');
        Route::get('/academic/semester-results/report/pdf', [\App\Http\Controllers\Academic\SemesterResultController::class, 'downloadClassReportPdf'])->name('academic.semester-results.report.pdf');
        Route::get('/academic/certificates', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'index'])->name('academic.certificates.index');
        Route::get('/academic/students/{student}/certificate/monthly/{period}', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'monthly'])->name('academic.certificates.monthly');
        Route::get('/academic/students/{student}/certificate/monthly/{period}/pdf', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'monthlyPdf'])->name('academic.certificates.monthly.pdf');
        Route::get('/academic/students/{student}/certificate/semester/{semester}', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'semester'])->name('academic.certificates.semester');
        Route::get('/academic/students/{student}/certificate/semester/{semester}/pdf', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'semesterPdf'])->name('academic.certificates.semester.pdf');
        Route::get('/academic/divisions/{division}/certificates/batch', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'divisionBatch'])->name('academic.certificates.batch');
        Route::get('/academic/divisions/{division}/results-analysis/pdf', [\App\Http\Controllers\Academic\StudentCertificateController::class, 'analyticsPdf'])->name('academic.certificates.analytics.pdf');
    });

    Route::middleware('permission:إدارة الطلاب')->group(function () {
        // Class Attendances (Admins only)
        Route::get('/academic/class-attendances', [\App\Http\Controllers\StudentAttendanceController::class, 'classReports'])->name('academic.attendances.classes');
        Route::post('/academic/class-attendances', [\App\Http\Controllers\StudentAttendanceController::class, 'storeClassAttendance'])->name('academic.attendances.classes.store');
        Route::post('/academic/class-attendances/bulk', [\App\Http\Controllers\StudentAttendanceController::class, 'storeBulkClassAttendance'])->name('academic.attendances.classes.storeBulk');

        // Parent Summons
        Route::resource('/academic/parent-summons', \App\Http\Controllers\Academic\ParentSummonController::class)->names([
            'index'   => 'academic.parent-summons.index',
            'store'   => 'academic.parent-summons.store',
            'update'  => 'academic.parent-summons.update',
            'destroy' => 'academic.parent-summons.destroy',
        ])->except(['create', 'show', 'edit']);

        Route::get('/academic/parent-visits/analytics', [\App\Http\Controllers\Academic\ParentVisitController::class, 'analytics'])->name('academic.parent-visits.analytics');
        Route::post('/academic/parent-visits/{parentVisit}/achievement', [\App\Http\Controllers\Academic\ParentVisitController::class, 'convertToAchievement'])->name('academic.parent-visits.achievement');
        Route::post('/academic/parent-visits/{parentVisit}/violation', [\App\Http\Controllers\Academic\ParentVisitController::class, 'convertToViolation'])->name('academic.parent-visits.violation');
        Route::resource('/academic/parent-visits', \App\Http\Controllers\Academic\ParentVisitController::class)->names([
            'index'   => 'academic.parent-visits.index',
            'store'   => 'academic.parent-visits.store',
            'update'  => 'academic.parent-visits.update',
            'destroy' => 'academic.parent-visits.destroy',
        ])->except(['create', 'show', 'edit']);

        Route::post('/academic/student-pledges/{student_pledge}/sign', [\App\Http\Controllers\Academic\StudentPledgeController::class, 'sign'])->name('academic.student-pledges.sign');
        Route::resource('/academic/student-pledges', \App\Http\Controllers\Academic\StudentPledgeController::class)->names([
            'index'   => 'academic.student-pledges.index',
            'store'   => 'academic.student-pledges.store',
            'update'  => 'academic.student-pledges.update',
            'destroy' => 'academic.student-pledges.destroy',
        ])->except(['create', 'show', 'edit']);

        // Bulk Promotion
        Route::get('/academic/promotions', [\App\Http\Controllers\Academic\PromotionController::class, 'index'])->name('academic.promotions');
        Route::post('/academic/promotions/students', [\App\Http\Controllers\Academic\PromotionController::class, 'students'])->name('academic.promotions.students');
        Route::post('/academic/promotions', [\App\Http\Controllers\Academic\PromotionController::class, 'promote'])->name('academic.promotions.promote');


        // Student Attendance Reports
        Route::get('/academic/attendances', [\App\Http\Controllers\StudentAttendanceController::class, 'index'])->name('academic.attendances.index');
        Route::get('/academic/attendances/create', [\App\Http\Controllers\StudentAttendanceController::class, 'create'])->name('academic.attendances.create');
        Route::post('/academic/attendances', [\App\Http\Controllers\StudentAttendanceController::class, 'store'])->name('academic.attendances.store');
        // Result Periods
        Route::resource('/academic/result-periods', \App\Http\Controllers\Academic\ResultPeriodController::class)->names([
            'index'   => 'academic.result-periods.index',
            'store'   => 'academic.result-periods.store',
            'update'  => 'academic.result-periods.update',
            'destroy' => 'academic.result-periods.destroy',
        ])->except(['create', 'edit', 'show']);

        // Monthly Grades for Teachers & Admin
        Route::get('/academic/monthly-grades', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'index'])->name('academic.monthly-grades.index');
        Route::get('/academic/monthly-grades/division/{division}/subject/{subject_id}/period/{period}', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'gradeEntry'])->name('academic.monthly-grades.entry');
        Route::post('/academic/monthly-grades/division/{division}/subject/{subject_id}/period/{period}/save-weekly', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'saveWeeklyScores'])->name('academic.monthly-grades.save-weekly');
        Route::post('/academic/monthly-grades/division/{division}/subject/{subject_id}/period/{period}/submit-month', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'submitMonth'])->name('academic.monthly-grades.submit-month');
        Route::post('/academic/monthly-grades/division/{division}/subject/{subject_id}/period/{period}/unlock-month', [\App\Http\Controllers\Academic\MonthlyGradeController::class, 'unlockMonth'])->name('academic.monthly-grades.unlock-month');

        // Unified Grading Policy
        Route::get('/academic/grading-policy', [\App\Http\Controllers\Academic\GradingPolicyController::class, 'index'])->name('academic.grading-policy.index');
        Route::post('/academic/grading-policy', [\App\Http\Controllers\Academic\GradingPolicyController::class, 'save'])->name('academic.grading-policy.save');

        // Semester Results
        Route::get('/academic/semester-results', [\App\Http\Controllers\Academic\SemesterResultController::class, 'index'])->name('academic.semester-results.index');
        Route::post('/academic/semester-results', [\App\Http\Controllers\Academic\SemesterResultController::class, 'store'])->name('academic.semester-results.store');
        Route::post('/academic/semester-results/lock', [\App\Http\Controllers\Academic\SemesterResultController::class, 'lock'])->name('academic.semester-results.lock');
        Route::post('/academic/semester-results/unlock', [\App\Http\Controllers\Academic\SemesterResultController::class, 'unlock'])->name('academic.semester-results.unlock');

        // Student Grade Report
        Route::get('/academic/students/{student}/grade-report', [\App\Http\Controllers\Academic\StudentGradeReportController::class, 'show'])->name('academic.students.grade-report');
    });

    // ── HR Routes ──
    Route::middleware('permission:إدارة الأقسام')->group(function () {
        Route::resource('/hr/departments', \App\Http\Controllers\HR\DepartmentController::class)->names([
            'index'   => 'hr.departments',
            'store'   => 'hr.departments.store',
            'update'  => 'hr.departments.update',
            'destroy' => 'hr.departments.destroy',
        ]);
        Route::post('/hr/departments/{department}/transfer-employees', [\App\Http\Controllers\HR\DepartmentController::class, 'transferEmployees'])->name('hr.departments.transfer-employees');
    });

    Route::middleware('permission:إدارة الدرجات الوظيفية')->group(function () {
        Route::get('/hr/job-grades/org-chart/pdf', [\App\Http\Controllers\HR\JobGradeController::class, 'exportOrgChartPdf'])->name('hr.job-grades.org-chart.pdf');
        Route::resource('/hr/job-grades', \App\Http\Controllers\HR\JobGradeController::class)->names([
            'index'   => 'hr.job-grades',
            'store'   => 'hr.job-grades.store',
            'update'  => 'hr.job-grades.update',
            'destroy' => 'hr.job-grades.destroy',
        ]);
    });

    // ── Supervision Scopes Center (decoupled from general employee management) ──
    Route::middleware('permission:عرض نطاقات الإشراف|إدارة نطاقات الإشراف|إدارة الموظفين')->group(function () {
        Route::get('/hr/supervision-scopes', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'index'])->name('hr.supervision-scopes');
        Route::get('/hr/supervision-scopes/user/{user}/inspect', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'inspectUser'])->name('hr.supervision-scopes.user.inspect');
    });

    Route::middleware('permission:إدارة نطاقات الإشراف|إدارة الموظفين')->group(function () {
        Route::post('/hr/supervision-scopes/user/{user}/scope', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'updateUserScope'])->name('hr.supervision-scopes.user.scope');
        Route::post('/hr/supervision-scopes/user/{user}/sections', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'updateSections'])->name('hr.supervision-scopes.user.sections');
        Route::post('/hr/supervision-scopes/user/{user}/subjects', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'updateSubjects'])->name('hr.supervision-scopes.user.subjects');
        Route::post('/hr/supervision-scopes/admin-supervisor/{supervisor}/teachers', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'assignAdminSupervisorTeachers'])->name('hr.supervision-scopes.admin-supervisor.teachers');
        Route::post('/hr/supervision-scopes/general-supervisor/{generalSupervisor}/team', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'updateGeneralSupervisorTeam'])->name('hr.supervision-scopes.general-supervisor.team');
        Route::post('/hr/supervision-scopes/bulk-primary-manager', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'bulkSetPrimaryManager'])->name('hr.supervision-scopes.bulk-primary-manager');
        Route::post('/hr/supervision-scopes/auto-assign/preview', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'previewAutoAssign'])->name('hr.supervision-scopes.auto-assign.preview');
        Route::post('/hr/supervision-scopes/auto-assign/apply', [\App\Http\Controllers\HR\SupervisionScopeController::class, 'applyAutoAssign'])->name('hr.supervision-scopes.auto-assign.apply');
    });

    Route::middleware('permission:إدارة الموظفين')->group(function () {

        Route::get('/hr/employees/check-existing', [\App\Http\Controllers\HR\EmployeeController::class, 'checkExisting'])->name('hr.employees.check-existing');
        Route::get('/hr/employees/credentials-pdf', [\App\Http\Controllers\HR\EmployeeController::class, 'downloadCredentialsPdf'])->name('hr.employees.credentials-pdf');
        Route::get('/hr/employees/import/template', [\App\Http\Controllers\HR\EmployeeController::class, 'downloadTemplate'])->name('hr.employees.template');
        Route::post('/hr/employees/import', [\App\Http\Controllers\HR\EmployeeController::class, 'import'])->name('hr.employees.import');
        Route::post('/hr/employees/bulk-status', [\App\Http\Controllers\HR\EmployeeController::class, 'bulkStatus'])->name('hr.employees.bulk-status');
        Route::post('/hr/employees/bulk-assign', [\App\Http\Controllers\HR\EmployeeController::class, 'bulkAssign'])->name('hr.employees.bulk-assign');
        Route::post('/hr/employees/bulk-reset-password', [\App\Http\Controllers\HR\EmployeeController::class, 'bulkResetPassword'])->name('hr.employees.bulk-reset-password');
        Route::post('/hr/employees/bulk-whatsapp', [\App\Http\Controllers\HR\EmployeeController::class, 'bulkWhatsApp'])->name('hr.employees.bulk-whatsapp');
        Route::post('/hr/employees/bulk-destroy', [\App\Http\Controllers\HR\EmployeeController::class, 'bulkDestroy'])->name('hr.employees.bulk-destroy');
        Route::patch('/hr/employees/{employee}/quick-update', [\App\Http\Controllers\HR\EmployeeController::class, 'quickUpdate'])->name('hr.employees.quick-update');
        Route::post('/hr/employees/{employee}/reset-password', [\App\Http\Controllers\HR\EmployeeController::class, 'resetPassword'])->name('hr.employees.reset-password');
        Route::resource('/hr/employees', \App\Http\Controllers\HR\EmployeeController::class)->names([
            'index'   => 'hr.employees',
            'create'  => 'hr.employees.create',
            'store'   => 'hr.employees.store',
            'edit'    => 'hr.employees.edit',
            'update'  => 'hr.employees.update',
            'destroy' => 'hr.employees.destroy',
        ]);
    });


    // ── Violations (المخالفات) ──
    Route::middleware('permission:إدارة أنواع المخالفات')->group(function () {
        Route::resource('/hr/violation-types', \App\Http\Controllers\HR\ViolationTypeController::class)->names([
            'index'   => 'hr.violation-types',
            'store'   => 'hr.violation-types.store',
            'update'  => 'hr.violation-types.update',
            'destroy' => 'hr.violation-types.destroy',
        ])->except(['create', 'edit', 'show']);
    });

    Route::middleware('permission:إدارة المخالفات|عرض المخالفات|تقارير شؤون الموظفين والـ HR')->group(function () {
        Route::get('/hr/reports/employee-violations', [\App\Http\Controllers\HR\EmployeeViolationReportController::class, 'report'])->name('hr.reports.employee-violations');
        Route::get('/hr/reports/employee-violations/pdf', [\App\Http\Controllers\HR\EmployeeViolationReportController::class, 'downloadPdf'])->name('hr.reports.employee-violations.pdf');
    });

    Route::middleware('permission:إدارة المخالفات')->group(function () {
        Route::resource('/hr/employee-violations', \App\Http\Controllers\HR\EmployeeViolationController::class)->names([
            'index'   => 'hr.employee-violations',
            'store'   => 'hr.employee-violations.store',
            'update'  => 'hr.employee-violations.update',
            'destroy' => 'hr.employee-violations.destroy',
        ])->except(['create', 'edit', 'show']);
        
        Route::get('/hr/employee-violations/check-repetition', [\App\Http\Controllers\HR\EmployeeViolationController::class, 'checkRepetition'])->name('hr.employee-violations.check-repetition');
        Route::put('/hr/employee-violations/{violation}/status', [\App\Http\Controllers\HR\EmployeeViolationController::class, 'updateStatus'])->name('hr.employee-violations.update-status');
        Route::post('/hr/employee-violations/{violation}/notify', [\App\Http\Controllers\HR\EmployeeViolationController::class, 'notifyForSignature'])->name('hr.employee-violations.notify');
    });

    Route::middleware('permission:عرض مخالفاتي')->group(function () {
        Route::get('/hr/my-violations', [\App\Http\Controllers\HR\MyViolationController::class, 'index'])->name('hr.my-violations');
        Route::post('/hr/my-violations/{violation}/sign', [\App\Http\Controllers\HR\MyViolationController::class, 'sign'])->name('hr.my-violations.sign');
    });

    // ── Achievements (الإنجازات) ──
    Route::middleware('permission:عرض أنواع الإنجازات')->group(function () {
        Route::resource('/hr/achievement-types', \App\Http\Controllers\HR\AchievementTypeController::class)->names([
            'index'   => 'hr.achievement-types',
            'store'   => 'hr.achievement-types.store',
            'update'  => 'hr.achievement-types.update',
            'destroy' => 'hr.achievement-types.destroy',
        ])->except(['create', 'edit', 'show']);
    });

    // HR Reports (also accessible via Report Center HR specialty permission)
    Route::middleware('permission:عرض الإنجازات|إدارة إنجازات الموظفين|تقارير شؤون الموظفين والـ HR')->group(function () {
        Route::get('/hr/reports/employee-achievements', [\App\Http\Controllers\HR\EmployeeAchievementReportController::class, 'report'])->name('hr.reports.employee-achievements');
        Route::get('/hr/reports/employee-achievements/pdf', [\App\Http\Controllers\HR\EmployeeAchievementReportController::class, 'downloadPdf'])->name('hr.reports.employee-achievements.pdf');
    });
    Route::middleware('permission:عرض الإجازات والعطلات|إدارة الإجازات والعطلات|عرض الإنجازات|تقارير شؤون الموظفين والـ HR')->group(function () {
        Route::get('/hr/reports/employee-leaves', [\App\Http\Controllers\HR\EmployeeLeavesReportController::class, 'report'])->name('hr.reports.employee-leaves');
        Route::get('/hr/reports/employee-leaves/pdf', [\App\Http\Controllers\HR\EmployeeLeavesReportController::class, 'downloadPdf'])->name('hr.reports.employee-leaves.pdf');
    });
    Route::middleware('permission:عرض الطلبات الإدارية|إدارة الطلبات الإدارية|عرض الإنجازات|تقارير شؤون الموظفين والـ HR')->group(function () {
        Route::get('/hr/reports/administrative-requests', [\App\Http\Controllers\HR\AdministrativeRequestsReportController::class, 'report'])->name('hr.reports.administrative-requests');
        Route::get('/hr/reports/administrative-requests/pdf', [\App\Http\Controllers\HR\AdministrativeRequestsReportController::class, 'downloadPdf'])->name('hr.reports.administrative-requests.pdf');
    });

    Route::middleware('permission:عرض الإنجازات')->group(function () {
        Route::resource('/hr/employee-achievements', \App\Http\Controllers\HR\EmployeeAchievementController::class)->names([
            'index'   => 'hr.employee-achievements',
            'store'   => 'hr.employee-achievements.store',
            'update'  => 'hr.employee-achievements.update',
            'destroy' => 'hr.employee-achievements.destroy',
        ])->except(['create', 'edit', 'show']);
        
        Route::post('/hr/employee-achievements/{achievement}/notify', [\App\Http\Controllers\HR\EmployeeAchievementController::class, 'notifyForSignature'])->name('hr.employee-achievements.notify');
        Route::post('/hr/employee-achievements/{achievement}/broadcast', [\App\Http\Controllers\HR\EmployeeAchievementController::class, 'broadcast'])->name('hr.employee-achievements.broadcast');
        Route::get('/hr/employee-achievements/{achievement}/certificate', [\App\Http\Controllers\HR\EmployeeAchievementController::class, 'certificate'])->name('hr.employee-achievements.certificate');
    });

    // لا نضع صلاحية مخصصة هنا ليتمكن كل موظف من رؤية إنجازاته بمجرد تسجيل الدخول
    Route::get('/hr/my-achievements', [\App\Http\Controllers\HR\MyAchievementController::class, 'index'])->name('hr.my-achievements');
    Route::post('/hr/my-achievements/{achievement}/sign', [\App\Http\Controllers\HR\MyAchievementController::class, 'sign'])->name('hr.my-achievements.sign');



    // ── Shifts ──
    Route::middleware('permission:إدارة الشفتات')->group(function () {
        Route::get('/hr/shifts', [\App\Http\Controllers\HR\ShiftController::class, 'index'])->name('hr.shifts');
        Route::post('/hr/shifts', [\App\Http\Controllers\HR\ShiftController::class, 'store'])->name('hr.shifts.store');
        Route::put('/hr/shifts/{shift}', [\App\Http\Controllers\HR\ShiftController::class, 'update'])->name('hr.shifts.update');
        Route::delete('/hr/shifts/{shift}', [\App\Http\Controllers\HR\ShiftController::class, 'destroy'])->name('hr.shifts.destroy');
    });

    // ── Holidays & Leaves ──
    Route::middleware('permission:إدارة الموظفين')->group(function () {
        Route::post('/hr/holidays/bulk-delete', [\App\Http\Controllers\HR\HolidayController::class, 'bulkDestroy'])->name('hr.holidays.bulk-destroy');
        Route::resource('/hr/holidays', \App\Http\Controllers\HR\HolidayController::class)->names([
            'index'   => 'hr.holidays',
            'store'   => 'hr.holidays.store',
            'update'  => 'hr.holidays.update',
            'destroy' => 'hr.holidays.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::resource('/hr/leaves', \App\Http\Controllers\HR\LeaveController::class)->names([
            'index'   => 'hr.leaves',
            'store'   => 'hr.leaves.store',
            'update'  => 'hr.leaves.update',
            'destroy' => 'hr.leaves.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::resource('/hr/leave-types', \App\Http\Controllers\HR\LeaveTypeController::class)->names([
            'index'   => 'hr.leave-types',
            'store'   => 'hr.leave-types.store',
            'update'  => 'hr.leave-types.update',
            'destroy' => 'hr.leave-types.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::get('/hr/leave-balances', [\App\Http\Controllers\HR\LeaveBalanceController::class, 'index'])->name('hr.leave-balances');
        Route::post('/hr/leave-balances', [\App\Http\Controllers\HR\LeaveBalanceController::class, 'store'])->name('hr.leave-balances.store');
        Route::post('/hr/leave-balances/generate', [\App\Http\Controllers\HR\LeaveBalanceController::class, 'generate'])->name('hr.leave-balances.generate');
        Route::delete('/hr/leave-balances/{leaveBalance}', [\App\Http\Controllers\HR\LeaveBalanceController::class, 'destroy'])->name('hr.leave-balances.destroy');
    });

    // ── Attendance ──
    Route::middleware('permission:إدارة الحضور والانصراف|تقارير شؤون الموظفين والـ HR')->group(function () {
        Route::get('/hr/reports/teacher-absences', [\App\Http\Controllers\HR\AttendanceController::class, 'teacherAbsencesReport'])->name('hr.reports.teacher-absences');
        Route::get('/hr/reports/teacher-absences/pdf', [\App\Http\Controllers\HR\AttendanceController::class, 'downloadTeacherAbsencesPdf'])->name('hr.reports.teacher-absences.pdf');
    });

    Route::middleware('permission:إدارة الحضور والانصراف')->group(function () {
        Route::get('/hr/attendance', [\App\Http\Controllers\HR\AttendanceController::class, 'index'])->name('hr.attendance');
        Route::get('/hr/attendance/report', [\App\Http\Controllers\HR\AttendanceController::class, 'report'])->name('hr.attendance.report');
        Route::get('/hr/attendance/employee-report/{employeeId}', [\App\Http\Controllers\Api\AttendanceApiController::class, 'employeeReport'])->name('hr.attendance.employee-report');
        Route::post('/hr/attendance', [\App\Http\Controllers\HR\AttendanceController::class, 'store'])->name('hr.attendance.store');
        Route::post('/hr/attendance/bulk-update', [\App\Http\Controllers\HR\AttendanceController::class, 'bulkUpdate'])->name('hr.attendance.bulk-update');
        Route::put('/hr/attendance/{attendance}', [\App\Http\Controllers\HR\AttendanceController::class, 'update'])->name('hr.attendance.update');
    });

    // ── Administrative Appraisals ──
    Route::middleware('permission:إدارة التقييمات الإدارية')->group(function () {
        Route::resource('/hr/appraisals/templates', \App\Http\Controllers\HR\AppraisalTemplateController::class)->names([
            'index'   => 'hr.appraisals.templates.index',
            'store'   => 'hr.appraisals.templates.store',
            'update'  => 'hr.appraisals.templates.update',
            'destroy' => 'hr.appraisals.templates.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::resource('/hr/appraisals/cycles', \App\Http\Controllers\HR\AppraisalCycleController::class)->names([
            'index'   => 'hr.appraisals.cycles.index',
            'store'   => 'hr.appraisals.cycles.store',
            'update'  => 'hr.appraisals.cycles.update',
            'destroy' => 'hr.appraisals.cycles.destroy',
        ])->except(['create', 'edit', 'show']);

        Route::post('/hr/appraisals/{appraisal}/approve-hr', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'approveHr'])->name('hr.appraisals.approve-hr');
        Route::post('/hr/appraisals/generate', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'generate'])->name('hr.appraisals.generate');
        Route::post('/hr/appraisals/quick-create', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'quickCreate'])->name('hr.appraisals.quick-create');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/hr/appraisals/dashboard', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'dashboard'])->name('hr.appraisals.dashboard');
        Route::get('/hr/appraisals/report', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'report'])->name('hr.appraisals.report');
        Route::get('/hr/appraisals/report/pdf', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'downloadPdf'])->name('hr.appraisals.report.pdf');
        Route::get('/hr/appraisals', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'index'])->name('hr.appraisals.index');
        Route::post('/hr/appraisals', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'store'])->name('hr.appraisals.store');
        Route::get('/hr/appraisals/{appraisal}', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'show'])->name('hr.appraisals.show');
        Route::get('/hr/appraisals/{appraisal}/pdf', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'downloadSinglePdf'])->name('hr.appraisals.single.pdf');
        Route::post('/hr/appraisals/{appraisal}/submit-self', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'submitSelf'])->name('hr.appraisals.submit-self');
        Route::post('/hr/appraisals/{appraisal}/submit-manager', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'submitManager'])->name('hr.appraisals.submit-manager');
        Route::post('/hr/appraisals/{appraisal}/return', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'returnAppraisal'])->name('hr.appraisals.return');
        Route::post('/hr/appraisals/{appraisal}/evaluators', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'addEvaluator'])->name('hr.appraisals.evaluators.store');
        Route::delete('/hr/appraisals/{appraisal}/evaluators/{evaluator}', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'removeEvaluator'])->name('hr.appraisals.evaluators.destroy');
        Route::post('/hr/appraisals/{appraisal}/scores/{score}/goals', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'storeGoal'])->name('hr.appraisals.goals.store');
        Route::put('/hr/appraisals/{appraisal}/goals/{goal}/progress', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'updateGoalProgress'])->name('hr.appraisals.goals.progress');
        Route::delete('/hr/appraisals/{appraisal}/goals/{goal}', [\App\Http\Controllers\HR\EmployeeAppraisalController::class, 'destroyGoal'])->name('hr.appraisals.goals.destroy');
    });

    // ── Reports ──
    Route::middleware('permission:إدارة قوالب التقارير')->group(function () {
        Route::resource('/hr/reports/templates', \App\Http\Controllers\HR\ReportTemplateController::class)->names([
            'index'   => 'reports.templates',
            'store'   => 'reports.templates.store',
            'update'  => 'reports.templates.update',
            'destroy' => 'reports.templates.destroy',
        ])->except(['create', 'show', 'edit']);

        Route::put('/hr/reports/templates/{template}/fields', [\App\Http\Controllers\HR\ReportTemplateController::class, 'updateFields'])->name('reports.templates.fields.update');

    });

    // My Reports (Employee Side) - Accessible to all authenticated users
    Route::get('/hr/reports/my-reports', [\App\Http\Controllers\HR\MyReportController::class, 'index'])->name('hr.reports.my-reports.index');
    Route::get('/hr/reports/my-reports/create/{template}', [\App\Http\Controllers\HR\MyReportController::class, 'create'])->name('hr.reports.my-reports.create');
    Route::post('/hr/reports/my-reports/{template}', [\App\Http\Controllers\HR\MyReportController::class, 'store'])->name('hr.reports.my-reports.store');
    Route::get('/hr/reports/my-reports/show/{report}', [\App\Http\Controllers\HR\MyReportController::class, 'show'])->name('hr.reports.my-reports.show');
    Route::delete('/hr/reports/my-reports/{report}', [\App\Http\Controllers\HR\MyReportController::class, 'destroy'])->name('hr.reports.my-reports.destroy');

    Route::middleware('permission:إدارة التقارير')->group(function () {
        Route::get('/hr/reports', [\App\Http\Controllers\HR\ReportController::class, 'index'])->name('reports.index');
        Route::get('/hr/reports/template/{template}', [\App\Http\Controllers\HR\ReportController::class, 'showTemplate'])->name('reports.submit.view');
        Route::post('/hr/reports/template/{template}', [\App\Http\Controllers\HR\ReportController::class, 'store'])->name('reports.store');
        Route::get('/hr/reports/{report}', [\App\Http\Controllers\HR\ReportController::class, 'show'])->name('reports.show');
        Route::post('/hr/reports/{report}/review', [\App\Http\Controllers\HR\ReportController::class, 'review'])->name('reports.review');
        Route::delete('/hr/reports/{report}', [\App\Http\Controllers\HR\ReportController::class, 'destroy'])->name('reports.destroy');
    });

    // ── Meetings ──
    Route::middleware('permission:عرض الاجتماعات|إدارة الاجتماعات|تقارير الاجتماعات والمجالس')->group(function () {
        Route::get('/meetings/report', [\App\Http\Controllers\HR\MeetingController::class, 'reportIndex'])->name('meetings.report');
        Route::get('/meetings/report/pdf', [\App\Http\Controllers\HR\MeetingController::class, 'reportPdf'])->name('meetings.report.pdf');
        Route::get('/meetings/report/{meeting}/pdf', [\App\Http\Controllers\HR\MeetingController::class, 'singleReportPdf'])->name('meetings.single-report.pdf');
    });
    Route::middleware('permission:إدارة الاجتماعات')->group(function () {
        Route::resource('/meetings', \App\Http\Controllers\HR\MeetingController::class)->names([
            'index'   => 'meetings.index',
            'store'   => 'meetings.store',
            'show'    => 'meetings.show',
            'update'  => 'meetings.update',
            'destroy' => 'meetings.destroy',
        ]);
        
        Route::post('/meetings/{meeting}/attendance', [\App\Http\Controllers\HR\MeetingController::class, 'updateAttendance'])->name('meetings.attendance');
        Route::post('/meetings/{meeting}/complete', [\App\Http\Controllers\HR\MeetingController::class, 'completeMeeting'])->name('meetings.complete');
        Route::post('/meetings/{meeting}/remind', [\App\Http\Controllers\HR\MeetingController::class, 'remindParticipants'])->name('meetings.remind');
        Route::post('/meetings/{meeting}/attachments', [\App\Http\Controllers\HR\MeetingController::class, 'uploadAttachment'])->name('meetings.attachments.store');
        Route::delete('/meetings/{meeting}/attachments/{index}', [\App\Http\Controllers\HR\MeetingController::class, 'deleteAttachment'])->name('meetings.attachments.destroy');
    });

    // ── Employee Requests (Specialist & Direct Manager Workflow) ──
    Route::get('/hr/requests', [\App\Http\Controllers\HR\EmployeeRequestController::class, 'index'])->name('hr.requests.index');
    Route::post('/hr/requests/{employeeRequest}/review', [\App\Http\Controllers\HR\EmployeeRequestController::class, 'review'])->name('hr.requests.review');

    // Employee side - accessible to all authenticated users with an employee record
    Route::get('/hr/my-requests', [\App\Http\Controllers\HR\EmployeeRequestController::class, 'myRequests'])->name('hr.my-requests.index');
    Route::post('/hr/my-requests', [\App\Http\Controllers\HR\EmployeeRequestController::class, 'store'])->name('hr.my-requests.store');
    
    // ── Reports Center (Granular Specialty-Based Permissions) ──
    Route::middleware(\App\Support\ReportCenterPermissions::anyCenterAccessMiddleware())->group(function () {
        Route::get('/reports-center', [\App\Http\Controllers\Admin\ReportCenterController::class, 'index'])->name('reports.center');
    });

    Route::middleware('permission:' . \App\Support\ReportCenterPermissions::USE_CUSTOM_BUILDER)->group(function () {
        Route::get('/reports-center/custom', [\App\Http\Controllers\Admin\ReportCenterController::class, 'customBuilder'])->name('reports.custom');
        Route::post('/reports-center/custom/generate', [\App\Http\Controllers\Admin\ReportCenterController::class, 'generateCustomReport'])->name('reports.custom.generate');
        Route::post('/reports-center/custom/pdf', [\App\Http\Controllers\Admin\ReportCenterController::class, 'downloadCustomReportPdf'])->name('reports.custom.pdf');
        Route::post('/reports-center/templates', [\App\Http\Controllers\Admin\ReportCenterController::class, 'storeSavedTemplate'])->name('reports.templates.store');
        Route::delete('/reports-center/templates/{template}', [\App\Http\Controllers\Admin\ReportCenterController::class, 'deleteSavedTemplate'])->name('reports.templates.destroy');
    });

    Route::middleware('permission:' . \App\Support\ReportCenterPermissions::MANAGE_DESIGN)->group(function () {
        Route::get('/reports-center/design-settings', [\App\Http\Controllers\Admin\ReportDesignSettingsController::class, 'index'])->name('reports.design-settings');
        Route::post('/reports-center/design-settings', [\App\Http\Controllers\Admin\ReportDesignSettingsController::class, 'update'])->name('reports.design-settings.update');
    });

    // ── Clinic Routes ──
    Route::middleware('permission:إدارة العيادة|تقارير العيادة المدرسية')->prefix('clinic')->name('clinic.')->group(function () {
        Route::get('/report', [\App\Http\Controllers\Clinic\ClinicController::class, 'report'])->name('report');
        Route::get('/report/pdf', [\App\Http\Controllers\Clinic\ClinicController::class, 'downloadClinicReportPdf'])->name('report.pdf');
    });

    Route::middleware('permission:إدارة العيادة')->prefix('clinic')->name('clinic.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Clinic\ClinicController::class, 'index'])->name('index');
        Route::get('/search-students', [\App\Http\Controllers\Clinic\ClinicController::class, 'searchStudents'])->name('search-students');
        
        // Medical Records
        Route::get('/students/{student}/medical-record', [\App\Http\Controllers\Clinic\MedicalRecordController::class, 'show'])->name('records.show');
        Route::post('/students/{student}/medical-record', [\App\Http\Controllers\Clinic\MedicalRecordController::class, 'update'])->name('records.update');
        
        // Visits
        Route::get('/visits/create', [\App\Http\Controllers\Clinic\VisitController::class, 'create'])->name('visits.create');
        Route::post('/visits', [\App\Http\Controllers\Clinic\VisitController::class, 'store'])->name('visits.store');
        Route::get('/visits/{visit}', [\App\Http\Controllers\Clinic\VisitController::class, 'show'])->name('visits.show');
        Route::get('/visits/{visit}/edit', [\App\Http\Controllers\Clinic\VisitController::class, 'edit'])->name('visits.edit');
        Route::put('/visits/{visit}', [\App\Http\Controllers\Clinic\VisitController::class, 'update'])->name('visits.update');
        Route::delete('/visits/{visit}', [\App\Http\Controllers\Clinic\VisitController::class, 'destroy'])->name('visits.destroy');
    });

    // ── Student Financial System Routes ──
    Route::prefix('finance')->name('finance.')->group(function () {
        // Dashboard
        Route::get('/', [\App\Http\Controllers\Finance\FinanceDashboardController::class, 'index'])
            ->middleware('permission:عرض لوحة المالية')
            ->name('dashboard');

        // Settings, Fee Types, Fee Structures, Installment Plans & Discount Rules
        Route::middleware('permission:عرض إعدادات النظام المالي|إدارة إعدادات الرسوم والخطط')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'index'])->name('settings.index');
            Route::post('/fee-plans/simulate', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'simulatePlan'])->name('fee-plans.simulate');
            Route::get('/fee-plans/guide/pdf', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'feePlanGuidePdf'])->name('fee-plans.guide.pdf');
            Route::post('/discount-plans/simulate', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'simulateDiscountPlan'])->name('discount-plans.simulate');
            Route::get('/discount-plans/policy/pdf', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'discountPolicyPdf'])->name('discount-plans.policy.pdf');
        });

        Route::put('/settings', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateSettings'])
            ->middleware('permission:تعديل الإعدادات العامة والبنوك|إدارة إعدادات الرسوم والخطط')
            ->name('settings.update');

        Route::post('/settings/clone-year', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'cloneYear'])
            ->middleware('permission:نسخ إعدادات وخطط السنة الدراسية|إدارة إعدادات الرسوم والخطط')
            ->name('settings.clone-year');

        Route::middleware('permission:إدارة بنود الرسوم ومصفوفة التسعير|إدارة إعدادات الرسوم والخطط')->group(function () {
            Route::post('/fee-types', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeFeeType'])->name('fee-types.store');
            Route::put('/fee-types/{feeType}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateFeeType'])->name('fee-types.update');
            Route::delete('/fee-types/{feeType}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyFeeType'])->name('fee-types.destroy');

            Route::post('/fee-structures', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeFeeStructure'])->name('fee-structures.store');
            Route::post('/fee-structures/matrix', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'saveMatrix'])->name('fee-structures.matrix');
            Route::put('/fee-structures/{feeStructure}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateFeeStructure'])->name('fee-structures.update');
            Route::delete('/fee-structures/{feeStructure}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyFeeStructure'])->name('fee-structures.destroy');
        });

        Route::middleware('permission:إدارة خطط الرسوم والأقساط|إدارة إعدادات الرسوم والخطط')->group(function () {
            Route::post('/fee-plans', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeFeePlan'])->name('fee-plans.store');
            Route::put('/fee-plans/{feePlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateFeePlan'])->name('fee-plans.update');
            Route::delete('/fee-plans/{feePlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyFeePlan'])->name('fee-plans.destroy');

            Route::post('/installment-plans', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeInstallmentPlan'])->name('installment-plans.store');
            Route::put('/installment-plans/{installmentPlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateInstallmentPlan'])->name('installment-plans.update');
            Route::delete('/installment-plans/{installmentPlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyInstallmentPlan'])->name('installment-plans.destroy');
        });

        Route::middleware('permission:إدارة قواعد وخطط الخصومات|إدارة إعدادات الرسوم والخطط')->group(function () {
            Route::post('/discount-rules', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeDiscountRule'])->name('discount-rules.store');
            Route::put('/discount-rules/{discountRule}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateDiscountRule'])->name('discount-rules.update');
            Route::delete('/discount-rules/{discountRule}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyDiscountRule'])->name('discount-rules.destroy');

            Route::post('/discount-plans', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'storeDiscountPlan'])->name('discount-plans.store');
            Route::put('/discount-plans/{discountPlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'updateDiscountPlan'])->name('discount-plans.update');
            Route::delete('/discount-plans/{discountPlan}', [\App\Http\Controllers\Finance\FinanceSettingsController::class, 'destroyDiscountPlan'])->name('discount-plans.destroy');
        });

        // Student Invoices & Financial Profile
        Route::middleware('permission:عرض فواتير الطلاب')->group(function () {
            Route::get('/invoices', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'index'])->name('invoices.index');
            Route::get('/students/{student}', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'showStudent'])->name('students.show');
        });

        Route::middleware('permission:طباعة وتصدير الفواتير وكشف حساب الطالب|عرض فواتير الطلاب')->group(function () {
            Route::get('/invoices/export-csv', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'exportCsv'])->name('invoices.export-csv');
            Route::get('/invoices/{invoice}/pdf', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'pdf'])->name('invoices.pdf');
            Route::get('/students/{student}/statement/pdf', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'statementPdf'])->name('students.statement.pdf');
        });

        Route::middleware('permission:إصدار وتعديل الفواتير')->group(function () {
            Route::post('/invoices', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'store'])->name('invoices.store');
            Route::post('/invoices/bulk', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'bulkGenerate'])->name('invoices.bulk');
        });

        Route::post('/invoices/{invoice}/cancel', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'cancel'])
            ->middleware('permission:إلغاء فواتير الطلاب')
            ->name('invoices.cancel');

        // Tuition Assessment & Billing Batches
        Route::middleware('permission:إنزال الرسوم الدراسية الجماعي|إصدار وتعديل الفواتير')->group(function () {
            Route::get('/billing', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'index'])->name('billing.index');
            Route::get('/billing/unbilled/csv', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'unbilledCsv'])->name('billing.unbilled.csv');
            Route::post('/billing/preview', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'preview'])->name('billing.preview');
            Route::post('/billing/execute', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'execute'])->name('billing.execute');
            Route::get('/billing/batches/{batch}/pdf', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'batchPdf'])->name('billing.batches.pdf');
        });

        Route::post('/billing/batches/{batch}/reverse', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'reverse'])
            ->middleware('permission:عكس دفعات إنزال الرسوم')
            ->name('billing.batches.reverse');

        Route::post('/billing/batches/{batch}/notify', [\App\Http\Controllers\Finance\FinanceBillingController::class, 'notify'])
            ->middleware('permission:إرسال إشعارات دفعات الفوترة')
            ->name('billing.batches.notify');

        Route::post('/invoices/{invoice}/discounts', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'addDiscount'])
            ->middleware('permission:طلب خصم لطالب|إدارة واعتماد الخصومات والمنح|إصدار وتعديل الفواتير')
            ->name('invoices.discounts.store');

        Route::post('/discounts/{discount}/revoke', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'revokeDiscount'])
            ->middleware('permission:عكس خصم معتمد')
            ->name('discounts.revoke');

        Route::middleware('permission:إدارة الحجب المالي للنتائج')->group(function () {
            Route::post('/enrollments/{enrollment}/override', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'grantHoldOverride'])->name('enrollments.override.grant');
            Route::delete('/enrollments/{enrollment}/override', [\App\Http\Controllers\Finance\StudentInvoiceController::class, 'revokeHoldOverride'])->name('enrollments.override.revoke');
        });

        // Fee Increase & Decrease Engine
        Route::middleware('permission:رفع وخفض الرسوم الدراسية')->group(function () {
            Route::get('/fee-adjustments', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'index'])->name('fee-adjustments.index');
            Route::post('/fee-adjustments/preview', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'preview'])->name('fee-adjustments.preview');
            Route::post('/fee-adjustments/execute', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'execute'])->name('fee-adjustments.execute');
            Route::get('/fee-adjustments/{batch}/items', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'items'])->name('fee-adjustments.items');
            Route::get('/fee-adjustments/{batch}/csv', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'exportCsv'])->name('fee-adjustments.csv');
            Route::get('/fee-adjustments/{batch}/pdf', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'batchPdf'])->name('fee-adjustments.pdf');
        });

        Route::post('/fee-adjustments/{batch}/reverse', [\App\Http\Controllers\Finance\FinanceFeeAdjustmentController::class, 'reverse'])
            ->middleware('permission:عكس دفعات رفع وخفض الرسوم')
            ->name('fee-adjustments.reverse');

        // Payments & Receipts
        Route::middleware('permission:تحصيل وتسجيل سندات القبض|عرض فواتير الطلاب')->group(function () {
            Route::get('/payments', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/{payment}/pdf', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'receiptPdf'])->name('payments.pdf');
            Route::get('/payments/{payment}/thermal', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'thermalReceiptPdf'])->name('payments.thermal');
        });

        Route::post('/payments', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'store'])
            ->middleware('permission:تحصيل وتسجيل سندات القبض')
            ->name('payments.store');

        Route::middleware('permission:تعديل وحذف مسودات السندات|تحصيل وتسجيل سندات القبض')->group(function () {
            Route::put('/payments/{payment}/draft', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'updateDraft'])->name('payments.draft.update');
            Route::delete('/payments/{payment}/draft', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'destroyDraft'])->name('payments.draft.destroy');
        });

        Route::post('/payments/parent-bulk', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'storeParentBulk'])
            ->middleware('permission:التحصيل الجماعي لولي الأمر|تحصيل وتسجيل سندات القبض')
            ->name('payments.parent-bulk');

        Route::middleware('permission:ترحيل السندات وإقفال الصندوق')->group(function () {
            Route::post('/payments/{payment}/post', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'postSingle'])->name('payments.post');
            Route::post('/payments/post-batch', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'postBatch'])->name('payments.post-batch');
        });

        Route::post('/payments/close-cashbox', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'closeCashbox'])
            ->middleware('permission:إقفال الصندوق اليومي')
            ->name('payments.close-cashbox');

        Route::middleware('permission:مراقبة وتعديل تواريخ السندات')->group(function () {
            Route::get('/payments/date-monitor', [\App\Http\Controllers\Finance\FinanceVoucherDateController::class, 'index'])->name('payments.date-monitor.index');
            Route::get('/payments/date-monitor/pdf', [\App\Http\Controllers\Finance\FinanceVoucherDateController::class, 'auditPdf'])->name('payments.date-monitor.pdf');
            Route::get('/payments/date-monitor/csv', [\App\Http\Controllers\Finance\FinanceVoucherDateController::class, 'exportCsv'])->name('payments.date-monitor.csv');
        });

        Route::middleware('permission:تعديل تواريخ السندات')->group(function () {
            Route::post('/payments/{payment}/change-date', [\App\Http\Controllers\Finance\FinanceVoucherDateController::class, 'changeDate'])->name('payments.change-date');
            Route::post('/payments/bulk-change-date', [\App\Http\Controllers\Finance\FinanceVoucherDateController::class, 'bulkChangeDate'])->name('payments.bulk-change-date');
        });

        Route::get('/payments/batches/{batch}/pdf', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'batchPdf'])
            ->middleware('permission:ترحيل السندات وإقفال الصندوق|إقفال الصندوق اليومي|عرض التقارير المالية')
            ->name('payments.batches.pdf');

        Route::post('/payments/refund', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'storeRefund'])
            ->middleware('permission:إصدار سندات الاسترداد|إلغاء واسترداد السندات')
            ->name('payments.refund');

        Route::post('/payments/{payment}/void', [\App\Http\Controllers\Finance\StudentPaymentController::class, 'void'])
            ->middleware('permission:إلغاء سندات القبض|إلغاء واسترداد السندات')
            ->name('payments.void');

        // Transfer Vouchers (Remaining Fees & Paid Amounts)
        Route::post('/transfers/preview', [\App\Http\Controllers\Finance\FinanceTransferVoucherController::class, 'preview'])
            ->middleware('permission:إصدار سندات تحويل الرسوم المتبقية|إصدار سندات تحويل المبالغ المدفوعة')
            ->name('transfers.preview');
        Route::post('/transfers/remaining-fees', [\App\Http\Controllers\Finance\FinanceTransferVoucherController::class, 'storeRemainingFees'])
            ->middleware('permission:إصدار سندات تحويل الرسوم المتبقية')
            ->name('transfers.remaining-fees.store');
        Route::post('/transfers/paid-amount', [\App\Http\Controllers\Finance\FinanceTransferVoucherController::class, 'storePaidAmount'])
            ->middleware('permission:إصدار سندات تحويل المبالغ المدفوعة')
            ->name('transfers.paid-amount.store');
        Route::post('/transfers/{transfer}/reverse', [\App\Http\Controllers\Finance\FinanceTransferVoucherController::class, 'reverse'])
            ->middleware('permission:عكس سندات التحويل')
            ->name('transfers.reverse');
        Route::get('/transfers/{transfer}/pdf', [\App\Http\Controllers\Finance\FinanceTransferVoucherController::class, 'pdf'])
            ->middleware('permission:عرض فواتير الطلاب|إصدار سندات تحويل الرسوم المتبقية|إصدار سندات تحويل المبالغ المدفوعة')
            ->name('transfers.pdf');

        // Voucher Review Inspection & Release
        Route::middleware('permission:فحص ومراجعة السندات')->prefix('voucher-review')->name('voucher-review.')->group(function () {
            Route::post('/mark-reviewed', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'markReviewed'])->name('mark-reviewed');
            Route::post('/flag', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'flag'])->name('flag');
            Route::post('/bulk-review', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'bulkReview'])->name('bulk-review');
        });
        Route::middleware('permission:تحرير مراجعة السندات')->prefix('voucher-review')->name('voucher-review.')->group(function () {
            Route::post('/release', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'release'])->name('release');
            Route::post('/bulk-release', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'bulkRelease'])->name('bulk-release');
        });
        Route::get('/voucher-review/audit/pdf', [\App\Http\Controllers\Finance\FinanceVoucherReviewController::class, 'auditPdf'])
            ->middleware('permission:فحص ومراجعة السندات|تحرير مراجعة السندات')
            ->name('voucher-review.audit.pdf');

        // Voucher Diagnostics: Errors, Duplicates & Different Payment Items
        Route::middleware('permission:فحص أخطاء وتشخيص السندات|فحص ومراجعة السندات|عرض التقارير المالية')
            ->prefix('voucher-diagnostics')
            ->name('voucher-diagnostics.')
            ->group(function () {
                Route::get('/errors/pdf', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'errorsPdf'])->name('errors.pdf');
                Route::get('/errors/csv', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'errorsCsv'])->name('errors.csv');
                Route::get('/duplicates/pdf', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'duplicatesPdf'])->name('duplicates.pdf');
                Route::get('/duplicates/csv', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'duplicatesCsv'])->name('duplicates.csv');
                Route::get('/different-items/pdf', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'differentItemsPdf'])->name('different-items.pdf');
                Route::get('/different-items/csv', [\App\Http\Controllers\Finance\FinanceVoucherDiagnosticsController::class, 'differentItemsCsv'])->name('different-items.csv');
            });

        // Approvals (Bank Transfers & Discounts)
        Route::middleware('permission:مراجعة واعتماد التحويلات البنكية|إدارة واعتماد الخصومات والمنح')->group(function () {
            Route::get('/approvals', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'index'])->name('approvals.index');
            Route::get('/approvals/export/csv', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'exportCsv'])->name('approvals.export.csv');
        });

        Route::middleware('permission:مراجعة واعتماد التحويلات البنكية')->group(function () {
            Route::post('/approvals/transfers/bulk-approve', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'bulkApproveTransfers'])->name('approvals.transfers.bulk-approve');
            Route::post('/approvals/transfers/{submission}/approve', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'approveTransfer'])->name('approvals.transfers.approve');
            Route::post('/approvals/transfers/{submission}/reject', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'rejectTransfer'])->name('approvals.transfers.reject');
        });

        Route::middleware('permission:إدارة واعتماد الخصومات والمنح')->group(function () {
            Route::post('/approvals/discounts/bulk-approve', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'bulkApproveDiscounts'])->name('approvals.discounts.bulk-approve');
            Route::post('/approvals/discounts/{discount}/approve', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'approveDiscount'])->name('approvals.discounts.approve');
            Route::post('/approvals/discounts/{discount}/reject', [\App\Http\Controllers\Finance\FinanceApprovalController::class, 'rejectDiscount'])->name('approvals.discounts.reject');
        });

        // Sponsors & Scholarships
        Route::middleware('permission:عرض الجهات المانحة وكشوفاتها|إدارة الجهات المانحة والمنح الدراسية|عرض التقارير المالية')->prefix('sponsors')->name('sponsors.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'index'])->name('index');
            Route::get('/summary/pdf', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'summaryPdf'])->name('summary.pdf');
            Route::get('/summary/csv', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'summaryCsv'])->name('summary.csv');
            Route::get('/{sponsor}/detailed/pdf', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'detailedPdf'])->name('detailed.pdf');
            Route::get('/{sponsor}/detailed/csv', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'detailedCsv'])->name('detailed.csv');
            Route::get('/{sponsor}/students-list/pdf', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'studentsListPdf'])->name('students-list.pdf');
            Route::get('/payments/{payment}/pdf', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'receiptPdf'])->name('payments.pdf');
        });

        Route::middleware('permission:إدارة الجهات المانحة والمنح الدراسية')->prefix('sponsors')->name('sponsors.')->group(function () {
            Route::post('/', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'storeSponsor'])->name('store');
            Route::put('/{sponsor}', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'updateSponsor'])->name('update');
            Route::post('/{sponsor}/toggle', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'toggleSponsor'])->name('toggle');
        });

        Route::middleware('permission:ربط الطلاب بالمنح وتعليقها وإلغاؤها|إدارة الجهات المانحة والمنح الدراسية')->prefix('sponsors')->name('sponsors.')->group(function () {
            Route::post('/assign-student', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'assignStudent'])->name('assign-student');
            Route::post('/bulk-assign', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'bulkAssignStudents'])->name('bulk-assign');
            Route::post('/sponsorships/{sponsorship}/toggle-suspend', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'toggleSuspend'])->name('sponsorships.toggle-suspend');
            Route::post('/sponsorships/{sponsorship}/cancel', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'cancelSponsorship'])->name('sponsorships.cancel');
        });

        Route::middleware('permission:تحصيل وإلغاء دفعات الجهات المانحة|إدارة الجهات المانحة والمنح الدراسية')->prefix('sponsors')->name('sponsors.')->group(function () {
            Route::post('/{sponsor}/payments', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'storePayment'])->name('payments.store');
            Route::post('/payments/{payment}/void', [\App\Http\Controllers\Finance\FinanceSponsorController::class, 'voidPayment'])->name('payments.void');
        });

        // Reports & Exports
        Route::get('/reports', [\App\Http\Controllers\Finance\FinanceReportController::class, 'index'])
            ->middleware('permission:عرض التقارير المالية')
            ->name('reports.index');

        Route::post('/reports/aging/remind', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remindOverdue'])
            ->middleware('permission:إرسال تذكيرات السداد للمتأخرين وغير المسددين')
            ->name('reports.aging.remind');

        Route::post('/reports/non-payers/remind', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remindNonPayers'])
            ->middleware('permission:إرسال تذكيرات السداد للمتأخرين وغير المسددين')
            ->name('reports.non-payers.remind');

        Route::post('/reports/revenue-budgets', [\App\Http\Controllers\Finance\FinanceReportController::class, 'saveRevenueBudgets'])
            ->middleware('permission:إدارة الموازنات التقديرية للإيرادات')
            ->name('reports.revenue-budgets.save');

        Route::middleware('permission:تصدير التقارير المالية')->group(function () {
            Route::get('/reports/excel-meta', [\App\Http\Controllers\Finance\FinanceReportController::class, 'excelMeta'])->name('reports.excel-meta');
            Route::get('/reports/general/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportGeneralCsv'])->name('reports.general.csv');
            Route::get('/reports/general/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'generalPdf'])->name('reports.general.pdf');
            Route::get('/reports/revenue-budget/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportRevenueBudgetCsv'])->name('reports.revenue-budget.csv');
            Route::get('/reports/revenue-budget/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'revenueBudgetPdf'])->name('reports.revenue-budget.pdf');
            Route::get('/reports/cashflow-budget/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportCashFlowBudgetCsv'])->name('reports.cashflow-budget.csv');
            Route::get('/reports/cashflow-budget/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'cashFlowBudgetPdf'])->name('reports.cashflow-budget.pdf');
            Route::get('/reports/discounts-budget/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDiscountsBudgetCsv'])->name('reports.discounts-budget.csv');
            Route::get('/reports/discounts-budget/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'discountsBudgetPdf'])->name('reports.discounts-budget.pdf');
            Route::get('/reports/discounts/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDiscountsCsv'])->name('reports.discounts.csv');
            Route::get('/reports/discounts/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'discountsPdf'])->name('reports.discounts.pdf');
            Route::get('/reports/discounts-summary/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDiscountsSummaryCsv'])->name('reports.discounts-summary.csv');
            Route::get('/reports/discounts-summary/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'discountsSummaryPdf'])->name('reports.discounts-summary.pdf');
            Route::get('/reports/discounts-fixed/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportFixedDiscountsCsv'])->name('reports.discounts-fixed.csv');
            Route::get('/reports/discounts-fixed/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'fixedDiscountsPdf'])->name('reports.discounts-fixed.pdf');
            Route::get('/reports/discounts-percentage/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportPercentageDiscountsCsv'])->name('reports.discounts-percentage.csv');
            Route::get('/reports/discounts-percentage/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'percentageDiscountsPdf'])->name('reports.discounts-percentage.pdf');
            Route::get('/reports/discounts-variances/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportPercentageVariancesCsv'])->name('reports.discounts-variances.csv');
            Route::get('/reports/discounts-variances/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'percentageVariancesPdf'])->name('reports.discounts-variances.pdf');
            Route::get('/reports/discounts-digest-summary/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDiscountsDigestSummaryCsv'])->name('reports.discounts-digest-summary.csv');
            Route::get('/reports/discounts-digest-summary/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'discountsDigestSummaryPdf'])->name('reports.discounts-digest-summary.pdf');
            Route::get('/reports/discounts-digest-detailed/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDiscountsDigestDetailedCsv'])->name('reports.discounts-digest-detailed.csv');
            Route::get('/reports/discounts-digest-detailed/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'discountsDigestDetailedPdf'])->name('reports.discounts-digest-detailed.pdf');
            Route::get('/reports/students-without-discounts/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportStudentsWithoutDiscountsCsv'])->name('reports.students-without-discounts.csv');
            Route::get('/reports/students-without-discounts/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'studentsWithoutDiscountsPdf'])->name('reports.students-without-discounts.pdf');
            Route::get('/reports/branches-comparison/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportBranchesComparisonCsv'])->name('reports.branches-comparison.csv');
            Route::get('/reports/branches-comparison/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'branchesComparisonPdf'])->name('reports.branches-comparison.pdf');
            Route::get('/reports/voided-refunds/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportVoidedRefundsCsv'])->name('reports.voided-refunds.csv');
            Route::get('/reports/voided-refunds/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'voidedRefundsPdf'])->name('reports.voided-refunds.pdf');
            Route::get('/reports/transfers/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportTransfersCsv'])->name('reports.transfers.csv');
            Route::get('/reports/transfers/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'transfersPdf'])->name('reports.transfers.pdf');
            Route::get('/reports/financial-holds/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportFinancialHoldsCsv'])->name('reports.financial-holds.csv');
            Route::get('/reports/financial-holds/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'financialHoldsPdf'])->name('reports.financial-holds.pdf');
            Route::get('/reports/batch-statements/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportBatchStatementsCsv'])->name('reports.batch-statements.csv');
            Route::get('/reports/batch-statements/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'batchStatementsPdf'])->name('reports.batch-statements.pdf');
            Route::get('/reports/credit-balances/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportCreditBalancesCsv'])->name('reports.credit-balances.csv');
            Route::get('/reports/credit-balances/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'creditBalancesPdf'])->name('reports.credit-balances.pdf');
            Route::get('/reports/collector-statement/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportCollectorStatementCsv'])->name('reports.collector-statement.csv');
            Route::get('/reports/collector-statement/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'collectorStatementPdf'])->name('reports.collector-statement.pdf');
            Route::get('/reports/bank-statement/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportBankStatementCsv'])->name('reports.bank-statement.csv');
            Route::get('/reports/bank-statement/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'bankStatementPdf'])->name('reports.bank-statement.pdf');
            Route::get('/reports/collection/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportCollectionCsv'])->name('reports.collection.csv');
            Route::get('/reports/aging/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportAgingCsv'])->name('reports.aging.csv');
            Route::get('/reports/non-payers/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportNonPayersCsv'])->name('reports.non-payers.csv');
            Route::get('/reports/movements/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportMovementsCsv'])->name('reports.movements.csv');
            Route::get('/reports/cashbox/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportCashboxCsv'])->name('reports.cashbox.csv');
            Route::get('/reports/by-paid/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportByPaidCsv'])->name('reports.by-paid.csv');
            Route::get('/reports/by-item/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportByFeeItemCsv'])->name('reports.by-item.csv');
            Route::get('/reports/tuition-details/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportDetailedTuitionCsv'])->name('reports.tuition-details.csv');
            Route::get('/reports/remaining/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportRemainingFeesCsv'])->name('reports.remaining.csv');
            Route::get('/reports/remaining-installments/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportRemainingInstallmentsCsv'])->name('reports.remaining-installments.csv');
            Route::get('/reports/remaining-by-parent/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportRemainingByParentCsv'])->name('reports.remaining-by-parent.csv');
            Route::get('/reports/remaining-parent-installments/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportRemainingParentInstallmentsCsv'])->name('reports.remaining-parent-installments.csv');
            Route::get('/reports/missing-fees/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportMissingFeesCsv'])->name('reports.missing-fees.csv');
            Route::get('/reports/parent-statement/{parent}/csv', [\App\Http\Controllers\Finance\FinanceReportController::class, 'exportParentStatementCsv'])->name('reports.parent-statement.csv');
            Route::get('/reports/collection/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'collectionPdf'])->name('reports.collection.pdf');
            Route::get('/reports/aging/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'agingPdf'])->name('reports.aging.pdf');
            Route::get('/reports/non-payers/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'nonPayersPdf'])->name('reports.non-payers.pdf');
            Route::get('/reports/movements/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'movementsPdf'])->name('reports.movements.pdf');
            Route::get('/reports/cashbox/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'cashboxPdf'])->name('reports.cashbox.pdf');
            Route::get('/reports/by-paid/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'byPaidPdf'])->name('reports.by-paid.pdf');
            Route::get('/reports/by-item/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'byFeeItemPdf'])->name('reports.by-item.pdf');
            Route::get('/reports/tuition-details/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'detailedTuitionPdf'])->name('reports.tuition-details.pdf');
            Route::get('/reports/remaining/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remainingFeesPdf'])->name('reports.remaining.pdf');
            Route::get('/reports/remaining-installments/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remainingInstallmentsPdf'])->name('reports.remaining-installments.pdf');
            Route::get('/reports/remaining-by-parent/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remainingByParentPdf'])->name('reports.remaining-by-parent.pdf');
            Route::get('/reports/remaining-parent-installments/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'remainingParentInstallmentsPdf'])->name('reports.remaining-parent-installments.pdf');
            Route::get('/reports/missing-fees/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'missingFeesPdf'])->name('reports.missing-fees.pdf');
            Route::get('/reports/parent-statement/{parent}/pdf', [\App\Http\Controllers\Finance\FinanceReportController::class, 'parentStatementPdf'])->name('reports.parent-statement.pdf');
        });
    });

    // ── Student Transportation Module ──
    Route::prefix('transport')->name('transport.')->group(function () {
        Route::middleware('permission:عرض لوحة النقل')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportDashboardController::class, 'index'])->name('dashboard');
            Route::get('/monitoring', [\App\Http\Controllers\Transport\TransportMonitoringController::class, 'index'])->name('monitoring.index');
        });

        Route::middleware('permission:إدارة مناطق النقل')->prefix('zones')->name('zones.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportZoneController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Transport\TransportZoneController::class, 'store'])->name('store');
            Route::put('/{zone}', [\App\Http\Controllers\Transport\TransportZoneController::class, 'update'])->name('update');
            Route::delete('/{zone}', [\App\Http\Controllers\Transport\TransportZoneController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('permission:إدارة الحافلات')->prefix('vehicles')->name('vehicles.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportVehicleController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Transport\TransportVehicleController::class, 'store'])->name('store');
            Route::put('/{vehicle}', [\App\Http\Controllers\Transport\TransportVehicleController::class, 'update'])->name('update');
            Route::delete('/{vehicle}', [\App\Http\Controllers\Transport\TransportVehicleController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('permission:إدارة السائقين والمشرفين')->prefix('staff')->name('staff.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportStaffController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Transport\TransportStaffController::class, 'store'])->name('store');
            Route::put('/{staff}', [\App\Http\Controllers\Transport\TransportStaffController::class, 'update'])->name('update');
            Route::delete('/{staff}', [\App\Http\Controllers\Transport\TransportStaffController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('permission:إدارة المسارات والمحطات')->prefix('routes')->name('routes.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportRouteController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Transport\TransportRouteController::class, 'store'])->name('store');
            Route::get('/{route}', [\App\Http\Controllers\Transport\TransportRouteController::class, 'show'])->name('show');
            Route::put('/{route}', [\App\Http\Controllers\Transport\TransportRouteController::class, 'update'])->name('update');
            Route::delete('/{route}', [\App\Http\Controllers\Transport\TransportRouteController::class, 'destroy'])->name('destroy');
            Route::post('/{route}/stops', [\App\Http\Controllers\Transport\TransportRouteController::class, 'storeStop'])->name('stops.store');
            Route::put('/{route}/stops/{stop}', [\App\Http\Controllers\Transport\TransportRouteController::class, 'updateStop'])->name('stops.update');
            Route::post('/{route}/stops/{stop}/move', [\App\Http\Controllers\Transport\TransportRouteController::class, 'moveStop'])->name('stops.move');
            Route::delete('/{route}/stops/{stop}', [\App\Http\Controllers\Transport\TransportRouteController::class, 'destroyStop'])->name('stops.destroy');
        });

        Route::middleware('permission:إدارة اشتراكات النقل')->prefix('subscriptions')->name('subscriptions.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'store'])->name('store');
            Route::post('/bulk', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'bulkStore'])->name('bulk');
            Route::put('/{subscription}', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'update'])->name('update');
            Route::post('/{subscription}/transfer', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'transfer'])->name('transfer');
            Route::post('/{subscription}/suspend', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'suspend'])->name('suspend');
            Route::post('/{subscription}/reactivate', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'reactivate'])->name('reactivate');
            Route::post('/{subscription}/cancel', [\App\Http\Controllers\Transport\TransportSubscriptionController::class, 'cancel'])->name('cancel');
        });

        Route::middleware('permission:إدارة الرحلات والتحضير')->prefix('trips')->name('trips.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportTripController::class, 'index'])->name('index');
            Route::post('/generate', [\App\Http\Controllers\Transport\TransportTripController::class, 'generate'])->name('generate');
            Route::get('/{trip}', [\App\Http\Controllers\Transport\TransportTripController::class, 'show'])->name('show');
            Route::post('/{trip}/start', [\App\Http\Controllers\Transport\TransportTripController::class, 'start'])->name('start');
            Route::post('/{trip}/attendance', [\App\Http\Controllers\Transport\TransportTripController::class, 'recordAttendance'])->name('attendance');
            Route::post('/{trip}/scan-qr', [\App\Http\Controllers\Transport\TransportTripController::class, 'scanQr'])->name('scan-qr');
            Route::post('/{trip}/drop-all-boarded', [\App\Http\Controllers\Transport\TransportTripController::class, 'dropAllBoarded'])->name('drop-all-boarded');
            Route::put('/{trip}/reassign', [\App\Http\Controllers\Transport\TransportTripController::class, 'reassign'])->name('reassign');
            Route::post('/{trip}/complete', [\App\Http\Controllers\Transport\TransportTripController::class, 'complete'])->name('complete');
            Route::post('/{trip}/cancel', [\App\Http\Controllers\Transport\TransportTripController::class, 'cancel'])->name('cancel');
        });

        Route::middleware('permission:عرض تقارير النقل')->prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Transport\TransportReportController::class, 'index'])->name('index');
        });

        Route::middleware('permission:تصدير تقارير النقل')->prefix('reports')->name('reports.')->group(function () {
            Route::get('/excel-data/{report}', [\App\Http\Controllers\Transport\TransportReportController::class, 'excelData'])->name('excel-data');
            Route::get('/roster/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportRosterCsv'])->name('roster.csv');
            Route::get('/occupancy/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportOccupancyCsv'])->name('occupancy.csv');
            Route::get('/trip-attendance/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportTripAttendanceCsv'])->name('trip-attendance.csv');
            Route::get('/trip-attendance/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'tripAttendanceRangePdf'])->name('trip-attendance.pdf');
            Route::get('/unassigned-fees/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportUnassignedFeesCsv'])->name('unassigned-fees.csv');
            Route::get('/unassigned-fees/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'unassignedFeesPdf'])->name('unassigned-fees.pdf');
            Route::get('/roster/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'rosterPdf'])->name('roster.pdf');
            Route::get('/occupancy/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'occupancyPdf'])->name('occupancy.pdf');
            Route::get('/documents/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportDocumentsCsv'])->name('documents.csv');
            Route::get('/documents/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'documentsPdf'])->name('documents.pdf');
            Route::get('/vehicles/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportVehiclesCsv'])->name('vehicles.csv');
            Route::get('/vehicles/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'vehiclesPdf'])->name('vehicles.pdf');
            Route::get('/subscribers-fees/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportSubscribersFeesCsv'])->name('subscribers-fees.csv');
            Route::get('/subscribers-fees/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'subscribersFeesPdf'])->name('subscribers-fees.pdf');
            Route::get('/subscribers-by-grade/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportSubscribersByGradeCsv'])->name('subscribers-by-grade.csv');
            Route::get('/subscribers-by-grade/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'subscribersByGradePdf'])->name('subscribers-by-grade.pdf');
            Route::get('/subscribers-detailed/csv', [\App\Http\Controllers\Transport\TransportReportController::class, 'exportSubscribersDetailedCsv'])->name('subscribers-detailed.csv');
            Route::get('/subscribers-detailed/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'subscribersDetailedPdf'])->name('subscribers-detailed.pdf');
            Route::get('/trips/{trip}/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'tripAttendancePdf'])->name('trip.pdf');
            Route::get('/boarding-cards/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'boardingCardsPdf'])->name('boarding-cards.pdf');
            Route::get('/bus-placards/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'busPlacardsPdf'])->name('bus-placards.pdf');
            Route::get('/non-subscribers-cards/pdf', [\App\Http\Controllers\Transport\TransportReportController::class, 'nonSubscribersCardsPdf'])->name('non-subscribers-cards.pdf');
        });
    });

});

require __DIR__.'/auth.php';

