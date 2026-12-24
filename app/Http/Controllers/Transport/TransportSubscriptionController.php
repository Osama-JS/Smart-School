<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\FinanceSetting;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Services\Transport\TransportSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportSubscriptionController extends Controller
{
    use ResolvesTransportBranch;

    public function __construct(
        private readonly TransportSubscriptionService $subscriptionService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $statsBase = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId));

        $stats = [
            'total' => (clone $statsBase)->count(),
            'active' => (clone $statsBase)->where('status', StudentTransportSubscription::STATUS_ACTIVE)->count(),
            'suspended' => (clone $statsBase)->where('status', StudentTransportSubscription::STATUS_SUSPENDED)->count(),
            'cancelled' => (clone $statsBase)->where('status', StudentTransportSubscription::STATUS_CANCELLED)->count(),
            'active_fees_total' => round((float) (clone $statsBase)
                ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                ->sum('agreed_fee'), 2),
        ];

        $activeStudentIds = (clone $statsBase)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->pluck('student_id')
            ->all();

        $subscriptions = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,phone',
                'student.currentEnrollment.division.grade.section:id,name',
                'enrollment.division.grade.section:id,name',
                'route.vehicle:id,bus_number,plate_number,capacity',
                'route.zone:id,name',
                'pickupStop:id,name,morning_time',
                'dropoffStop:id,name,evening_time',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($request->filled('route_id'), fn ($q) => $q->where('route_id', (int) $request->input('route_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('division_id'), function ($q) use ($request) {
                $divisionId = (int) $request->input('division_id');
                $q->where(function ($subQ) use ($divisionId) {
                    $subQ->whereHas('enrollment', fn ($eq) => $eq->where('division_id', $divisionId))
                        ->orWhere(function ($fb) use ($divisionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
                        });
                });
            })
            ->when($request->filled('grade_id') && !$request->filled('division_id'), function ($q) use ($request) {
                $gradeId = (int) $request->input('grade_id');
                $q->where(function ($subQ) use ($gradeId) {
                    $subQ->whereHas('enrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId))
                        ->orWhere(function ($fb) use ($gradeId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
                        });
                });
            })
            ->when($request->filled('section_id') && !$request->filled('grade_id') && !$request->filled('division_id'), function ($q) use ($request) {
                $sectionId = (int) $request->input('section_id');
                $q->where(function ($subQ) use ($sectionId) {
                    $subQ->whereHas('enrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId))
                        ->orWhere(function ($fb) use ($sectionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId));
                        });
                });
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = trim($request->input('search'));
                $q->whereHas('student.user', fn ($uq) => $uq->where('name', 'like', "%{$term}%"));
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $routes = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with([
                'stops' => fn ($q) => $q->where('is_active', true)->select('id', 'route_id', 'name', 'sort_order', 'morning_time', 'evening_time'),
                'vehicle:id,bus_number,capacity',
                'zone:id,name,round_trip_fee,one_way_fee',
            ])
            ->withCount([
                'activeSubscriptions' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $students = Student::with([
            'user:id,name,phone,branch_id',
            'currentEnrollment.division.grade.section:id,name',
        ])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId))
            ->get()
            ->map(function ($s) use ($activeStudentIds) {
                $division = $s->currentEnrollment?->division;
                $grade = $division?->grade;
                $section = $grade?->section;
                return [
                    'id' => $s->id,
                    'name' => $s->user?->name ?? "طالب #{$s->id}",
                    'phone' => $s->user?->phone,
                    'section_id' => $section?->id,
                    'section_name' => $section?->name,
                    'grade_id' => $grade?->id,
                    'grade_name' => $grade?->name,
                    'division_id' => $division?->id,
                    'division_name' => $division?->name,
                    'grade_label' => trim(implode(' - ', array_filter([$section?->name, $grade?->name, $division?->name]))),
                    'wants_transport' => (bool) $s->transport_subscription,
                    'has_active_subscription' => in_array($s->id, $activeStudentIds, true),
                ];
            })
            ->sortBy('name')
            ->values();

        $pendingAssignmentStudents = $students
            ->filter(fn (array $s) => $s['wants_transport'] && !$s['has_active_subscription'])
            ->values();

        $stats['pending_assignment'] = $pendingAssignmentStudents->count();

        $sections = Section::where('branch_id', $branchId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $grades = Grade::where('branch_id', $branchId)
            ->orderBy('name')
            ->get(['id', 'name', 'section_id']);

        $divisions = Division::where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get(['id', 'name', 'grade_id']);

        $currencySymbol = 'ريال';
        if (Schema::hasTable('finance_settings')) {
            $currencySymbol = FinanceSetting::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->value('currency_symbol') ?: 'ريال';
        }

        return Inertia::render('Transport/Subscriptions/Index', [
            'subscriptions' => $subscriptions,
            'stats' => $stats,
            'currencySymbol' => $currencySymbol,
            'routes' => $routes,
            'students' => $students,
            'pendingAssignmentStudents' => $pendingAssignmentStudents,
            'sections' => $sections,
            'grades' => $grades,
            'divisions' => $divisions,
            'academicYears' => AcademicYear::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->select('id', 'name', 'is_active')
                ->orderByDesc('id')
                ->get(),
            'academicYearId' => $academicYearId,
            'filters' => $request->only(['route_id', 'status', 'search', 'academic_year_id', 'section_id', 'grade_id', 'division_id']),
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'route_id' => ['required', 'exists:transport_routes,id'],
            'pickup_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'dropoff_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'direction' => ['required', Rule::in([
                StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
                StudentTransportSubscription::DIRECTION_DROPOFF_ONLY,
            ])],
            'seat_number' => ['nullable', 'string', 'max:20'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'agreed_fee' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $route = TransportRoute::withoutGlobalScope('branch_isolation')->findOrFail($validated['route_id']);
        $this->authorizeTransportBranch($route->branch_id);
        if ($route->branch_id !== $branchId && !$this->canSwitchTransportBranches()) {
            abort(403, 'غير مصرح لك بالتسجيل في مسار فرع آخر.');
        }

        $this->subscriptionService->createSubscription($validated, (int) auth()->id());

        return back()->with('success', 'تم تسجيل اشتراك النقل للطالب بنجاح.');
    }

    public function bulkStore(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'route_id' => ['required', 'exists:transport_routes,id'],
            'pickup_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'dropoff_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'direction' => ['required', Rule::in([
                StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
                StudentTransportSubscription::DIRECTION_DROPOFF_ONLY,
            ])],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'agreed_fee' => ['nullable', 'numeric', 'min:0'],
            'auto_assign_seats' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'student_ids.required' => 'يجب اختيار طالب واحد على الأقل للتوزيع.',
            'student_ids.min' => 'يجب اختيار طالب واحد على الأقل للتوزيع.',
        ]);

        $route = TransportRoute::withoutGlobalScope('branch_isolation')->findOrFail($validated['route_id']);
        $this->authorizeTransportBranch($route->branch_id);
        if ($route->branch_id !== $branchId && !$this->canSwitchTransportBranches()) {
            abort(403, 'غير مصرح لك بالتسجيل في مسار فرع آخر.');
        }

        $result = $this->subscriptionService->bulkCreateSubscriptions($validated, (int) auth()->id());

        return back()->with('success', "تم توزيع ({$result['created_count']}) طالب على المسار «{$result['route_name']}» بنجاح.");
    }

    public function update(Request $request, StudentTransportSubscription $subscription)
    {
        $this->authorizeTransportBranch($subscription->branch_id);

        $validated = $request->validate([
            'route_id' => ['required', 'exists:transport_routes,id'],
            'pickup_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'dropoff_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'direction' => ['required', Rule::in([
                StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
                StudentTransportSubscription::DIRECTION_DROPOFF_ONLY,
            ])],
            'seat_number' => ['nullable', 'string', 'max:20'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'agreed_fee' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in([
                StudentTransportSubscription::STATUS_ACTIVE,
                StudentTransportSubscription::STATUS_SUSPENDED,
                StudentTransportSubscription::STATUS_CANCELLED,
            ])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->subscriptionService->updateSubscription($subscription, $validated);

        return back()->with('success', 'تم تحديث اشتراك النقل بنجاح.');
    }

    public function transfer(Request $request, StudentTransportSubscription $subscription)
    {
        $this->authorizeTransportBranch($subscription->branch_id);

        $validated = $request->validate([
            'route_id' => ['required', 'exists:transport_routes,id'],
            'pickup_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'dropoff_stop_id' => ['nullable', 'exists:transport_stops,id'],
            'seat_number' => ['nullable', 'string', 'max:20'],
        ]);

        $this->subscriptionService->transferRoute(
            $subscription,
            (int) $validated['route_id'],
            $validated['pickup_stop_id'] ? (int) $validated['pickup_stop_id'] : null,
            $validated['dropoff_stop_id'] ? (int) $validated['dropoff_stop_id'] : null,
            $validated['seat_number'] ?? null
        );

        return back()->with('success', 'تم نقل الطالب إلى المسار الجديد بنجاح.');
    }

    public function suspend(Request $request, StudentTransportSubscription $subscription)
    {
        $this->authorizeTransportBranch($subscription->branch_id);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->subscriptionService->suspendSubscription($subscription, $validated['reason'] ?? null);

        return back()->with('success', 'تم تعليق اشتراك النقل مؤقتاً.');
    }

    public function reactivate(StudentTransportSubscription $subscription)
    {
        $this->authorizeTransportBranch($subscription->branch_id);

        $this->subscriptionService->reactivateSubscription($subscription);

        return back()->with('success', 'تم إعادة تفعيل اشتراك النقل بنجاح.');
    }

    public function cancel(Request $request, StudentTransportSubscription $subscription)
    {
        $this->authorizeTransportBranch($subscription->branch_id);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->subscriptionService->cancelSubscription($subscription, (int) auth()->id(), $validated['reason'] ?? null);

        return back()->with('success', 'تم إلغاء اشتراك النقل بنجاح.');
    }
}
