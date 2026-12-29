<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\User;
use App\Services\Transport\TransportTripService;
use App\Support\TransportPermissions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MobileTransportController extends Controller
{
    public function __construct(
        private readonly TransportTripService $tripService
    ) {
    }

    public function monitoring(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->is_active || !$user->hasPermission(TransportPermissions::VIEW_DASHBOARD)) {
            abort(403, 'لا تملك صلاحية عرض لوحة ومراقبة النقل.');
        }

        $date = $request->query('date', Carbon::today()->toDateString());
        $roleName = $user->role?->name;
        $isGlobal = in_array($roleName, ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي'], true);

        $tripsQuery = TransportTrip::withoutGlobalScope('branch_isolation')
            ->with([
                'route:id,name,code',
                'vehicle:id,bus_number,plate_number,capacity',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
            ])
            ->withCount([
                'attendances',
                'attendances as boarded_count' => fn ($q) => $q->where('status', 'boarded'),
                'attendances as dropped_count' => fn ($q) => $q->where('status', 'dropped_off'),
                'attendances as absent_count' => fn ($q) => $q->where('status', 'absent'),
                'attendances as pending_count' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->whereDate('trip_date', $date);

        if (!$isGlobal && $user->branch_id) {
            $tripsQuery->where('branch_id', $user->branch_id);
        }

        $trips = $tripsQuery->orderBy('period')->get();

        $summary = [
            'total_trips' => $trips->count(),
            'scheduled_trips' => $trips->where('status', 'scheduled')->count(),
            'in_progress_trips' => $trips->where('status', 'in_progress')->count(),
            'completed_trips' => $trips->where('status', 'completed')->count(),
            'total_students' => (int) $trips->sum('attendances_count'),
            'boarded_students' => (int) $trips->sum('boarded_count'),
            'dropped_students' => (int) $trips->sum('dropped_count'),
            'absent_students' => (int) $trips->sum('absent_count'),
            'pending_students' => (int) $trips->sum('pending_count'),
        ];

        return response()->json([
            'date' => $date,
            'summary' => $summary,
            'trips' => $trips,
        ]);
    }

    public function myTrips(Request $request): JsonResponse
    {
        $this->authorizeTransportMobileAccess($request);

        $user = $request->user();
        $date = $request->query('date', Carbon::today()->toDateString());

        $query = TransportTrip::withoutGlobalScope('branch_isolation')
            ->with([
                'route:id,name,code',
                'vehicle:id,bus_number,plate_number,capacity',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
            ])
            ->withCount([
                'attendances',
                'attendances as boarded_count' => fn ($q) => $q->where('status', 'boarded'),
                'attendances as dropped_count' => fn ($q) => $q->where('status', 'dropped_off'),
                'attendances as absent_count' => fn ($q) => $q->where('status', 'absent'),
            ])
            ->whereDate('trip_date', $date);

        $roleName = $user->role?->name;
        $isSupervisor = in_array($roleName, ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي', 'مدير الفرع', 'مدير فرع', 'مشرف نقل'], true);

        if (!$isSupervisor && $user->employee) {
            $staffIds = TransportStaff::withoutGlobalScope('branch_isolation')
                ->where('employee_id', $user->employee->id)
                ->where('is_active', true)
                ->pluck('id');

            $query->where(function ($q) use ($staffIds) {
                $q->whereIn('driver_id', $staffIds)
                    ->orWhereIn('attendant_id', $staffIds);
            });
        } elseif ($user->branch_id && !in_array($roleName, ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي'], true)) {
            $query->where('branch_id', $user->branch_id);
        }

        return response()->json([
            'date' => $date,
            'trips' => $query->orderBy('period')->get(),
        ]);
    }

    public function showTrip(Request $request, TransportTrip $trip): JsonResponse
    {
        $this->authorizeTripAccess($request, $trip);

        $trip->load([
            'route:id,name,code,route_type',
            'vehicle:id,bus_number,school_bus_number,plate_number,capacity',
            'driver.employee.user:id,name,phone',
            'attendant.employee.user:id,name,phone',
            'attendances' => fn ($q) => $q->with([
                'student.user:id,name,phone',
                'stop:id,name,sort_order,morning_time,evening_time',
            ]),
        ]);

        $trip->setRelation(
            'attendances',
            $trip->attendances
                ->sortBy(fn ($a) => [$a->stop?->sort_order ?? PHP_INT_MAX, $a->id])
                ->values()
        );

        return response()->json(['trip' => $trip]);
    }

    public function startTrip(Request $request, TransportTrip $trip): JsonResponse
    {
        $this->authorizeTripAccess($request, $trip);

        $updated = $this->tripService->startTrip($trip);

        return response()->json([
            'message' => 'تم بدء الرحلة بنجاح.',
            'trip' => $updated,
        ]);
    }

    public function recordAttendance(Request $request, TransportTrip $trip): JsonResponse
    {
        $this->authorizeTripAccess($request, $trip);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'status' => ['required', Rule::in(['pending', 'boarded', 'dropped_off', 'absent'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $attendance = $this->tripService->recordAttendance(
            $trip,
            (int) $validated['student_id'],
            $validated['status'],
            (int) $request->user()->id,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'تم تحديث حالة الطالب بنجاح.',
            'attendance' => $attendance->load('student.user:id,name'),
        ]);
    }

    public function scanQr(Request $request, TransportTrip $trip): JsonResponse
    {
        $this->authorizeTripAccess($request, $trip);

        $validated = $request->validate([
            'qr_code' => ['required', 'string', 'max:100'],
        ]);

        $attendance = $this->tripService->recordQrScan($trip, $validated['qr_code'], (int) $request->user()->id);

        return response()->json([
            'message' => $attendance->status === 'boarded' ? 'تم تسجيل صعود الطالب.' : 'تم تسجيل نزول الطالب.',
            'attendance' => $attendance->load('student.user:id,name'),
        ]);
    }

    public function completeTrip(Request $request, TransportTrip $trip): JsonResponse
    {
        $this->authorizeTripAccess($request, $trip);

        $confirmCleared = $request->boolean('confirm_bus_cleared', true);
        $updated = $this->tripService->completeTrip($trip, $confirmCleared);

        return response()->json([
            'message' => 'تم إغلاق الرحلة وتأكيد خلو الحافلة من الطلاب.',
            'trip' => $updated,
        ]);
    }

    public function studentTransport(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->hasPermission('عرض النقل والمواصلات للطالب') && !$user->hasPermission(TransportPermissions::VIEW_PORTAL))) {
            return response()->json(['message' => 'لا تملك صلاحية عرض بيانات النقل والمواصلات.'], 403);
        }
        $student = $user->student;
        if (!$student) {
            return response()->json(['message' => 'لا يوجد ملف طالب مرتبط بهذا الحساب.'], 404);
        }

        return response()->json($this->buildStudentTransportPayload($student));
    }

    public function parentChildTransport(Request $request, int $student_id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->hasPermission('عرض النقل والمواصلات للأبناء') && !$user->hasPermission(TransportPermissions::VIEW_PORTAL))) {
            return response()->json(['message' => 'لا تملك صلاحية عرض بيانات نقل الأبناء.'], 403);
        }
        $child = $user->children()->where('students.id', $student_id)->first();

        if (!$child) {
            return response()->json(['message' => 'غير مصرح لك بعرض بيانات نقل هذا الطالب.'], 403);
        }

        return response()->json($this->buildStudentTransportPayload($child));
    }

    private function buildStudentTransportPayload(Student $student): array
    {
        $subscription = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'academicYear:id,name',
                'route.vehicle:id,bus_number,plate_number,model,capacity',
                'route.zone:id,name',
                'route.driver.employee.user:id,name,phone',
                'route.attendant.employee.user:id,name,phone',
                'pickupStop:id,name,address,morning_time,evening_time',
                'dropoffStop:id,name,address,morning_time,evening_time',
            ])
            ->where('student_id', $student->id)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->first();

        $recentAttendances = TransportTripAttendance::with([
            'trip:id,route_id,trip_date,period,status',
            'trip.route:id,name',
            'stop:id,name',
        ])
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return [
            'student_id' => $student->id,
            'has_active_subscription' => $subscription !== null,
            'subscription' => $subscription,
            'recent_attendances' => $recentAttendances,
        ];
    }

    private function hasActiveTransportStaffProfile(User $user): bool
    {
        if (!$user->is_active || !$user->employee) {
            return false;
        }

        return TransportStaff::withoutGlobalScope('branch_isolation')
            ->where('employee_id', $user->employee->id)
            ->where('is_active', true)
            ->exists();
    }

    private function authorizeTransportMobileAccess(Request $request): void
    {
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'غير مصرح لك بالوصول إلى رحلات النقل.');
        }

        if ($user->hasPermission(TransportPermissions::MANAGE_TRIPS) || $this->hasActiveTransportStaffProfile($user)) {
            return;
        }

        abort(403, 'غير مصرح لك بالوصول إلى رحلات النقل.');
    }

    private function authorizeTripAccess(Request $request, TransportTrip $trip): void
    {
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'غير مصرح لك بإدارة هذه الرحلة.');
        }

        $roleName = $user->role?->name;

        if (in_array($roleName, ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي'], true)) {
            return;
        }

        if ((int) $user->branch_id !== (int) $trip->branch_id) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الرحلة.');
        }

        if (in_array($roleName, ['مدير الفرع', 'مدير فرع', 'مشرف نقل'], true)) {
            return;
        }

        $employeeId = $user->employee?->id;
        if ($employeeId) {
            $isAssigned = TransportStaff::withoutGlobalScope('branch_isolation')
                ->where('employee_id', $employeeId)
                ->where('is_active', true)
                ->whereIn('id', array_filter([$trip->driver_id, $trip->attendant_id]))
                ->exists();

            if ($isAssigned) {
                return;
            }
        }

        abort(403, 'غير مصرح لك بإدارة هذه الرحلة.');
    }
}
