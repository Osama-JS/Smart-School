<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Services\AutomaticNotificationService;
use App\Services\HR\EmployeeRequestWorkflowService;
use App\Services\HR\LeavePolicyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class EmployeeRequestController extends Controller
{
    // ── Admin/Manager/Specialist Side: List visible requests ──
    public function index(
        Request $request,
        EmployeeRequestWorkflowService $workflowService,
        LeavePolicyService $policyService
    ) {
        $user = $request->user();
        if (! $workflowService->canAccessReviewPage($user)) {
            abort(403, 'غير مصرح لك بمراجعة طلبات الموظفين.');
        }

        $branchId = $user->branch_id ?? session('branch_id');

        $baseQuery = $workflowService->scopeVisibleRequests(
            EmployeeRequest::query(),
            $user,
            $branchId ? (int) $branchId : null
        );

        $query = (clone $baseQuery)
            ->with(['employee.user', 'employee.jobGrade', 'employee.managers', 'manager', 'steps.actor'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('stage'), fn ($q) => $q->where('current_stage', $request->stage))
            ->when($request->query('scope') === 'awaiting_me', fn ($q) => $workflowService->scopeAwaitingUser($q, $user))
            ->latest();

        $requests = $query->paginate(20)->withQueryString();
        $requests->through(function (EmployeeRequest $req) use ($user, $workflowService) {
            $req->setAttribute('can_review', $workflowService->canDecideStage($user, $req));

            return $req;
        });

        $stats = [
            'pending'     => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved'    => (clone $baseQuery)->where('status', 'approved')->count(),
            'rejected'    => (clone $baseQuery)->where('status', 'rejected')->count(),
            'awaiting_me' => $workflowService->scopeAwaitingUser(clone $baseQuery, $user)->count(),
        ];

        $displayedEmployees = collect($requests->items())
            ->pluck('employee')
            ->filter()
            ->unique('id');

        $employeeIds = $displayedEmployees->pluck('id')->values();
        $activeYearIdsByBranch = AcademicYear::where('is_active', true)
            ->get()
            ->pluck('id', 'branch_id');
        $fallbackActiveYear = AcademicYear::where('is_active', true)->first();

        $employeeLeaveOptions = [];
        foreach ($displayedEmployees as $emp) {
            $emp->loadMissing('user');
            $empYear = $emp->user?->branch_id
                ? AcademicYear::currentForBranch($emp->user->branch_id)
                : $fallbackActiveYear;
            $employeeLeaveOptions[$emp->id] = $policyService->getEmployeeLeaveCatalog($emp, $empYear ?? $fallbackActiveYear);
        }

        // Active-year leave balances (legacy prop kept compatible for UI)
        $targetYearIds = $activeYearIdsByBranch->values()->filter()->unique()->values();
        $balances = LeaveBalance::with('leaveType')
            ->whereIn('employee_id', $employeeIds)
            ->when($targetYearIds->isNotEmpty(), fn ($q) => $q->whereIn('academic_year_id', $targetYearIds))
            ->get();

        $policyService->hydrateUsedDays($balances, $branchId ? (int) $branchId : null);
        $leaveBalances = $balances->groupBy('employee_id');

        return Inertia::render('HR/Requests/Index', [
            'requests'             => $requests,
            'stats'                => $stats,
            'types'                => EmployeeRequest::TYPES,
            'statuses'             => EmployeeRequest::STATUSES,
            'stages'               => EmployeeRequest::STAGES,
            'filters'              => $request->only(['status', 'type', 'stage', 'scope']),
            'leaveBalances'        => $leaveBalances,
            'employeeLeaveOptions' => $employeeLeaveOptions,
        ]);
    }

    // ── Specialist / Direct Manager: Approve or Reject ──
    public function review(
        Request $request,
        EmployeeRequest $employeeRequest,
        EmployeeRequestWorkflowService $workflowService,
        AutomaticNotificationService $automaticNotificationService
    ) {
        if (! $workflowService->canDecideStage($request->user(), $employeeRequest)) {
            abort(403, 'غير مصرح لك بالبتّ في هذا الطلب في مرحلته الحالية (' . $employeeRequest->current_stage_label . ').');
        }

        $request->validate([
            'status'            => 'required|in:approved,rejected',
            'manager_notes'     => 'required_if:status,rejected|nullable|string|max:1000',
            'manager_signature' => 'nullable|string', // base64
            'updated_details'   => 'nullable|array',
        ], [
            'manager_notes.required_if' => 'يرجى كتابة سبب الرفض.',
        ]);

        $signaturePath = null;
        if ($request->filled('manager_signature') && Str::startsWith($request->manager_signature, 'data:image')) {
            $signaturePath = $this->saveBase64Signature($request->manager_signature, 'manager');
        }

        $result = $workflowService->decide(
            $request->user(),
            $employeeRequest,
            $request->status,
            $request->manager_notes,
            $signaturePath,
            $request->filled('updated_details') && is_array($request->updated_details)
                ? $request->updated_details
                : null
        );

        if (! $result['ok']) {
            return back()->with('error', $result['error']);
        }

        $updatedRequest = $result['request'];

        if ($result['outcome'] === 'advanced') {
            $automaticNotificationService->notifyEmployeeRequestStageAdvanced(
                $updatedRequest,
                $result['acted_stage_label'],
                $result['next_stage_label'],
                $request->manager_notes
            );
            $automaticNotificationService->notifyNewEmployeeRequest($updatedRequest, true);

            return back()->with('success', 'تمت موافقة المدير المباشر وإحالة الطلب تلقائياً إلى شؤون الموظفين.');
        }

        $automaticNotificationService->notifyEmployeeRequestDecision(
            $updatedRequest,
            $request->status,
            $request->manager_notes,
            $result['acted_stage_label']
        );

        return back()->with('success', $request->status === 'approved' ? 'تم اعتماد الطلب بنجاح.' : 'تم رفض الطلب.');
    }

    // ── Employee Side: My Requests ──
    public function myRequests(Request $request, LeavePolicyService $policyService)
    {
        $user = $request->user();
        $employee = Employee::with(['user', 'shifts'])->where('user_id', $user->id)->first();

        if (! $employee) {
            return redirect()->back()->with('error', 'لا يوجد سجل موظف مرتبط بحسابك.');
        }

        $myRequests = EmployeeRequest::with(['employee.user', 'employee.jobGrade', 'manager', 'steps.actor'])
            ->where('employee_id', $employee->id)
            ->latest()
            ->get();

        $academicYear = ($user->branch_id ? AcademicYear::currentForBranch($user->branch_id) : null)
            ?? AcademicYear::where('is_active', true)->first();

        $leaveOptions = $policyService->getEmployeeLeaveCatalog($employee, $academicYear);

        $leaveBalances = collect($leaveOptions)
            ->where('requires_balance', true)
            ->values()
            ->all();

        $workingDays = $policyService->resolveWorkingDays($employee, $academicYear, $user->branch_id ? (int) $user->branch_id : null);

        $holidays = Holiday::query()
            ->when($user->branch_id, function ($q) use ($user) {
                $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id'));
            })
            ->when($academicYear, function ($q) use ($academicYear) {
                $q->whereDate('end_date', '>=', $academicYear->start_date)
                    ->whereDate('start_date', '<=', $academicYear->end_date);
            })
            ->get(['id', 'name', 'start_date', 'end_date'])
            ->map(fn ($h) => [
                'id'         => $h->id,
                'name'       => $h->name,
                'start_date' => $h->start_date?->format('Y-m-d'),
                'end_date'   => $h->end_date?->format('Y-m-d'),
            ])
            ->values();

        return Inertia::render('HR/Requests/MyRequests', [
            'myRequests'    => $myRequests,
            'leaveBalances' => $leaveBalances,
            'leaveOptions'  => $leaveOptions,
            'workingDays'   => $workingDays,
            'holidays'      => $holidays,
            'academicYear'  => $academicYear ? ['id' => $academicYear->id, 'name' => $academicYear->name] : null,
            'types'         => EmployeeRequest::TYPES,
            'statuses'      => EmployeeRequest::STATUSES,
        ]);
    }

    // ── Employee: Submit new request ──
    public function store(
        Request $request,
        EmployeeRequestWorkflowService $workflowService,
        LeavePolicyService $policyService
    ) {
        $user = $request->user();
        $employee = Employee::with(['user', 'shifts'])->where('user_id', $user->id)->first();

        if (! $employee) {
            return back()->with('error', 'لا يوجد سجل موظف مرتبط بحسابك.');
        }

        $rules = [
            'type'               => 'required|in:' . implode(',', array_keys(EmployeeRequest::TYPES)),
            'employee_notes'     => 'nullable|string|max:1000',
            'employee_signature' => 'required|string', // base64
            'attachment'         => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ];

        $messages = [
            'attachment.mimes' => 'المرفق يجب أن يكون بصيغة PDF أو صورة (JPG, PNG, WEBP).',
            'attachment.max'   => 'حجم المرفق يجب ألا يتجاوز 5 ميجابايت.',
        ];

        if ($request->type === 'leave') {
            $rules['details.start_date'] = 'required|date';
            $rules['details.end_date'] = 'required|date|after_or_equal:details.start_date';
            $rules['details.leave_type_id'] = 'required|exists:leave_types,id';
            $rules['details.overflow_mode'] = 'nullable|in:within_balance,split_unpaid,exception,no_balance_required';

            $messages['details.start_date.required'] = 'تاريخ البداية مطلوب للإجازة.';
            $messages['details.end_date.required'] = 'تاريخ النهاية مطلوب للإجازة.';
            $messages['details.end_date.after_or_equal'] = 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية.';
            $messages['details.leave_type_id.required'] = 'نوع الإجازة مطلوب.';
        } else {
            $rules['details'] = 'nullable|array';
        }

        $request->validate($rules, $messages);

        $details = $request->details ?? [];
        $storedAttachmentPath = null;

        if ($request->hasFile('attachment')) {
            $storedAttachmentPath = $request->file('attachment')->store('hr/leave-attachments', 'public');
            $details['attachment_path'] = $storedAttachmentPath;
        }

        if ($request->type === 'leave') {
            $overflowMode = (string) ($details['overflow_mode'] ?? '');
            if ($overflowMode === 'exception' && trim((string) $request->employee_notes) === '') {
                if ($storedAttachmentPath) {
                    Storage::disk('public')->delete($storedAttachmentPath);
                }

                return back()->withErrors([
                    'employee_notes' => 'يرجى كتابة مبررات طلب الإجازة الاستثنائية في حقل الملاحظات.',
                ]);
            }

            $eval = $policyService->evaluateLeaveRequest($employee, $details);

            if (! $eval['ok']) {
                if ($storedAttachmentPath) {
                    Storage::disk('public')->delete($storedAttachmentPath);
                }

                return back()->withErrors([
                    $eval['field'] ?? 'details.leave_type_id' => $eval['error'],
                ]);
            }

            $details = $eval['normalized_details'];
        }

        $newRequest = new EmployeeRequest();
        $newRequest->employee_id    = $employee->id;
        $newRequest->branch_id      = $user->branch_id;
        $newRequest->type           = $request->type;
        $newRequest->details        = $details;
        $newRequest->employee_notes = $request->employee_notes;
        $newRequest->status         = 'pending';
        $newRequest->current_stage  = $workflowService->resolveInitialStage($employee, $request->type);

        if ($request->filled('employee_signature') && Str::startsWith($request->employee_signature, 'data:image')) {
            $newRequest->employee_signature = $this->saveBase64Signature($request->employee_signature, 'employee');
        }

        $newRequest->save();

        // إشعار فوري للجهة المختصة بالمرحلة الأولى (المدير المباشر / الصيانة / المشتريات / الحسابات / شؤون الموظفين)
        app(AutomaticNotificationService::class)->notifyNewEmployeeRequest($newRequest);

        $stageLabel = EmployeeRequest::STAGES[$newRequest->current_stage] ?? 'قيد المراجعة';

        return back()->with('success', "تم تقديم طلبك بنجاح ({$stageLabel}).");
    }

    private function saveBase64Signature(string $base64String, string $prefix): ?string
    {
        if (! preg_match('/^data:image\/(\w+);base64,/', $base64String, $type)) {
            return null;
        }
        $data = substr($base64String, strpos($base64String, ',') + 1);
        $ext = strtolower($type[1]);
        $decoded = base64_decode($data);
        $fileName = 'employee-requests/signatures/' . $prefix . '_' . uniqid() . '.' . $ext;
        Storage::disk('public')->put($fileName, $decoded);

        return $fileName;
    }
}
