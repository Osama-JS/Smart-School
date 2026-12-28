<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\Student;
use App\Models\Enrollment;
use App\Models\FollowupBook;
use App\Models\LessonPreparation;
use App\Models\StudentPledge;
use App\Models\EmployeeRequest;
use App\Models\EmployeeAchievement;
use App\Models\EmployeeViolation;
use App\Models\Meeting;
use App\Models\ClinicVisit;
use App\Models\ExamSchedule;
use App\Models\NotificationCampaign;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Services\Notifications\CampaignWorkflowService;
use App\Support\TransportPermissions;
use Illuminate\Support\Facades\Log;

class AutomaticNotificationService
{
    protected NotificationService $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * التحقق مما إذا كان نوع الإشعار مفعلاً وقناته محددة من قبل المدير
     */
    public function canSend(string $eventKey, string $channel): bool
    {
        $enabled = Setting::get("auto_notify_{$eventKey}_enabled", true);
        if (!$enabled) {
            return false;
        }

        $channelsRaw = Setting::get("auto_notify_{$eventKey}_channels", '["firebase","in_app"]');
        $channels = is_array($channelsRaw) ? $channelsRaw : (json_decode($channelsRaw, true) ?? ['firebase', 'in_app']);

        return in_array($channel, $channels);
    }

