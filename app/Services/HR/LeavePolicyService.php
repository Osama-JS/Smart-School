<?php

namespace App\Services\HR;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class LeavePolicyService
{
    private static ?bool $extendedLeaveTypeColumns = null;
    private static ?bool $extendedLeaveColumns = null;

    public static function resetSchemaCache(): void
    {
        self::$extendedLeaveTypeColumns = null;
        self::$extendedLeaveColumns = null;
    }

    public function hasExtendedLeaveTypeColumns(): bool
    {
        if (self::$extendedLeaveTypeColumns === null) {
            self::$extendedLeaveTypeColumns = Schema::hasColumn('leave_types', 'requires_balance')
                && Schema::hasColumn('leave_types', 'is_paid')
                && Schema::hasColumn('leave_types', 'allow_exception')
                && Schema::hasColumn('leave_types', 'requires_attachment')
                && Schema::hasColumn('leave_types', 'is_active');
        }

        return self::$extendedLeaveTypeColumns;
    }

    public function hasExtendedLeaveColumns(): bool
    {
        if (self::$extendedLeaveColumns === null) {
            self::$extendedLeaveColumns = Schema::hasColumn('leaves', 'counted_days')
                && Schema::hasColumn('leaves', 'paid_days')
                && Schema::hasColumn('leaves', 'unpaid_days')
                && Schema::hasColumn('leaves', 'is_paid')
                && Schema::hasColumn('leaves', 'is_exception')
                && Schema::hasColumn('leaves', 'employee_request_id')
                && Schema::hasColumn('leaves', 'attachment_path');
        }

        return self::$extendedLeaveColumns;
    }

    /**
     * Ensure an active "إجازة بدون راتب" leave type exists for the branch (or globally).
     */
    public function ensureDefaultUnpaidLeaveType(?int $branchId): ?LeaveType
    {
        if (! Schema::hasTable('leave_types')) {
            return null;
        }

        $hasExtended = $this->hasExtendedLeaveTypeColumns();

        $existing = LeaveType::query()
            ->when($branchId, fn ($q) => $q->forBranchOrGlobal($branchId))
            ->where(function ($q) use ($hasExtended) {
                $q->where('name', 'LIKE', '%بدون راتب%');
                if ($hasExtended) {
                    $q->orWhere(function ($sq) {
                        $sq->where('is_paid', false)
                            ->where('requires_balance', false);
                    });
                }
            })
            ->first();

        if ($existing) {
            if ($hasExtended && (! $existing->is_active || $existing->is_paid || $existing->requires_balance)) {
                $existing->forceFill([
                    'is_paid'          => false,
                    'requires_balance' => false,
                    'is_active'        => true,
                ])->save();
            }

            return $existing;
        }

        if (! $branchId && ! $this->isBranchIdNullable()) {
            return null;
        }

        $payload = [
            'branch_id'    => $branchId,
            'name'         => 'إجازة بدون راتب',
            'default_days' => 0,
        ];

        if ($hasExtended) {
            $payload = array_merge($payload, [
                'is_paid'              => false,
                'requires_balance'     => false,
                'max_days_per_request' => null,
                'allow_exception'      => false,
                'requires_attachment'  => false,
                'is_active'            => true,
            ]);
        }

        return LeaveType::create($payload);
    }

