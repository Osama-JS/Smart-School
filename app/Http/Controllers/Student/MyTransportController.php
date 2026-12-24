<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudentTransportSubscription;
use App\Models\TransportTripAttendance;
use App\Traits\ResolvesStudent;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MyTransportController extends Controller
{
    use ResolvesStudent;

    public function index(Request $request)
    {
        [$student, $children] = $this->resolveStudent($request);
        $user = auth()->user();
        $isParent = in_array($user?->role?->name, ['ولي أمر', 'ولي امر'], true);

        if (!$student) {
            return Inertia::render('Student/Transport/Index', [
                'student' => null,
                'children' => $children,
                'activeChildId' => null,
                'isParent' => $isParent,
                'subscription' => null,
                'recentAttendances' => [],
            ]);
        }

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
            ->limit(30)
            ->get();

        return Inertia::render('Student/Transport/Index', [
            'student' => $student->load('user:id,name'),
            'children' => $children,
            'activeChildId' => $student->id,
            'isParent' => $isParent,
            'subscription' => $subscription,
            'recentAttendances' => $recentAttendances,
        ]);
    }
}