    /**
     * التحقق مما إذا كان نوع الإشعار التلقائي يتطلب اعتماداً قبل الإرسال
     */
    public function requiresApproval(string $eventKey): bool
    {
        return filter_var(Setting::get("auto_notify_{$eventKey}_requires_approval", false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * إنشاء وتقديم حملة إشعار تلقائي لمسار الاعتماد عند تفعيل ذلك
     */
    protected function queueForApproval(
        string $eventKey,
        string $title,
        string $message,
        array $targetUserIds,
        ?int $branchId,
        ?int $creatorId,
        array $channels,
        string $type = 'important'
    ): ?NotificationCampaign {
        $targetUserIds = array_values(array_unique(array_filter(array_map('intval', $targetUserIds))));
        if (empty($targetUserIds)) {
            return null;
        }

        $creator = $creatorId ? User::withoutGlobalScope('branch_isolation')->find($creatorId) : null;
        if (!$creator) {
            $creator = User::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('id')
                ->first();
        }

        if (!$creator) {
            return null;
        }

        $workflow = app(CampaignWorkflowService::class);
        $campaign = $workflow->createDraft($creator, [
            'branch_id' => $branchId ?? $creator->branch_id,
            'source' => NotificationCampaign::SOURCE_AUTOMATIC,
            'auto_type_key' => $eventKey,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'target_type' => 'users',
            'target_payload' => ['user_ids' => $targetUserIds],
            'channels' => $channels,
        ]);

        return $workflow->submit($campaign, $creator);
    }

    /**
     * 1. إشعار إضافة واجب منزلي جديد من التحضير (للطلاب وأولياء أمورهم)
     */
    public function notifyHomeworkPublished(LessonPreparation $preparation): void
    {
        if (empty($preparation->homework) || !$preparation->division_id) {
            return;
        }

        $preparation->loadMissing('subject');
        $this->dispatchHomeworkNotifications(
            (int) $preparation->division_id,
            $preparation->teacher_id,
            $preparation->branch_id,
            $preparation->subject?->name ?? 'المادة الدراسية',
            $preparation->lesson_title ?? 'درس جديد',
            $preparation->homework,
            ['preparation_id' => $preparation->id]
        );
    }

    /**
     * 1b. إشعار إضافة واجب منزلي جديد من دفتر المتابعة (للطلاب وأولياء أمورهم)
     */
    public function notifyFollowupHomeworkPublished(FollowupBook $followup): void
    {
        if (empty($followup->homework) || !$followup->division_id) {
            return;
        }

        $followup->loadMissing('subject');
        $this->dispatchHomeworkNotifications(
            (int) $followup->division_id,
            $followup->teacher_id,
            $followup->branch_id,
            $followup->subject?->name ?? 'المادة الدراسية',
            $followup->lesson_title ?? 'درس جديد',
            $followup->homework,
            ['followup_book_id' => $followup->id]
        );
    }

    /**
     * Shared dispatcher for homework push & in-app notifications to students and parents.
     */
    private function dispatchHomeworkNotifications(
        int $divisionId,
        ?int $teacherId,
        ?int $branchId,
        string $subjectName,
        string $lessonTitle,
        string $homeworkText,
        array $extraPayload = []
    ): void {
        $sendFirebase = $this->canSend('homework', 'firebase');
        $sendInApp    = $this->canSend('homework', 'in_app');

        if (!$sendFirebase && !$sendInApp) {
            return;
        }

        try {
            $enrollments = Enrollment::with(['student.user', 'student.parents'])
                ->where('division_id', $divisionId)
                ->where('status', 'active')
                ->get();

            if ($enrollments->isEmpty()) {
                $enrollments = Enrollment::with(['student.user', 'student.parents'])
                    ->where('division_id', $divisionId)
                    ->get();
            }

            $title = "📚 واجب منزلي جديد: {$subjectName}";
            $body  = "تم تحديد واجب في درس ({$lessonTitle}): " . \Illuminate\Support\Str::limit($homeworkText, 90);

            $targetUserIds = [];
            $sentUsers = [];

            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;
                if (!$student) continue;

                // إشعار الطالب
                if ($student->user && !isset($sentUsers[$student->user->id])) {
                    $sentUsers[$student->user->id] = true;
                    $targetUserIds[] = $student->user->id;

                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification(
                            $student->user,
                            $title,
                            $body,
                            array_merge(['type' => 'homework'], $extraPayload)
                        );
                    }
                }

                // إشعار أولياء الأمور المرتبطين بالطالب
                foreach ($student->parents as $parent) {
                    if (!isset($sentUsers[$parent->id])) {
                        $sentUsers[$parent->id] = true;
                        $targetUserIds[] = $parent->id;

                        if ($sendFirebase) {
                            $studentDisplayName = $student->user?->name ?? 'ابنكم';
                            $parentBody = "تم إضافة واجب جديد لابنكم ({$studentDisplayName}) في مادة {$subjectName}: " . \Illuminate\Support\Str::limit($homeworkText, 70);
                            $this->notificationService->sendFirebaseNotification(
                                $parent,
                                $title,
                                $parentBody,
                                array_merge(['type' => 'homework', 'student_id' => $student->id], $extraPayload)
                            );
                        }
                    }
                }
            }

            // حفظ إشعار في قاعدة البيانات (In-App)
            if ($sendInApp && !empty($targetUserIds)) {
                $this->notificationService->sendBroadcastNotification(
                    $title,
                    $body,
                    'homework',
                    $teacherId,
                    $branchId,
                    'users',
                    null,
                    $targetUserIds
                );
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::dispatchHomeworkNotifications failed: ' . $e->getMessage());
        }
    }

    /**
     * 2. إشعار غياب أو تأخر طالب لولي أمره فور رصد الحضور
     */
    public function notifyStudentAbsenceOrLate(Student $student, string $status, string $date, ?string $subjectName = null, ?string $period = null): void
    {
        $statusKey = in_array(strtolower($status), ['late', 'متأخر']) ? 'late' : 'absent';
        
        $sendFirebase = $this->canSend('attendance', 'firebase');
        $sendInApp    = $this->canSend('attendance', 'in_app');
        $sendSms      = $this->canSend('attendance', 'sms');

        if (!$sendFirebase && !$sendInApp && !$sendSms) {
            return;
        }

        try {
            $student->loadMissing(['user', 'parents']);
            $studentName = $student->user?->name ?? 'ابنكم';

            if ($statusKey === 'late') {
                $title = "⏰ تنبيه تأخر: {$studentName}";
                $body  = "نود إحاطتكم بأنه تم تسجيل تأخر الطالب ({$studentName}) بتاريخ {$date}" . ($period ? " (الحصة: {$period})" : "") . ".";
            } else {
                $title = "⚠️ تنبيه غياب: {$studentName}";
                $body  = "نود إحاطتكم بأنه تم تسجيل غياب الطالب ({$studentName}) بتاريخ {$date}" . ($subjectName ? " لمادة {$subjectName}" : "") . ". يرجى التواصل مع إدارة المدرسة إذا كان هناك عذر مسبق.";
            }

            foreach ($student->parents as $parent) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($parent, $title, $body, [
                        'type' => 'attendance_alert',
                        'student_id' => $student->id,
                        'status' => $statusKey,
                        'date' => $date,
                    ]);
                }

                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $parent->id,
                        $title,
                        $body,
                        'attendance_alert',
                        auth()->id()
                    );
                }

                if ($sendSms && !empty($parent->phone)) {
                    $this->notificationService->sendSmsNotification($parent, $body);
                }
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyStudentAbsenceOrLate failed: ' . $e->getMessage());
        }
    }

    /**
     * 3. إشعار صدور تعهد أو مخالفة سلوكية للطالب (لولي الأمر والطالب)
     */
    public function notifyStudentPledge(StudentPledge $pledge): void
    {
        $sendFirebase = $this->canSend('student_pledge', 'firebase');
        $sendInApp    = $this->canSend('student_pledge', 'in_app');

        if (!$sendFirebase && !$sendInApp) {
            return;
        }

        try {
            $pledge->loadMissing(['student.user', 'student.parents']);
            $student = $pledge->student;
            if (!$student) return;

            $studentName = $student->user?->name ?? 'الطالب';
            $title = "📋 إشعار تعهد سلوكي: {$studentName}";
            $body  = "تم إصدار تعهد سلوكي للطالب ({$studentName})، يرجى الاطلاع عليه وتوقيع تأكيد العلم من خلال التطبيق.";

            if ($this->requiresApproval('student_pledge')) {
                $targetUserIds = $student->parents->pluck('id')->all();
                if ($student->user) {
                    $targetUserIds[] = $student->user->id;
                }
                $this->queueForApproval(
                    'student_pledge',
                    $title,
                    $body,
                    $targetUserIds,
                    $student->user?->branch_id ?? auth()->user()?->branch_id,
                    auth()->id(),
                    ['in_app' => $sendInApp, 'firebase' => $sendFirebase],
                    'important'
                );
                return;
            }

            // إرسال لولي الأمر
            foreach ($student->parents as $parent) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($parent, $title, $body, [
                        'type' => 'pledge',
                        'pledge_id' => $pledge->id,
                        'student_id' => $student->id,
                    ]);
                }
                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $parent->id,
                        $title,
                        $body,
                        'pledge',
                        auth()->id()
                    );
                }
            }

            // إرسال للطالب نفسه
            if ($student->user) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($student->user, $title, $body, [
                        'type' => 'pledge',
                        'pledge_id' => $pledge->id,
                    ]);
                }
                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $student->user->id,
                        $title,
                        $body,
                        'pledge',
                        auth()->id()
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyStudentPledge failed: ' . $e->getMessage());
        }
    }

    /**
     * 4. إشعار تقديم أو إحالة طلب جديد من موظف (للجهة المختصة بالمرحلة الحالية فقط)
     */
    public function notifyNewEmployeeRequest(EmployeeRequest $request, bool $isForwarded = false): void
    {
        $sendFirebase = $this->canSend('employee_request_new', 'firebase');
        $sendInApp    = $this->canSend('employee_request_new', 'in_app');
        $sendEmail    = $this->canSend('employee_request_new', 'email');

        if (!$sendFirebase && !$sendInApp && !$sendEmail) {
            return;
        }

        try {
            $request->loadMissing('employee.user');
            $employeeName = $request->employee?->user?->name ?? 'أحد الموظفين';
            $typeAr = EmployeeRequest::TYPES[$request->type] ?? 'طلب إداري';
            $stageActorAr = EmployeeRequest::STAGE_ACTOR_LABELS[$request->current_stage] ?? 'الجهة المختصة';

            if ($isForwarded) {
                $title = "📥 طلب محال من المدير المباشر بانتظار اعتماد {$stageActorAr}: {$typeAr}";
                $body  = "وافق المدير المباشر على ({$typeAr}) للموظف ({$employeeName}) وأُحيل إليكم للمراجعة والاعتماد النهائي.";
            } else {
                $title = "📥 طلب جديد بانتظار ({$stageActorAr}): {$typeAr}";
                $body  = "قدّم الموظف ({$employeeName}) ({$typeAr}) بانتظار مراجعتكم واعتماده.";
            }

            $recipients = app(\App\Services\HR\EmployeeRequestWorkflowService::class)->resolveStageRecipients($request);

            foreach ($recipients as $mgr) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($mgr, $title, $body, [
                        'type' => 'employee_request',
                        'request_id' => $request->id,
                        'stage' => $request->current_stage,
                    ]);
                }
                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $mgr->id,
                        $title,
                        $body,
                        'employee_request',
                        $request->employee?->user_id
                    );
                }
                if ($sendEmail && $mgr->email) {
                    $this->notificationService->sendEmailNotification(
                        $mgr,
                        $title,
                        $body,
                        'مراجعة الطلب',
                        url('/hr/requests')
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyNewEmployeeRequest failed: ' . $e->getMessage());
        }
    }

    /**
     * 4ب. إشعار الموظف بانتقال طلبه من المرحلة الأولى إلى المرحلة الثانية
     */
    public function notifyEmployeeRequestStageAdvanced(EmployeeRequest $request, string $fromStageLabel, string $toStageLabel, ?string $notes = null): void
    {
        $sendFirebase = $this->canSend('employee_request_decision', 'firebase');
        $sendInApp    = $this->canSend('employee_request_decision', 'in_app');
        $sendEmail    = $this->canSend('employee_request_decision', 'email');

        if (!$sendFirebase && !$sendInApp && !$sendEmail) {
            return;
        }

        try {
            $request->loadMissing('employee.user');
            $user = $request->employee?->user;
            if (!$user) return;

            $typeAr = EmployeeRequest::TYPES[$request->type] ?? 'الطلب';
            $title = "🔄 تحديث مسار {$typeAr}";
            $body  = "وافق {$fromStageLabel} على {$typeAr} الخاص بك، وأُحيل الطلب إلى ({$toStageLabel}) للاعتماد النهائي.";
            if ($notes) {
                $body .= " (ملاحظات: {$notes})";
            }

            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($user, $title, $body, [
                    'type' => 'employee_request_progress',
                    'request_id' => $request->id,
                    'stage' => $request->current_stage,
                ]);
            }

            if ($sendInApp) {
                $this->notificationService->sendInternalNotification(
                    $user->id,
                    $title,
                    $body,
                    'employee_request_progress',
                    auth()->id()
                );
            }

            if ($sendEmail && $user->email) {
                $this->notificationService->sendEmailNotification(
                    $user,
                    $title,
                    $body,
                    'متابعة الطلب',
                    url('/hr/my-requests')
                );
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyEmployeeRequestStageAdvanced failed: ' . $e->getMessage());
        }
    }

    /**
     * 5. إشعار نتيجة طلب الموظف (اعتماد / رفض للموظف)
     */
    public function notifyEmployeeRequestDecision(EmployeeRequest $request, string $decision, ?string $notes = null, ?string $actorStageLabel = null): void
    {
        $sendFirebase = $this->canSend('employee_request_decision', 'firebase');
        $sendInApp    = $this->canSend('employee_request_decision', 'in_app');
        $sendEmail    = $this->canSend('employee_request_decision', 'email');

        if (!$sendFirebase && !$sendInApp && !$sendEmail) {
            return;
        }

        try {
            $request->loadMissing('employee.user');
            $user = $request->employee?->user;
            if (!$user) return;

            $statusAr = ($decision === 'approved' || $decision === 'معتمد') ? 'اعتماد' : 'رفض';
            $typeAr   = EmployeeRequest::TYPES[$request->type] ?? 'الطلب';
            $byLabel  = $actorStageLabel ?: 'الإدارة';

            $title = "🔔 تحديث حالة {$typeAr}";
            $body  = "تم {$statusAr} {$typeAr} الخاص بك من قِبل {$byLabel}.";
            if ($notes) {
                $body .= " (ملاحظات: {$notes})";
            }

            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($user, $title, $body, [
                    'type' => 'leave_request',
                    'request_id' => $request->id,
                    'status' => $decision,
                ]);
            }

            if ($sendInApp) {
                $this->notificationService->sendInternalNotification(
                    $user->id,
                    $title,
                    $body,
                    'leave_request',
                    auth()->id()
                );
            }

            if ($sendEmail && $user->email) {
                $this->notificationService->sendEmailNotification(
                    $user,
                    $title,
                    $body,
                    'عرض تفاصيل الطلب',
                    url('/hr/my-requests')
                );
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyEmployeeRequestDecision failed: ' . $e->getMessage());
        }
    }

    /**
     * 6. إشعار تسجيل إنجاز للموظف
     */
    public function notifyEmployeeAchievement(EmployeeAchievement $achievement): void
    {
        $sendFirebase = $this->canSend('employee_achievement', 'firebase');
        $sendInApp    = $this->canSend('employee_achievement', 'in_app');

        if (!$sendFirebase && !$sendInApp) {
            return;
        }

        try {
            $achievement->loadMissing(['user', 'achievementType']);
            $user = $achievement->user;
            if (!$user) return;

            $typeName = $achievement->achievementType?->name ?? 'إنجاز متميز';
            $points   = $achievement->points ?? 0;

            $title = "🎖️ إنجاز جديد: {$typeName}";
            $body  = "مبارك! تم منحك ({$points}) نقطة تقديراً لجهودك وعطائك المتميز في المدرسة.";

            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($user, $title, $body, [
                    'type' => 'achievement',
                    'achievement_id' => $achievement->id,
                    'url' => '/hr/my-achievements',
                ]);
            }

            if ($sendInApp) {
                $this->notificationService->sendInternalNotification(
                    $user->id,
                    $title,
                    $body,
                    'achievement',
                    auth()->id()
                );
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyEmployeeAchievement failed: ' . $e->getMessage());
        }
    }

    /**
     * 7. إشعار تسجيل مخالفة إدارية للموظف
     */
    public function notifyEmployeeViolation(EmployeeViolation $violation): void
    {
        $sendFirebase = $this->canSend('employee_violation', 'firebase');
        $sendInApp    = $this->canSend('employee_violation', 'in_app');

        if (!$sendFirebase && !$sendInApp) {
            return;
        }

        try {
            $violation->loadMissing(['user', 'violationType']);
            $user = $violation->user;
            if (!$user) return;

            $typeName = $violation->violationType?->name ?? 'مخالفة إدارية';
            $date     = $violation->violation_date ?? date('Y-m-d');

            $title = "⚠️ إشعار إداري: {$typeName}";
            $body  = "نود إحاطتكم بأنه تم تسجيل إشعار إداري بتاريخ {$date}، يرجى مراجعته وتأكيد العلم عبر التطبيق.";

            if ($this->requiresApproval('employee_violation')) {
                $this->queueForApproval(
                    'employee_violation',
                    $title,
                    $body,
                    [$user->id],
                    $user->branch_id,
                    auth()->id(),
                    ['in_app' => $sendInApp, 'firebase' => $sendFirebase],
                    'warning'
                );
                return;
            }

            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($user, $title, $body, [
                    'type' => 'violation',
                    'violation_id' => $violation->id,
                    'url' => '/hr/my-violations',
                ]);
            }

            if ($sendInApp) {
                $this->notificationService->sendInternalNotification(
                    $user->id,
                    $title,
                    $body,
                    'violation',
                    auth()->id()
                );
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyEmployeeViolation failed: ' . $e->getMessage());
        }
    }

    /**
     * 8. إشعار دعوة لاجتماع مدرسي للموظفين
     */
    public function notifyMeetingScheduled(Meeting $meeting, array $participantUserIds): void
    {
        $sendFirebase = $this->canSend('meeting', 'firebase');
        $sendInApp    = $this->canSend('meeting', 'in_app');
        $sendEmail    = $this->canSend('meeting', 'email');

        if (!$sendFirebase && !$sendInApp && !$sendEmail) {
            return;
        }

        try {
            $title = "📅 دعوة لاجتماع جديد: {$meeting->title}";
            $body  = "تمت دعوتكم لحضور اجتماع بتاريخ {$meeting->date} الساعة {$meeting->time}. يرجى تأكيد حضوركم عبر التطبيق.";

            $users = User::whereIn('id', $participantUserIds)->get();

            foreach ($users as $participant) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($participant, $title, $body, [
                        'type' => 'meeting',
                        'meeting_id' => $meeting->id,
                        'url' => '/meetings/' . $meeting->id,
                    ]);
                }

                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $participant->id,
                        $title,
                        $body,
                        'meeting',
                        auth()->id()
                    );
                }

                if ($sendEmail && $participant->email) {
                    $this->notificationService->sendEmailNotification(
                        $participant,
                        $title,
                        $body,
                        'تفاصيل الاجتماع',
                        url('/meetings/' . $meeting->id)
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyMeetingScheduled failed: ' . $e->getMessage());
        }
    }

    /**
     * 8. إشعار اعتماد ونشر جدول الاختبارات (للطلاب وأولياء الأمور والمعلمين المراقبين)
     */
    public function notifyExamSchedulePublished(ExamSchedule $examSchedule, ?int $senderId = null): array
    {
        $counts = ['students' => 0, 'parents' => 0, 'teachers' => 0];

        $sendFirebase = $this->canSend('exam_schedule', 'firebase');
        $sendInApp    = $this->canSend('exam_schedule', 'in_app');

        if (!$sendFirebase && !$sendInApp) {
            return $counts;
        }

        try {
            $examSchedule->load([
                'period.semester',
                'items.division.enrollments' => function ($q) {
                    $q->where('status', 'active')->with(['student.user', 'student.parents']);
                },
                'items.proctors',
            ]);

            $branchId = $examSchedule->period?->branch_id;
            $scheduleTitle = $examSchedule->title;

            $studentTitle = "📝 جدول اختبارات جديد: {$scheduleTitle}";
            $studentBody  = "تم اعتماد ونشر ({$scheduleTitle}). يرجى مراجعة مواعيد الاختبارات والمقررات المطلوبة.";

            $proctorTitle = "🛡️ تكليف بمهام مراقبة: {$scheduleTitle}";

            $notifiedStudents = [];
            $notifiedParents = [];
            $proctorTaskCounts = [];
            $proctorUsers = [];

            foreach ($examSchedule->items as $item) {
                if ($item->division && $item->division->enrollments) {
                    foreach ($item->division->enrollments as $enrollment) {
                        $student = $enrollment->student;
                        if (!$student) continue;

                        if ($student->user && !isset($notifiedStudents[$student->user->id])) {
                            $notifiedStudents[$student->user->id] = true;
                            $counts['students']++;

                            if ($sendFirebase) {
                                $this->notificationService->sendFirebaseNotification($student->user, $studentTitle, $studentBody, [
                                    'type' => 'exam_schedule',
                                    'exam_schedule_id' => $examSchedule->id,
                                    'url' => '/student/my-exam-schedule',
                                ]);
                            }
                            if ($sendInApp) {
                                $this->notificationService->sendInternalNotification(
                                    $student->user->id,
                                    $studentTitle,
                                    $studentBody,
                                    'exam_schedule',
                                    $senderId
                                );
                            }
                        }

                        if ($student->parents) {
                            foreach ($student->parents as $parent) {
                                if (!isset($notifiedParents[$parent->id])) {
                                    $notifiedParents[$parent->id] = true;
                                    $counts['parents']++;

                                    $parentBody = "تم اعتماد ونشر ({$scheduleTitle}). يرجى متابعة مواعيد اختبارات أبنائكم والاستعداد لها.";
                                    if ($sendFirebase) {
                                        $this->notificationService->sendFirebaseNotification($parent, $studentTitle, $parentBody, [
                                            'type' => 'exam_schedule',
                                            'exam_schedule_id' => $examSchedule->id,
                                            'url' => '/parent/exam-schedule',
                                        ]);
                                    }
                                    if ($sendInApp) {
                                        $this->notificationService->sendInternalNotification(
                                            $parent->id,
                                            $studentTitle,
                                            $parentBody,
                                            'exam_schedule',
                                            $senderId
                                        );
                                    }
                                }
                            }
                        }
                    }
                }

                if ($item->proctors) {
                    foreach ($item->proctors as $proctor) {
                        $proctorUsers[$proctor->id] = $proctor;
                        $proctorTaskCounts[$proctor->id] = ($proctorTaskCounts[$proctor->id] ?? 0) + 1;
                    }
                }
            }

            foreach ($proctorUsers as $proctorId => $proctor) {
                $taskCount = $proctorTaskCounts[$proctorId] ?? 1;
                $proctorBody = "تم اعتماد ({$scheduleTitle}) وتكليفك بـ {$taskCount} مهمة مراقبة. يرجى مراجعة جدول المراقبة الخاص بك.";
                $counts['teachers']++;

                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($proctor, $proctorTitle, $proctorBody, [
                        'type' => 'exam_proctor',
                        'exam_schedule_id' => $examSchedule->id,
                        'url' => '/teacher/my-exam-schedules',
                    ]);
                }
                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $proctor->id,
                        $proctorTitle,
                        $proctorBody,
                        'exam_proctor',
                        $senderId
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error('AutomaticNotificationService::notifyExamSchedulePublished failed: ' . $e->getMessage());
        }

        return $counts;
    }

    // =========================================================================
    //  إشعارات النظام المالي للطلاب
    // =========================================================================

    public function notifyInvoiceIssued(\App\Models\StudentInvoice $invoice): void
    {
        try {
            $sendFirebase = $this->canSend('finance_invoice_issued', 'firebase');
            $sendInApp = $this->canSend('finance_invoice_issued', 'in_app');
            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $invoice->loadMissing('student.user', 'student.parents');
            $studentName = $invoice->student?->user?->name ?? 'الطالب';
            $title = 'إصدار فاتورة رسوم دراسية جديدة';
            $body = "تم إصدار الفاتورة رقم {$invoice->invoice_number} للطالب {$studentName} بمبلغ صافي " . number_format((float) $invoice->net_total, 2) . '.';

            $this->dispatchToStudentParents($invoice->student, $title, $body, 'finance_invoice', [
                'invoice_id' => $invoice->id,
                'url' => '/parent/finance',
            ], $sendFirebase, $sendInApp, $invoice->created_by);
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyInvoiceIssued failed: ' . $e->getMessage());
        }
    }

    public function notifyPaymentReceived(\App\Models\StudentPayment $payment): void
    {
        try {
            $sendFirebase = $this->canSend('finance_payment_received', 'firebase');
            $sendInApp = $this->canSend('finance_payment_received', 'in_app');
            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $payment->loadMissing('student.user', 'student.parents');
            $studentName = $payment->student?->user?->name ?? 'الطالب';
            $title = 'تأكيد سداد وإصدار سند قبض';
            $body = "تم استلام مبلغ " . number_format((float) $payment->amount, 2) . " لحساب الطالب {$studentName} (سند رقم {$payment->receipt_number}).";

            $this->dispatchToStudentParents($payment->student, $title, $body, 'finance_payment', [
                'payment_id' => $payment->id,
                'url' => '/parent/finance',
            ], $sendFirebase, $sendInApp, $payment->received_by);
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyPaymentReceived failed: ' . $e->getMessage());
        }
    }

    public function notifyInstallmentReminder(\App\Models\StudentInstallment $installment, int $daysRemaining): void
    {
        try {
            $sendFirebase = $this->canSend('finance_installment_reminder', 'firebase');
            $sendInApp = $this->canSend('finance_installment_reminder', 'in_app');
            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $installment->loadMissing('student.user', 'student.parents');
            $studentName = $installment->student?->user?->name ?? 'الطالب';
            $title = 'تذكير بموعد استحقاق قسط دراسي';
            $body = "نود تذكيركم بأن {$installment->title} للطالب {$studentName} بمبلغ متبقٍ " . number_format((float) $installment->remaining_amount, 2) . " يستحق خلال {$daysRemaining} يوم ({$installment->due_date?->format('Y-m-d')}).";

            $this->dispatchToStudentParents($installment->student, $title, $body, 'finance_reminder', [
                'installment_id' => $installment->id,
                'url' => '/parent/finance',
            ], $sendFirebase, $sendInApp);
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyInstallmentReminder failed: ' . $e->getMessage());
        }
    }

    public function notifyInstallmentOverdue(\App\Models\StudentInstallment $installment): void
    {
        try {
            $sendFirebase = $this->canSend('finance_installment_overdue', 'firebase');
            $sendInApp = $this->canSend('finance_installment_overdue', 'in_app');
            $sendSms = $this->canSend('finance_installment_overdue', 'sms');
            if (!$sendFirebase && !$sendInApp && !$sendSms) {
                return;
            }

            $installment->loadMissing('student.user', 'student.parents');
            $studentName = $installment->student?->user?->name ?? 'الطالب';
            $title = 'تنبيه بتأخر سداد قسط دراسي';
            $body = "تجاوز {$installment->title} للطالب {$studentName} موعد استحقاقه ({$installment->due_date?->format('Y-m-d')}). المتبقي: " . number_format((float) $installment->remaining_amount, 2) . '.';

            if ($sendFirebase || $sendInApp) {
                $this->dispatchToStudentParents($installment->student, $title, $body, 'finance_overdue', [
                    'installment_id' => $installment->id,
                    'url' => '/parent/finance',
                ], $sendFirebase, $sendInApp);
            }

            if ($sendSms && $installment->student) {
                foreach ($installment->student->parents as $parent) {
                    if (!empty($parent->phone)) {
                        $this->notificationService->sendSmsNotification($parent, $body);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyInstallmentOverdue failed: ' . $e->getMessage());
        }
    }

    public function notifyBankTransferSubmitted(\App\Models\BankTransferSubmission $submission): void
    {
        try {
            $sendFirebase = $this->canSend('finance_bank_transfer_review', 'firebase');
            $sendInApp = $this->canSend('finance_bank_transfer_review', 'in_app');
            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $submission->loadMissing('student.user');
            $studentName = $submission->student?->user?->name ?? 'طالب';
            $title = 'إيصال تحويل بنكي جديد للمراجعة';
            $body = "تم رفع إيصال تحويل بنكي للطالب {$studentName} بمبلغ " . number_format((float) $submission->amount, 2) . " ({$submission->bank_name}).";

            $reviewers = User::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $submission->branch_id)
                ->where('is_active', true)
                ->whereHas('role.permissions', fn ($q) => $q->where('name', 'مراجعة واعتماد التحويلات البنكية'))
                ->get();

            foreach ($reviewers as $reviewer) {
                if ($sendFirebase) {
                    $this->notificationService->sendFirebaseNotification($reviewer, $title, $body, [
                        'type' => 'finance_bank_transfer',
                        'submission_id' => $submission->id,
                        'url' => '/finance/approvals',
                    ]);
                }
                if ($sendInApp) {
                    $this->notificationService->sendInternalNotification(
                        $reviewer->id,
                        $title,
                        $body,
                        'finance_bank_transfer',
                        $submission->parent_user_id
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyBankTransferSubmitted failed: ' . $e->getMessage());
        }
    }

    public function notifyBankTransferReviewed(\App\Models\BankTransferSubmission $submission): void
    {
        try {
            $sendFirebase = $this->canSend('finance_bank_transfer_review', 'firebase');
            $sendInApp = $this->canSend('finance_bank_transfer_review', 'in_app');
            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $submission->loadMissing('parentUser', 'student.user');
            $parent = $submission->parentUser;
            if (!$parent) {
                return;
            }

            $studentName = $submission->student?->user?->name ?? 'الطالب';
            $approved = $submission->status === \App\Models\BankTransferSubmission::STATUS_APPROVED;
            $title = $approved ? 'تم اعتماد التحويل البنكي' : 'تم رفض إيصال التحويل البنكي';
            $body = $approved
                ? "تم اعتماد إيصال التحويل البنكي للطالب {$studentName} بمبلغ " . number_format((float) $submission->amount, 2) . '.'
                : "تم رفض إيصال التحويل البنكي للطالب {$studentName}. السبب: " . ($submission->review_notes ?: 'يرجى التواصل مع الحسابات.');

            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($parent, $title, $body, [
                    'type' => 'finance_bank_transfer_review',
                    'submission_id' => $submission->id,
                    'url' => '/parent/finance',
                ]);
            }
            if ($sendInApp) {
                $this->notificationService->sendInternalNotification(
                    $parent->id,
                    $title,
                    $body,
                    'finance_bank_transfer_review',
                    $submission->reviewed_by
                );
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyBankTransferReviewed failed: ' . $e->getMessage());
        }
    }

    /**
     * إرسال إشعار فوري لأولياء الأمور عند تسجيل زيارة في العيادة المدرسية
     */
    public function notifyClinicVisit(ClinicVisit $visit): void
    {
        try {
            $sendFirebase = $this->canSend('clinic_visit', 'firebase');
            $sendInApp = $this->canSend('clinic_visit', 'in_app');
            $sendEmail = $this->canSend('clinic_visit', 'email');
            $sendSms = $this->canSend('clinic_visit', 'sms');

            if (!$sendFirebase && !$sendInApp && !$sendEmail && !$sendSms) {
                return;
            }

            $visit->loadMissing(['student.parents', 'student.user']);
            $student = $visit->student;
            if (!$student || !$student->parents || $student->parents->isEmpty()) {
                return;
            }

            $studentName = $student->user?->name ?? 'طالب';
            $time = $visit->visited_at ? $visit->visited_at->format('H:i') : now()->format('H:i');

            [$title, $type] = match ($visit->status) {
                'emergency' => ['تنبيه طارئ من العيادة المدرسية', 'warning'],
                'sent_home' => ['إشعار مغادرة طالب من العيادة المدرسية', 'warning'],
                default => ['زيارة للعيادة المدرسية', 'info'],
            };

            $message = "تمت زيارة ابنكم/ابنتكم ({$studentName}) للعيادة المدرسية الساعة {$time}. "
                . "الأعراض: {$visit->symptoms}. الإجراء المتخذ: {$visit->action_taken}.";

            $data = [
                'type' => 'clinic_visit',
                'visit_id' => (string) $visit->id,
                'status' => (string) $visit->status,
                'url' => '/parent/dashboard',
            ];

            foreach ($student->parents as $parent) {
                try {
                    if ($sendInApp) {
                        $this->notificationService->sendInternalNotification(
                            $parent->id,
                            $title,
                            $message,
                            $type,
                            $visit->user_id
                        );
                    }
                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification($parent, $title, $message, $data);
                    }
                    if ($sendEmail && !empty($parent->email)) {
                        $this->notificationService->sendEmailNotification($parent, $title, $message);
                    }
                    if ($sendSms && !empty($parent->phone)) {
                        $this->notificationService->sendSmsNotification($parent, $message);
                    }
                } catch (\Throwable $e) {
                    Log::warning('AutomaticNotificationService::notifyClinicVisit parent delivery failed', [
                        'visit_id' => $visit->id,
                        'parent_id' => $parent->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyClinicVisit failed: ' . $e->getMessage());
        }
    }

    /**
     * إشعار أولياء الأمور ببدء رحلة الحافلة المدرسية (إشعار واحد لكل ولي أمر)
     */
    public function notifyTransportTripStarted(TransportTrip $trip): void
    {
        try {
            $sendFirebase = $this->canSend('transport_trip_started', 'firebase');
            $sendInApp = $this->canSend('transport_trip_started', 'in_app');

            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $trip->loadMissing(['route', 'vehicle', 'attendances.student.parents', 'attendances.student.user']);

            $parents = $this->collectUniqueTripParents($trip);
            if ($parents->isEmpty()) {
                return;
            }

            $periodLabel = $trip->period === TransportTrip::PERIOD_MORNING ? 'الصباحية' : 'المسائية';
            $routeName = $trip->route?->name ?? 'المسار المدرسي';
            $busNumber = $trip->vehicle?->bus_number ?? $trip->vehicle?->school_bus_number ?? 'غير محددة';
            $startTime = $trip->started_at ? $trip->started_at->format('H:i') : now()->format('H:i');

            $title = 'بدء رحلة الحافلة المدرسية';
            $message = "بدأت الرحلة {$periodLabel} لمسار ({$routeName}) - الحافلة رقم ({$busNumber}) الساعة {$startTime}.";
            $data = [
                'type' => 'transport_trip_started',
                'trip_id' => (string) $trip->id,
                'route_id' => (string) ($trip->route_id ?? ''),
                'url' => '/parent/transport',
            ];

            foreach ($parents as $parent) {
                try {
                    if ($sendInApp) {
                        $this->notificationService->sendInternalNotification(
                            $parent->id,
                            $title,
                            $message,
                            'info',
                            $trip->created_by
                        );
                    }
                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification($parent, $title, $message, $data);
                    }
                } catch (\Throwable $e) {
                    Log::warning('AutomaticNotificationService::notifyTransportTripStarted parent delivery failed', [
                        'trip_id' => $trip->id,
                        'parent_id' => $parent->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyTransportTripStarted failed: ' . $e->getMessage());
        }
    }

    /**
     * إشعار ولي الأمر بتحديث حالة طالب في رحلة الحافلة (صعود / نزول / غياب)
     */
    public function notifyTransportStudentStatus(TransportTripAttendance $attendance, ?TransportTrip $trip = null): void
    {
        try {
            $eventKey = match ($attendance->status) {
                TransportTripAttendance::STATUS_BOARDED => 'transport_student_boarded',
                TransportTripAttendance::STATUS_DROPPED_OFF => 'transport_student_dropped_off',
                TransportTripAttendance::STATUS_ABSENT => 'transport_student_absent',
                default => null,
            };

            if ($eventKey === null) {
                return;
            }

            $sendFirebase = $this->canSend($eventKey, 'firebase');
            $sendInApp = $this->canSend($eventKey, 'in_app');

            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $attendance->loadMissing(['student.parents', 'student.user', 'stop']);
            $student = $attendance->student;
            if (!$student || !$student->parents || $student->parents->isEmpty()) {
                return;
            }

            $trip = $trip ?? $attendance->trip;
            if ($trip) {
                $trip->loadMissing(['route', 'vehicle']);
            }

            $studentName = $student->user?->name ?? 'الطالب';
            $routeName = $trip?->route?->name ?? 'المسار المدرسي';
            $busNumber = $trip?->vehicle?->bus_number ?? $trip?->vehicle?->school_bus_number ?? 'غير محددة';
            $stopText = $attendance->stop?->name ? " عند محطة ({$attendance->stop->name})" : '';

            [$title, $type, $message] = match ($attendance->status) {
                TransportTripAttendance::STATUS_BOARDED => [
                    'صعود الطالب إلى الحافلة المدرسية',
                    'info',
                    "تم تسجيل صعود ابنكم/ابنتكم ({$studentName}) إلى الحافلة رقم ({$busNumber}) - مسار ({$routeName}){$stopText} الساعة "
                        . ($attendance->boarded_at ? $attendance->boarded_at->format('H:i') : now()->format('H:i')) . '.',
                ],
                TransportTripAttendance::STATUS_DROPPED_OFF => [
                    'نزول الطالب من الحافلة المدرسية بسلام',
                    'info',
                    "تم تسجيل نزول ابنكم/ابنتكم ({$studentName}) بسلام من الحافلة رقم ({$busNumber}) - مسار ({$routeName}){$stopText} الساعة "
                        . ($attendance->dropped_at ? $attendance->dropped_at->format('H:i') : now()->format('H:i')) . '.',
                ],
                TransportTripAttendance::STATUS_ABSENT => [
                    'غياب الطالب عن الحافلة المدرسية',
                    'warning',
                    "تم تسجيل غياب ابنكم/ابنتكم ({$studentName}) عن رحلة الحافلة رقم ({$busNumber}) - مسار ({$routeName}){$stopText}.",
                ],
            };

            $data = [
                'type' => $eventKey,
                'trip_id' => (string) ($trip?->id ?? $attendance->trip_id),
                'student_id' => (string) $attendance->student_id,
                'status' => (string) $attendance->status,
                'url' => '/parent/transport',
            ];

            foreach ($student->parents as $parent) {
                try {
                    if ($sendInApp) {
                        $this->notificationService->sendInternalNotification(
                            $parent->id,
                            $title,
                            $message,
                            $type,
                            $attendance->recorded_by
                        );
                    }
                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification($parent, $title, $message, $data);
                    }
                } catch (\Throwable $e) {
                    Log::warning('AutomaticNotificationService::notifyTransportStudentStatus parent delivery failed', [
                        'attendance_id' => $attendance->id,
                        'parent_id' => $parent->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyTransportStudentStatus failed: ' . $e->getMessage());
        }
    }

    /**
     * إشعار أولياء الأمور بانتهاء رحلة الحافلة المدرسية وخلوها بالكامل
     */
    public function notifyTransportTripCompleted(TransportTrip $trip): void
    {
        try {
            $sendFirebase = $this->canSend('transport_trip_completed', 'firebase');
            $sendInApp = $this->canSend('transport_trip_completed', 'in_app');

            if (!$sendFirebase && !$sendInApp) {
                return;
            }

            $trip->loadMissing(['route', 'vehicle', 'attendances.student.parents']);

            $parents = $this->collectUniqueTripParents($trip);
            if ($parents->isEmpty()) {
                return;
            }

            $periodLabel = $trip->period === TransportTrip::PERIOD_MORNING ? 'الصباحية' : 'المسائية';
            $routeName = $trip->route?->name ?? 'المسار المدرسي';
            $busNumber = $trip->vehicle?->bus_number ?? $trip->vehicle?->school_bus_number ?? 'غير محددة';
            $completedTime = $trip->completed_at ? $trip->completed_at->format('H:i') : now()->format('H:i');

            $title = 'انتهاء رحلة الحافلة المدرسية';
            $message = "انتهت الرحلة {$periodLabel} لمسار ({$routeName}) - الحافلة رقم ({$busNumber}) الساعة {$completedTime} وتم تأكيد خلو الحافلة بالكامل بسلام.";
            $data = [
                'type' => 'transport_trip_completed',
                'trip_id' => (string) $trip->id,
                'route_id' => (string) ($trip->route_id ?? ''),
                'url' => '/parent/transport',
            ];

            foreach ($parents as $parent) {
                try {
                    if ($sendInApp) {
                        $this->notificationService->sendInternalNotification(
                            $parent->id,
                            $title,
                            $message,
                            'info',
                            $trip->created_by
                        );
                    }
                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification($parent, $title, $message, $data);
                    }
                } catch (\Throwable $e) {
                    Log::warning('AutomaticNotificationService::notifyTransportTripCompleted parent delivery failed', [
                        'trip_id' => $trip->id,
                        'parent_id' => $parent->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyTransportTripCompleted failed: ' . $e->getMessage());
        }
    }

    /**
     * إرسال تنبيه استباقي للإدارة عند اقتراب أو انتهاء تراخيص/تأمين الحافلات أو رخص السائقين
     *
     * @param array{
     *     expired_vehicles?: array<int, string>,
     *     expiring_vehicles?: array<int, string>,
     *     expired_drivers?: array<int, string>,
     *     expiring_drivers?: array<int, string>
     * } $summary
     */
    public function notifyTransportDocumentExpiry(int $branchId, array $summary): int
    {
        try {
            $sendFirebase = $this->canSend('transport_document_expiry', 'firebase');
            $sendInApp = $this->canSend('transport_document_expiry', 'in_app');
            $sendEmail = $this->canSend('transport_document_expiry', 'email');

            if (!$sendFirebase && !$sendInApp && !$sendEmail) {
                return 0;
            }

            $expiredVehicles = array_values(array_filter($summary['expired_vehicles'] ?? []));
            $expiringVehicles = array_values(array_filter($summary['expiring_vehicles'] ?? []));
            $expiredDrivers = array_values(array_filter($summary['expired_drivers'] ?? []));
            $expiringDrivers = array_values(array_filter($summary['expiring_drivers'] ?? []));

            if (empty($expiredVehicles) && empty($expiringVehicles) && empty($expiredDrivers) && empty($expiringDrivers)) {
                return 0;
            }

            $recipients = User::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->with('role.permissions')
                ->get()
                ->filter(function (User $user) use ($branchId) {
                    $roleName = $user->role?->name;
                    if ($roleName === 'مدير النظام') {
                        return true;
                    }
                    if ((int) $user->branch_id !== $branchId) {
                        return false;
                    }
                    if ($roleName === 'مدير الفرع') {
                        return true;
                    }
                    $permNames = $user->role?->permissions?->pluck('name')->all() ?? [];
                    return in_array(TransportPermissions::MANAGE_VEHICLES, $permNames, true)
                        || in_array(TransportPermissions::MANAGE_STAFF, $permNames, true);
                })
                ->unique('id')
                ->values();

            if ($recipients->isEmpty()) {
                return 0;
            }

            $lines = [];
            $formatSample = static function (array $items): string {
                $sample = implode('، ', array_slice($items, 0, 5));
                $extra = count($items) > 5 ? ' (+' . (count($items) - 5) . ' أخرى)' : '';
                return $sample . $extra;
            };

            if (!empty($expiredVehicles)) {
                $lines[] = 'حافلات بوثائق منتهية (' . count($expiredVehicles) . '): ' . $formatSample($expiredVehicles);
            }
            if (!empty($expiringVehicles)) {
                $lines[] = 'حافلات قريبة الانتهاء (' . count($expiringVehicles) . '): ' . $formatSample($expiringVehicles);
            }
            if (!empty($expiredDrivers)) {
                $lines[] = 'سائقون برخص منتهية (' . count($expiredDrivers) . '): ' . $formatSample($expiredDrivers);
            }
            if (!empty($expiringDrivers)) {
                $lines[] = 'سائقون برخص قريبة الانتهاء (' . count($expiringDrivers) . '): ' . $formatSample($expiringDrivers);
            }

            $title = 'تنبيه وثائق وتراخيص أسطول النقل';
            $message = implode(" | ", $lines);
            $data = [
                'type' => 'transport_document_expiry',
                'branch_id' => (string) $branchId,
                'url' => '/transport/monitoring',
            ];

            $notified = 0;
            foreach ($recipients as $recipient) {
                $delivered = false;
                try {
                    if ($sendInApp) {
                        $this->notificationService->sendInternalNotification(
                            $recipient->id,
                            $title,
                            $message,
                            'warning',
                            null
                        );
                        $delivered = true;
                    }
                    if ($sendFirebase) {
                        $this->notificationService->sendFirebaseNotification($recipient, $title, $message, $data);
                        $delivered = true;
                    }
                    if ($sendEmail && !empty($recipient->email)) {
                        $this->notificationService->sendEmailNotification($recipient, $title, $message);
                        $delivered = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AutomaticNotificationService::notifyTransportDocumentExpiry recipient failed', [
                        'branch_id' => $branchId,
                        'recipient_id' => $recipient->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($delivered) {
                    $notified++;
                }
            }

            return $notified;
        } catch (\Throwable $e) {
            Log::error('AutomaticNotificationService::notifyTransportDocumentExpiry failed: ' . $e->getMessage());
            return 0;
        }
    }

    private function collectUniqueTripParents(TransportTrip $trip)
    {
        return $trip->attendances
            ->flatMap(fn (TransportTripAttendance $attendance) => $attendance->student?->parents ?? collect())
            ->filter()
            ->unique('id')
            ->values();
    }

    private function dispatchToStudentParents(
        ?Student $student,
        string $title,
        string $body,
        string $type,
        array $data,
        bool $sendFirebase,
        bool $sendInApp,
        ?int $senderId = null
    ): void {
        if (!$student || !$student->parents) {
            return;
        }

        foreach ($student->parents as $parent) {
            if ($sendFirebase) {
                $this->notificationService->sendFirebaseNotification($parent, $title, $body, array_merge(['type' => $type], $data));
            }
            if ($sendInApp) {
                $this->notificationService->sendInternalNotification($parent->id, $title, $body, $type, $senderId);
            }
        }
    }
}