    private function isBranchIdNullable(): bool
    {
        try {
            $columns = Schema::getColumns('leave_types');
            foreach ($columns as $col) {
                if (($col['name'] ?? '') === 'branch_id') {
                    return (bool) ($col['nullable'] ?? false);
                }
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Auto-provision active-year balances for a single employee.
     */
    public function ensureEmployeeBalances(Employee $employee, ?AcademicYear $academicYear = null): void
    {
        $employee->loadMissing('user');
        $branchId = $employee->user?->branch_id ? (int) $employee->user->branch_id : null;

        $this->ensureDefaultUnpaidLeaveType($branchId);

        $academicYear = $academicYear
            ?? ($branchId ? AcademicYear::currentForBranch($branchId) : null)
            ?? AcademicYear::where('is_active', true)->first();

        if (! $academicYear) {
            return;
        }

        $hasExtended = $this->hasExtendedLeaveTypeColumns();

        $leaveTypes = LeaveType::query()
            ->forBranchOrGlobal($branchId)
            ->active()
            ->get()
            ->filter(function (LeaveType $type) use ($hasExtended) {
                if ($hasExtended && ! $type->requires_balance) {
                    return false;
                }

                return $type->default_days !== null;
            });

        if ($leaveTypes->isEmpty()) {
            return;
        }

        $now = now();
        $rows = $leaveTypes->map(fn (LeaveType $type) => [
            'employee_id'      => $employee->id,
            'academic_year_id' => $academicYear->id,
            'leave_type_id'    => $type->id,
            'total_days'       => max(0, (int) $type->default_days),
            'created_at'       => $now,
            'updated_at'       => $now,
        ])->values()->all();

        LeaveBalance::insertOrIgnore($rows);
    }

    /**
     * Auto-provision balances for all employees in the academic year's branch.
     */
    public function ensureBranchBalancesForYear(AcademicYear $academicYear): int
    {
        $branchId = $academicYear->branch_id ? (int) $academicYear->branch_id : null;
        $this->ensureDefaultUnpaidLeaveType($branchId);

        $hasExtended = $this->hasExtendedLeaveTypeColumns();

        $leaveTypes = LeaveType::query()
            ->forBranchOrGlobal($branchId)
            ->active()
            ->get()
            ->filter(function (LeaveType $type) use ($hasExtended) {
                if ($hasExtended && ! $type->requires_balance) {
                    return false;
                }

                return $type->default_days !== null;
            });

        if ($leaveTypes->isEmpty()) {
            return 0;
        }

        $employeeIds = Employee::query()
            ->when($branchId, function ($q) use ($branchId) {
                $q->whereHas('user', fn ($sq) => $sq->where('branch_id', $branchId));
            })
            ->pluck('id');

        if ($employeeIds->isEmpty()) {
            return 0;
        }

        $existingKeys = LeaveBalance::where('academic_year_id', $academicYear->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('leave_type_id', $leaveTypes->pluck('id'))
            ->get(['employee_id', 'leave_type_id'])
            ->mapWithKeys(fn ($b) => [$b->employee_id . '_' . $b->leave_type_id => true])
            ->all();

        $now = now();
        $inserts = [];

        foreach ($employeeIds as $empId) {
            foreach ($leaveTypes as $type) {
                $key = $empId . '_' . $type->id;
                if (isset($existingKeys[$key])) {
                    continue;
                }

                $inserts[] = [
                    'employee_id'      => $empId,
                    'academic_year_id' => $academicYear->id,
                    'leave_type_id'    => $type->id,
                    'total_days'       => max(0, (int) $type->default_days),
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];
            }
        }

        if (empty($inserts)) {
            return 0;
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            LeaveBalance::insertOrIgnore($chunk);
        }

        return count($inserts);
    }

    /**
     * Resolve working days of the week as sorted Carbon integers (0 = Sunday .. 6 = Saturday).
     *
     * @return int[]
     */
    public function resolveWorkingDays(?Employee $employee = null, ?AcademicYear $academicYear = null, ?int $branchId = null): array
    {
        if ($employee) {
            $employee->loadMissing('shifts');
            $shift = $employee->shifts->first(function ($s) use ($branchId) {
                return ! $branchId || (int) ($s->pivot->branch_id ?? 0) === $branchId;
            }) ?? $employee->shifts->first();

            if ($shift && ! empty($shift->pivot->working_days)) {
                $raw = $shift->pivot->working_days;
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                $normalized = $this->normalizeWorkingDaysArray($decoded);
                if (! empty($normalized)) {
                    return $normalized;
                }
            }
        }

        if ($academicYear && ! empty($academicYear->working_days)) {
            $normalized = $this->normalizeWorkingDaysArray($academicYear->working_days);
            if (! empty($normalized)) {
                return $normalized;
            }
        }

        return [0, 1, 2, 3, 4]; // Sunday - Thursday
    }

    /**
     * @param  mixed  $raw
     * @return int[]
     */
    private function normalizeWorkingDaysArray(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $nameMap = [
            '0' => 0, 'sunday' => 0, 'sun' => 0, 'الأحد' => 0, 'الاحد' => 0,
            '1' => 1, 'monday' => 1, 'mon' => 1, 'الإثنين' => 1, 'الاثنين' => 1,
            '2' => 2, 'tuesday' => 2, 'tue' => 2, 'الثلاثاء' => 2,
            '3' => 3, 'wednesday' => 3, 'wed' => 3, 'الأربعاء' => 3, 'الاربعاء' => 3,
            '4' => 4, 'thursday' => 4, 'thu' => 4, 'الخميس' => 4,
            '5' => 5, 'friday' => 5, 'fri' => 5, 'الجمعة' => 5,
            '6' => 6, 'saturday' => 6, 'sat' => 6, 'السبت' => 6,
        ];

        $days = [];
        foreach ($raw as $item) {
            if (is_int($item) && $item >= 0 && $item <= 6) {
                $days[] = $item;
                continue;
            }

            $key = mb_strtolower(trim((string) $item));
            if (isset($nameMap[$key])) {
                $days[] = $nameMap[$key];
            }
        }

        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    public function getBranchHolidays(Carbon $startDate, Carbon $endDate, ?int $branchId = null): Collection
    {
        return Holiday::query()
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->when($branchId, function ($q) use ($branchId) {
                $q->where(function ($sq) use ($branchId) {
                    $sq->where('branch_id', $branchId)->orWhereNull('branch_id');
                });
            })
            ->get(['id', 'name', 'start_date', 'end_date', 'branch_id']);
    }

    /**
     * Compute effective working leave days by excluding weekly days off and official holidays.
     *
     * @return array{
     *   calendar_days: int,
     *   effective_days: int,
     *   weekend_days: int,
     *   holiday_days: int,
     *   excluded_days: int,
     *   working_dates: string[]
     * }
     */
    public function calculateEffectiveDays(
        Carbon $startDate,
        Carbon $endDate,
        ?Employee $employee = null,
        ?AcademicYear $academicYear = null,
        ?int $branchId = null,
        ?Collection $prefetchedHolidays = null
    ): array {
        $start = $startDate->copy()->startOfDay();
        $end = $endDate->copy()->startOfDay();

        if ($end->lt($start)) {
            return [
                'calendar_days'  => 0,
                'effective_days' => 0,
                'weekend_days'   => 0,
                'holiday_days'   => 0,
                'excluded_days'  => 0,
                'working_dates'  => [],
            ];
        }

        $resolvedBranchId = $branchId
            ?? ($employee?->user?->branch_id ? (int) $employee->user->branch_id : null)
            ?? ($academicYear?->branch_id ? (int) $academicYear->branch_id : null);

        $workingDays = $this->resolveWorkingDays($employee, $academicYear, $resolvedBranchId);
        $holidays = $prefetchedHolidays ?? $this->getBranchHolidays($start, $end, $resolvedBranchId);

        $holidayRanges = $holidays->map(fn ($h) => [
            'start' => Carbon::parse($h->start_date)->format('Y-m-d'),
            'end'   => Carbon::parse($h->end_date)->format('Y-m-d'),
        ])->all();

        $calendarDays = 0;
        $weekendDays = 0;
        $holidayDays = 0;
        $workingDates = [];

        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $calendarDays++;
            $dateStr = $cursor->format('Y-m-d');

            if (! in_array($cursor->dayOfWeek, $workingDays, true)) {
                $weekendDays++;
                continue;
            }

            $isHoliday = false;
            foreach ($holidayRanges as $range) {
                if ($dateStr >= $range['start'] && $dateStr <= $range['end']) {
                    $isHoliday = true;
                    break;
                }
            }

            if ($isHoliday) {
                $holidayDays++;
                continue;
            }

            $workingDates[] = $dateStr;
        }

        $effectiveDays = count($workingDates);

        return [
            'calendar_days'  => $calendarDays,
            'effective_days' => $effectiveDays,
            'weekend_days'   => $weekendDays,
            'holiday_days'   => $holidayDays,
            'excluded_days'  => $calendarDays - $effectiveDays,
            'working_dates'  => $workingDates,
        ];
    }

    /**
     * Batch-hydrate precomputed used_days on a collection of LeaveBalance models (0 N+1 queries).
     */
    public function hydrateUsedDays(Collection $balances, ?int $branchId = null): Collection
    {
        if ($balances->isEmpty()) {
            return $balances;
        }

        $employeeIds = $balances->pluck('employee_id')->unique()->filter()->values();
        $yearIds = $balances->pluck('academic_year_id')->unique()->filter()->values();
        $typeIds = $balances->pluck('leave_type_id')->unique()->filter()->values();

        if ($employeeIds->isEmpty() || $yearIds->isEmpty() || $typeIds->isEmpty()) {
            $balances->each(fn (LeaveBalance $b) => $b->setPrecomputedUsedDays(0));

            return $balances;
        }

        $approvedLeaves = Leave::query()
            ->where('status', 'approved')
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('academic_year_id', $yearIds)
            ->whereIn('leave_type_id', $typeIds)
            ->get();

        $usageMap = [];

        if ($approvedLeaves->isNotEmpty()) {
            $needsDateCalc = $approvedLeaves->contains(fn (Leave $l) => $l->paid_days === null && $l->counted_days === null);
            $holidays = collect();
            $employees = collect();
            $years = collect();

            if ($needsDateCalc) {
                $minDate = Carbon::parse($approvedLeaves->min('start_date'));
                $maxDate = Carbon::parse($approvedLeaves->max('end_date'));
                $holidays = $this->getBranchHolidays($minDate, $maxDate, $branchId);
                $employees = Employee::with(['user:id,branch_id', 'shifts'])->whereIn('id', $employeeIds)->get()->keyBy('id');
                $years = AcademicYear::whereIn('id', $yearIds)->get()->keyBy('id');
            }

            foreach ($approvedLeaves as $leave) {
                $key = $leave->employee_id . '_' . $leave->academic_year_id . '_' . $leave->leave_type_id;

                if ($leave->paid_days !== null) {
                    $days = (int) $leave->paid_days;
                } elseif ($leave->counted_days !== null) {
                    $days = (int) $leave->counted_days;
                } else {
                    $emp = $employees->get($leave->employee_id);
                    $yr = $years->get($leave->academic_year_id);
                    $days = $this->calculateEffectiveDays(
                        Carbon::parse($leave->start_date),
                        Carbon::parse($leave->end_date),
                        $emp,
                        $yr,
                        $emp?->user?->branch_id ?? $branchId,
                        $holidays
                    )['effective_days'];
                }

                $usageMap[$key] = ($usageMap[$key] ?? 0) + max(0, $days);
            }
        }

        foreach ($balances as $balance) {
            $key = $balance->employee_id . '_' . $balance->academic_year_id . '_' . $balance->leave_type_id;
            $balance->setPrecomputedUsedDays((int) ($usageMap[$key] ?? 0));
        }

        return $balances;
    }

    /**
     * Build the full catalog of active leave types merged with active-year balances & pending days.
     */
    public function getEmployeeLeaveCatalog(Employee $employee, ?AcademicYear $academicYear = null): array
    {
        $employee->loadMissing(['user', 'shifts']);
        $branchId = $employee->user?->branch_id ? (int) $employee->user->branch_id : null;

        $academicYear = $academicYear
            ?? ($branchId ? AcademicYear::currentForBranch($branchId) : null)
            ?? AcademicYear::where('is_active', true)->first();

        $this->ensureEmployeeBalances($employee, $academicYear);

        $leaveTypes = LeaveType::query()
            ->forBranchOrGlobal($branchId)
            ->active()
            ->orderByDesc('requires_balance')
            ->orderByDesc('is_paid')
            ->orderBy('name')
            ->get();

        $balances = collect();
        if ($academicYear) {
            $balances = LeaveBalance::with('leaveType')
                ->where('employee_id', $employee->id)
                ->where('academic_year_id', $academicYear->id)
                ->get();
            $this->hydrateUsedDays($balances, $branchId);
        }
        $balanceByType = $balances->keyBy('leave_type_id');

        $pendingDaysByType = $this->getPendingLeaveDaysByType($employee, $academicYear, $branchId);
        $hasExtended = $this->hasExtendedLeaveTypeColumns();

        return $leaveTypes->map(function (LeaveType $type) use ($balanceByType, $pendingDaysByType, $hasExtended) {
            $requiresBalance = $hasExtended
                ? (bool) $type->requires_balance
                : ! str_contains((string) $type->name, 'بدون راتب');
            $isPaid = $hasExtended
                ? (bool) $type->is_paid
                : ! str_contains((string) $type->name, 'بدون راتب');

            $bal = $balanceByType->get($type->id);
            $usedDays = $bal ? (int) $bal->used_days : 0;
            $pendingDays = (int) ($pendingDaysByType[$type->id] ?? 0);

            if ($requiresBalance) {
                $totalDays = $bal ? (int) $bal->total_days : (int) ($type->default_days ?? 0);
                $remainingDays = max(0, $totalDays - $usedDays);
                $availableDays = max(0, $remainingDays - $pendingDays);
                $overdraftDays = max(0, $usedDays - $totalDays);
            } else {
                $totalDays = null;
                $remainingDays = null;
                $availableDays = null;
                $overdraftDays = 0;
            }

            return [
                'id'                   => $bal?->id,
                'balance_id'           => $bal?->id,
                'leave_type_id'        => $type->id,
                'leave_type_name'      => $type->name,
                'default_days'         => (int) ($type->default_days ?? 0),
                'is_paid'              => $isPaid,
                'requires_balance'     => $requiresBalance,
                'max_days_per_request' => $hasExtended ? ($type->max_days_per_request ? (int) $type->max_days_per_request : null) : null,
                'allow_exception'      => $hasExtended ? (bool) $type->allow_exception : false,
                'requires_attachment'  => $hasExtended ? (bool) $type->requires_attachment : false,
                'is_active'            => $hasExtended ? (bool) $type->is_active : true,
                'total_days'           => $totalDays,
                'used_days'            => $usedDays,
                'pending_days'         => $pendingDays,
                'remaining_days'       => $remainingDays,
                'available_days'       => $availableDays,
                'overdraft_days'       => $overdraftDays,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, int>
     */
    private function getPendingLeaveDaysByType(
        Employee $employee,
        ?AcademicYear $academicYear,
        ?int $branchId,
        ?int $ignoreRequestId = null
    ): array {
        $pendingRequests = EmployeeRequest::where('employee_id', $employee->id)
            ->where('type', 'leave')
            ->where('status', 'pending')
            ->when($ignoreRequestId, fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->get(['id', 'details']);

        if ($pendingRequests->isEmpty()) {
            return [];
        }

        $holidays = null;
        if ($pendingRequests->contains(fn ($r) => empty($r->details['paid_days']) && empty($r->details['counted_days']))) {
            $dates = $pendingRequests->flatMap(fn ($r) => array_filter([
                $r->details['start_date'] ?? null,
                $r->details['end_date'] ?? null,
            ]));
            if ($dates->isNotEmpty()) {
                $minDate = Carbon::parse($dates->min());
                $maxDate = Carbon::parse($dates->max());
                $holidays = $this->getBranchHolidays($minDate, $maxDate, $branchId);
            }
        }

        $map = [];
        foreach ($pendingRequests as $req) {
            $d = $req->details ?? [];
            $typeId = (int) ($d['leave_type_id'] ?? 0);
            if ($typeId <= 0 || empty($d['start_date']) || empty($d['end_date'])) {
                continue;
            }

            if ($academicYear && $academicYear->start_date && $academicYear->end_date) {
                $reqStart = Carbon::parse($d['start_date']);
                if ($reqStart->lt($academicYear->start_date) || $reqStart->gt($academicYear->end_date)) {
                    continue;
                }
            }

            if (isset($d['paid_days'])) {
                $days = (int) $d['paid_days'];
            } elseif (isset($d['counted_days'])) {
                $days = (int) $d['counted_days'];
            } else {
                $days = $this->calculateEffectiveDays(
                    Carbon::parse($d['start_date']),
                    Carbon::parse($d['end_date']),
                    $employee,
                    $academicYear,
                    $branchId,
                    $holidays
                )['effective_days'];
            }

            $map[$typeId] = ($map[$typeId] ?? 0) + max(0, $days);
        }

        return $map;
    }

    /**
     * Evaluate a leave submission or approval request across all business rules.
     *
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   field?: string,
     *   academic_year?: AcademicYear,
     *   leave_type?: LeaveType,
     *   normalized_details?: array<string, mixed>,
     *   working_dates?: string[]
     * }
     */
    public function evaluateLeaveRequest(
        Employee $employee,
        array $details,
        ?int $ignoreRequestId = null,
        ?int $ignoreLeaveId = null,
        bool $isApprovalStage = false,
        bool $isExecutiveOverride = false,
        ?AcademicYear $explicitAcademicYear = null
    ): array {
        $employee->loadMissing(['user', 'shifts']);
        $branchId = $employee->user?->branch_id ? (int) $employee->user->branch_id : null;

        $academicYear = $explicitAcademicYear
            ?? ($branchId ? AcademicYear::currentForBranch($branchId) : null)
            ?? AcademicYear::where('is_active', true)->first();

        if (! $academicYear) {
            return [
                'ok'    => false,
                'field' => 'details.leave_type_id',
                'error' => 'لا توجد سنة دراسية نشطة حالياً في فرعك لتقديم أو اعتماد طلب إجازة.',
            ];
        }

        $leaveTypeId = (int) ($details['leave_type_id'] ?? 0);
        if ($leaveTypeId <= 0) {
            return [
                'ok'    => false,
                'field' => 'details.leave_type_id',
                'error' => 'يرجى تحديد نوع الإجازة المطلوبة.',
            ];
        }

        $leaveType = LeaveType::find($leaveTypeId);
        if (! $leaveType) {
            return [
                'ok'    => false,
                'field' => 'details.leave_type_id',
                'error' => 'نوع الإجازة المختار غير موجود.',
            ];
        }

        $hasExtended = $this->hasExtendedLeaveTypeColumns();
        if ($hasExtended && ! $leaveType->is_active && ! $isApprovalStage && ! $isExecutiveOverride) {
            return [
                'ok'    => false,
                'field' => 'details.leave_type_id',
                'error' => 'نوع الإجازة المختار غير مفعل حالياً.',
            ];
        }

        if ($leaveType->branch_id && $branchId && (int) $leaveType->branch_id !== $branchId) {
            return [
                'ok'    => false,
                'field' => 'details.leave_type_id',
                'error' => 'نوع الإجازة المختار لا يتبع فرع الموظف.',
            ];
        }

        $startRaw = $details['start_date'] ?? null;
        $endRaw = $details['end_date'] ?? null;
        if (empty($startRaw) || empty($endRaw)) {
            return [
                'ok'    => false,
                'field' => 'details.start_date',
                'error' => 'تاريخ بداية ونهاية الإجازة مطلوبان.',
            ];
        }

        $startDate = Carbon::parse($startRaw)->startOfDay();
        $endDate = Carbon::parse($endRaw)->startOfDay();

        if ($endDate->lt($startDate)) {
            return [
                'ok'    => false,
                'field' => 'details.end_date',
                'error' => 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية.',
            ];
        }

        $dayStats = $this->calculateEffectiveDays($startDate, $endDate, $employee, $academicYear, $branchId);
        $effectiveDays = $dayStats['effective_days'];

        if ($effectiveDays <= 0) {
            return [
                'ok'    => false,
                'field' => 'details.end_date',
                'error' => 'الفترة المحددة تقع بالكامل ضمن عطلة أسبوعية أو إجازة رسمية ولا تتضمن أيام عمل فعلية.',
            ];
        }

        $attachmentPath = ! empty($details['attachment_path']) ? (string) $details['attachment_path'] : null;
        if (! $isApprovalStage && ! $isExecutiveOverride && $hasExtended && $leaveType->requires_attachment && empty($attachmentPath)) {
            return [
                'ok'    => false,
                'field' => 'attachment',
                'error' => 'هذا النوع من الإجازات يتطلب إرفاق مستند أو تقرير معتمد.',
            ];
        }

        // 1. Check approved Leaves overlap
        $startStr = $startDate->format('Y-m-d');
        $endStr = $endDate->format('Y-m-d');

        $hasOverlapLeave = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->when($ignoreLeaveId, fn ($q) => $q->where('id', '!=', $ignoreLeaveId))
            ->whereDate('start_date', '<=', $endStr)
            ->whereDate('end_date', '>=', $startStr)
            ->exists();

        if ($hasOverlapLeave) {
            return [
                'ok'    => false,
                'field' => 'details.start_date',
                'error' => 'يوجد للموظف إجازة معتمدة مسبقاً تتعارض مع التواريخ المطلوبة.',
            ];
        }

        // 2. Check EmployeeRequest leave overlap
        $targetRequestStatuses = $isApprovalStage ? ['pending'] : ['pending', 'approved'];
        $hasOverlapRequest = EmployeeRequest::where('employee_id', $employee->id)
            ->where('type', 'leave')
            ->whereIn('status', $targetRequestStatuses)
            ->when($ignoreRequestId, fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->get(['id', 'details'])
            ->contains(function (EmployeeRequest $req) use ($startDate, $endDate) {
                $d = $req->details ?? [];
                if (empty($d['start_date']) || empty($d['end_date'])) {
                    return false;
                }
                $rs = Carbon::parse($d['start_date'])->startOfDay();
                $re = Carbon::parse($d['end_date'])->startOfDay();

                return $rs->lte($endDate) && $re->gte($startDate);
            });

        if ($hasOverlapRequest) {
            return [
                'ok'    => false,
                'field' => 'details.start_date',
                'error' => 'يوجد طلب إجازة آخر معلق أو معتمد يتعارض مع التواريخ المطلوبة.',
            ];
        }

        $requiresBalance = $hasExtended
            ? (bool) $leaveType->requires_balance
            : ! str_contains((string) $leaveType->name, 'بدون راتب');
        $isPaidType = $hasExtended
            ? (bool) $leaveType->is_paid
            : ! str_contains((string) $leaveType->name, 'بدون راتب');
        $allowException = $hasExtended ? (bool) $leaveType->allow_exception : false;
        $maxDaysPerRequest = $hasExtended && $leaveType->max_days_per_request ? (int) $leaveType->max_days_per_request : null;

        $paidDays = 0;
        $unpaidDays = 0;
        $isException = false;
        $exceptionDays = 0;
        $rawMode = (string) ($details['overflow_mode'] ?? '');
        if ($rawMode === '' && filter_var($details['is_exception'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $rawMode = 'exception';
        }
        $overflowMode = 'within_balance';

        if (! $requiresBalance) {
            if (! $isExecutiveOverride && $maxDaysPerRequest !== null && $effectiveDays > $maxDaysPerRequest) {
                return [
                    'ok'    => false,
                    'field' => 'details.end_date',
                    'error' => "تتجاوز المدة المطلوبة ({$effectiveDays} يوم عمل) الحد الأقصى المسموح به للطلب الواحد ({$maxDaysPerRequest} يوم).",
                ];
            }

            $paidDays = $isPaidType ? $effectiveDays : 0;
            $unpaidDays = $isPaidType ? 0 : $effectiveDays;
            $overflowMode = 'no_balance_required';
        } else {
            $this->ensureEmployeeBalances($employee, $academicYear);

            $balance = LeaveBalance::with(['employee.user', 'employee.shifts', 'academicYear'])
                ->where('employee_id', $employee->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('leave_type_id', $leaveType->id)
                ->first();

            if (! $balance) {
                if ($isExecutiveOverride) {
                    $paidDays = $isPaidType ? $effectiveDays : 0;
                    $unpaidDays = $isPaidType ? 0 : $effectiveDays;
                    $isException = true;
                    $exceptionDays = $effectiveDays;
                    $overflowMode = 'exception';
                } elseif ($rawMode === 'exception' && $allowException) {
                    $paidDays = $isPaidType ? $effectiveDays : 0;
                    $unpaidDays = $isPaidType ? 0 : $effectiveDays;
                    $isException = true;
                    $exceptionDays = $effectiveDays;
                    $overflowMode = 'exception';
                } else {
                    return [
                        'ok'    => false,
                        'field' => 'details.leave_type_id',
                        'error' => 'لا يوجد رصيد متاح من هذا النوع في السنة الدراسية الحالية. يمكنك اختيار «إجازة بدون راتب» كبديل متاح.',
                    ];
                }
            } else {
                $usedDays = (int) $balance->used_days;
                if ($ignoreLeaveId) {
                    $existingLeave = Leave::find($ignoreLeaveId);
                    if ($existingLeave && $existingLeave->status === 'approved'
                        && (int) $existingLeave->academic_year_id === (int) $academicYear->id
                        && (int) $existingLeave->leave_type_id === (int) $leaveType->id) {
                        $oldDeducted = $existingLeave->paid_days ?? $existingLeave->counted_days ?? $this->calculateEffectiveDays(
                            Carbon::parse($existingLeave->start_date),
                            Carbon::parse($existingLeave->end_date),
                            $employee,
                            $academicYear,
                            $branchId
                        )['effective_days'];
                        $usedDays = max(0, $usedDays - (int) $oldDeducted);
                    }
                }

                $pendingDays = 0;
                if (! $isApprovalStage) {
                    $pendingMap = $this->getPendingLeaveDaysByType($employee, $academicYear, $branchId, $ignoreRequestId);
                    $pendingDays = (int) ($pendingMap[$leaveType->id] ?? 0);
                }

                $availableDays = max(0, (int) $balance->total_days - $usedDays - $pendingDays);

                if ($effectiveDays <= $availableDays) {
                    $paidDays = $isPaidType ? $effectiveDays : 0;
                    $unpaidDays = $isPaidType ? 0 : $effectiveDays;
                    $overflowMode = 'within_balance';
                } else {
                    $shortfall = $effectiveDays - $availableDays;

                    if ($isExecutiveOverride) {
                        $paidDays = $isPaidType ? $effectiveDays : 0;
                        $unpaidDays = $isPaidType ? 0 : $effectiveDays;
                        $isException = true;
                        $exceptionDays = $shortfall;
                        $overflowMode = 'exception';
                    } elseif ($rawMode === 'split_unpaid') {
                        $paidDays = $isPaidType ? $availableDays : 0;
                        $unpaidDays = $isPaidType ? $shortfall : $effectiveDays;
                        $overflowMode = 'split_unpaid';
                    } elseif ($rawMode === 'exception' && ($allowException || $isApprovalStage)) {
                        $paidDays = $isPaidType ? $effectiveDays : 0;
                        $unpaidDays = $isPaidType ? 0 : $effectiveDays;
                        $isException = true;
                        $exceptionDays = $shortfall;
                        $overflowMode = 'exception';
                    } else {
                        $guidance = $allowException
                            ? 'يمكنك اختيار «تقسيم المدة (مدفوع + بدون راتب)» أو «إجازة بدون راتب» أو «رفع كطلب استثنائي مسبب».'
                            : 'يمكنك اختيار «إجازة بدون راتب» أو «تقسيم المدة تلقائياً (مدفوع + بدون راتب)».';

                        return [
                            'ok'    => false,
                            'field' => 'details.end_date',
                            'error' => "الرصيد المتاح ({$availableDays} يوم) أقل من أيام العمل المطلوبة ({$effectiveDays} يوم). {$guidance}",
                        ];
                    }
                }
            }
        }

        $isResultPaid = $paidDays > 0 ? true : false;

        $normalizedDetails = array_merge($details, [
            'leave_type_id'   => $leaveType->id,
            'leave_type_name' => $leaveType->name,
            'start_date'      => $startStr,
            'end_date'        => $endStr,
            'calendar_days'   => $dayStats['calendar_days'],
            'counted_days'    => $effectiveDays,
            'excluded_days'   => $dayStats['excluded_days'],
            'paid_days'       => $paidDays,
            'unpaid_days'     => $unpaidDays,
            'is_paid'         => $isResultPaid,
            'is_exception'    => $isException,
            'exception_days'  => $exceptionDays,
            'overflow_mode'   => $overflowMode,
        ]);

        if ($attachmentPath) {
            $normalizedDetails['attachment_path'] = $attachmentPath;
        }

        return [
            'ok'                 => true,
            'academic_year'      => $academicYear,
            'leave_type'         => $leaveType,
            'normalized_details' => $normalizedDetails,
            'working_dates'      => $dayStats['working_dates'],
        ];
    }

    /**
     * Create an approved Leave record (idempotently) and mark working-day Attendance rows as 'leave'.
     */
    public function createApprovedLeaveAndSyncAttendance(
        Employee $employee,
        ?AcademicYear $academicYear,
        array $normalizedDetails,
        ?string $reason = null,
        ?int $employeeRequestId = null,
        ?array $workingDates = null
    ): ?Leave {
        $startStr = $normalizedDetails['start_date'] ?? null;
        $endStr = $normalizedDetails['end_date'] ?? null;
        if (! $startStr || ! $endStr) {
            return null;
        }

        $startDate = Carbon::parse($startStr)->format('Y-m-d');
        $endDate = Carbon::parse($endStr)->format('Y-m-d');

        $existing = Leave::where('employee_id', $employee->id)
            ->whereDate('start_date', $startDate)
            ->whereDate('end_date', $endDate)
            ->where('status', 'approved')
            ->first();

        if (! $existing) {
            $payload = [
                'employee_id'      => $employee->id,
                'leave_type_id'    => $normalizedDetails['leave_type_id'] ?? null,
                'academic_year_id' => $academicYear?->id,
                'start_date'       => $startDate,
                'end_date'         => $endDate,
                'reason'           => $reason ?: 'طلب إجازة معتمد',
                'status'           => 'approved',
            ];

            if ($this->hasExtendedLeaveColumns()) {
                $payload = array_merge($payload, [
                    'employee_request_id' => $employeeRequestId,
                    'counted_days'        => $normalizedDetails['counted_days'] ?? null,
                    'paid_days'           => $normalizedDetails['paid_days'] ?? null,
                    'unpaid_days'         => (int) ($normalizedDetails['unpaid_days'] ?? 0),
                    'is_paid'             => (bool) ($normalizedDetails['is_paid'] ?? true),
                    'is_exception'        => (bool) ($normalizedDetails['is_exception'] ?? false),
                    'attachment_path'     => $normalizedDetails['attachment_path'] ?? null,
                ]);
            }

            $existing = Leave::create($payload);
        }

        $dates = $workingDates;
        if ($dates === null) {
            $dates = $this->calculateEffectiveDays(
                Carbon::parse($startDate),
                Carbon::parse($endDate),
                $employee,
                $academicYear,
                $employee->user?->branch_id
            )['working_dates'];
        }

        if (! empty($dates)) {
            Attendance::where('employee_id', $employee->id)
                ->whereIn('date', $dates)
                ->whereIn('status', ['absent', 'excused'])
                ->update(['status' => 'leave']);
        }

        return $existing;
    }
}
