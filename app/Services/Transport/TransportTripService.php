<?php

namespace App\Services\Transport;

use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Services\AutomaticNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TransportTripService
{
    public function __construct(
        private ?AutomaticNotificationService $automaticNotifications = null
    ) {
    }

    private function notifications(): AutomaticNotificationService
    {
        return $this->automaticNotifications ?? app(AutomaticNotificationService::class);
    }
    public function generateDailyTrips(
        int $branchId,
        int $academicYearId,
        string $date,
        ?string $period = null,
        ?int $actorId = null
    ): Collection {
        $periods = $period
            ? [$period]
            : [TransportTrip::PERIOD_MORNING, TransportTrip::PERIOD_EVENING];

        return DB::transaction(function () use ($branchId, $academicYearId, $date, $periods, $actorId) {
            $generated = collect();

            foreach ($periods as $currentPeriod) {
                $allowedRouteTypes = $currentPeriod === TransportTrip::PERIOD_MORNING
                    ? [TransportRoute::TYPE_MORNING, TransportRoute::TYPE_BOTH]
                    : [TransportRoute::TYPE_EVENING, TransportRoute::TYPE_BOTH];

                $allowedDirections = $currentPeriod === TransportTrip::PERIOD_MORNING
                    ? [
                        StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                        StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
                    ]
                    : [
                        StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                        StudentTransportSubscription::DIRECTION_DROPOFF_ONLY,
                    ];

                $routes = TransportRoute::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('is_active', true)
                    ->whereIn('route_type', $allowedRouteTypes)
                    ->get();

                foreach ($routes as $route) {
                    $trip = TransportTrip::withoutGlobalScope('branch_isolation')->firstOrCreate(
                        [
                            'route_id' => $route->id,
                            'trip_date' => $date,
                            'period' => $currentPeriod,
                        ],
                        [
                            'branch_id' => $branchId,
                            'academic_year_id' => $academicYearId,
                            'vehicle_id' => $route->vehicle_id,
                            'driver_id' => $route->driver_id,
                            'attendant_id' => $route->attendant_id,
                            'status' => TransportTrip::STATUS_SCHEDULED,
                            'all_students_cleared' => false,
                            'created_by' => $actorId,
                        ]
                    );

                    if (in_array($trip->status, [TransportTrip::STATUS_COMPLETED, TransportTrip::STATUS_CANCELLED], true)) {
                        continue;
                    }

                    $subscriptions = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
                        ->where('route_id', $route->id)
                        ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                        ->whereIn('direction', $allowedDirections)
                        ->where(function ($q) use ($date) {
                            $q->whereNull('start_date')->orWhereDate('start_date', '<=', $date);
                        })
                        ->where(function ($q) use ($date) {
                            $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date);
                        })
                        ->get();

                    foreach ($subscriptions as $sub) {
                        $stopId = $currentPeriod === TransportTrip::PERIOD_MORNING
                            ? $sub->pickup_stop_id
                            : ($sub->dropoff_stop_id ?? $sub->pickup_stop_id);

                        TransportTripAttendance::firstOrCreate(
                            [
                                'trip_id' => $trip->id,
                                'student_id' => $sub->student_id,
                            ],
                            [
                                'subscription_id' => $sub->id,
                                'stop_id' => $stopId,
                                'status' => TransportTripAttendance::STATUS_PENDING,
                            ]
                        );
                    }

                    $generated->push($trip);
                }
            }

            return $generated;
        });
    }

    public function startTrip(TransportTrip $trip): TransportTrip
    {
        if ($trip->status !== TransportTrip::STATUS_SCHEDULED) {
            throw ValidationException::withMessages([
                'trip' => 'لا يمكن بدء هذه الرحلة لأن حالتها الحالية ليست مجدولة.',
            ]);
        }

        $trip->update([
            'status' => TransportTrip::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        $fresh = $trip->fresh();

        try {
            $this->notifications()->notifyTransportTripStarted($fresh);
        } catch (\Throwable $e) {
            Log::warning('TransportTripService::startTrip notification failed', [
                'trip_id' => $fresh->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $fresh;
    }

    public function recordAttendance(
        TransportTrip $trip,
        int $studentId,
        string $status,
        int $recorderId,
        ?string $notes = null
    ): TransportTripAttendance {
        if ($trip->status !== TransportTrip::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages([
                'trip' => 'يجب بدء الرحلة أولاً قبل تسجيل التحضير.',
            ]);
        }

        $allowed = [
            TransportTripAttendance::STATUS_PENDING,
            TransportTripAttendance::STATUS_BOARDED,
            TransportTripAttendance::STATUS_DROPPED_OFF,
            TransportTripAttendance::STATUS_ABSENT,
        ];
        if (!in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'حالة التحضير غير صالحة.',
            ]);
        }

        $attendance = TransportTripAttendance::where('trip_id', $trip->id)
            ->where('student_id', $studentId)
            ->first();

        if (!$attendance) {
            throw ValidationException::withMessages([
                'student_id' => 'الطالب غير مسجل ضمن كشف هذه الرحلة.',
            ]);
        }

        $previousStatus = $attendance->status;
        $now = now();
        $attendance->status = $status;
        $attendance->recorded_by = $recorderId;
        if ($notes !== null) {
            $attendance->notes = $notes;
        }

        if ($status === TransportTripAttendance::STATUS_BOARDED) {
            $attendance->boarded_at = $attendance->boarded_at ?? $now;
            $attendance->dropped_at = null;
        } elseif ($status === TransportTripAttendance::STATUS_DROPPED_OFF) {
            $attendance->boarded_at = $attendance->boarded_at ?? $now;
            $attendance->dropped_at = $now;
        } elseif ($status === TransportTripAttendance::STATUS_ABSENT || $status === TransportTripAttendance::STATUS_PENDING) {
            $attendance->boarded_at = null;
            $attendance->dropped_at = null;
        }

        $attendance->save();
        $freshAttendance = $attendance->fresh();

        if (
            $previousStatus !== $status
            && in_array($status, [
                TransportTripAttendance::STATUS_BOARDED,
                TransportTripAttendance::STATUS_DROPPED_OFF,
                TransportTripAttendance::STATUS_ABSENT,
            ], true)
        ) {
            try {
                $this->notifications()->notifyTransportStudentStatus($freshAttendance, $trip);
            } catch (\Throwable $e) {
                Log::warning('TransportTripService::recordAttendance notification failed', [
                    'trip_id' => $trip->id,
                    'attendance_id' => $freshAttendance->id,
                    'status' => $status,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $freshAttendance;
    }

    public function recordQrScan(
        TransportTrip $trip,
        string $qrPayload,
        int $recorderId
    ): TransportTripAttendance {
        $payload = trim($qrPayload);
        $studentId = null;

        if (preg_match('/^TRANSPORT:STU:(\d+)$/i', $payload, $matches)) {
            $studentId = (int) $matches[1];
        } elseif (ctype_digit($payload)) {
            $studentId = (int) $payload;
        }

        if (!$studentId) {
            throw ValidationException::withMessages([
                'qr_code' => 'رمز QR غير صالح.',
            ]);
        }

        $attendance = TransportTripAttendance::where('trip_id', $trip->id)
            ->where('student_id', $studentId)
            ->first();

        if (!$attendance) {
            throw ValidationException::withMessages([
                'qr_code' => 'الطالب غير مسجل ضمن ركاب هذه الرحلة.',
            ]);
        }

        if ($attendance->status === TransportTripAttendance::STATUS_DROPPED_OFF) {
            throw ValidationException::withMessages([
                'qr_code' => 'تم تسجيل صعود ونزول الطالب مسبقاً في هذه الرحلة.',
            ]);
        }

        $nextStatus = $attendance->status === TransportTripAttendance::STATUS_BOARDED
            ? TransportTripAttendance::STATUS_DROPPED_OFF
            : TransportTripAttendance::STATUS_BOARDED;

        return $this->recordAttendance($trip, $studentId, $nextStatus, $recorderId);
    }

    public function completeTrip(TransportTrip $trip, bool $confirmBusCleared = true): TransportTrip
    {
        if ($trip->status !== TransportTrip::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages([
                'trip' => 'لا يمكن إنهاء رحلة لم تبدأ بعد أو منتهية مسبقاً.',
            ]);
        }

        $stillBoarded = TransportTripAttendance::where('trip_id', $trip->id)
            ->where('status', TransportTripAttendance::STATUS_BOARDED)
            ->count();

        if ($stillBoarded > 0) {
            throw ValidationException::withMessages([
                'trip' => "لا يمكن إغلاق الرحلة لوجود طلاب لم يتم تسجيل نزولهم من الحافلة ({$stillBoarded}).",
            ]);
        }

        if (!$confirmBusCleared) {
            throw ValidationException::withMessages([
                'confirm_bus_cleared' => 'يجب تأكيد خلو الحافلة من الطلاب قبل إغلاق الرحلة.',
            ]);
        }

        $trip->update([
            'status' => TransportTrip::STATUS_COMPLETED,
            'completed_at' => now(),
            'all_students_cleared' => true,
        ]);

        $fresh = $trip->fresh();

        try {
            $this->notifications()->notifyTransportTripCompleted($fresh);
        } catch (\Throwable $e) {
            Log::warning('TransportTripService::completeTrip notification failed', [
                'trip_id' => $fresh->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $fresh;
    }

    public function dropAllBoarded(TransportTrip $trip, int $recorderId): int
    {
        if ($trip->status !== TransportTrip::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages([
                'trip' => 'يجب بدء الرحلة أولاً قبل تسجيل الإنزال الجماعي.',
            ]);
        }

        $boardedIds = [];

        $updatedCount = DB::transaction(function () use ($trip, $recorderId, &$boardedIds) {
            $boardedIds = TransportTripAttendance::where('trip_id', $trip->id)
                ->where('status', TransportTripAttendance::STATUS_BOARDED)
                ->pluck('id')
                ->all();

            if (empty($boardedIds)) {
                return 0;
            }

            return TransportTripAttendance::whereIn('id', $boardedIds)
                ->update([
                    'status' => TransportTripAttendance::STATUS_DROPPED_OFF,
                    'dropped_at' => now(),
                    'recorded_by' => $recorderId,
                ]);
        });

        if ($updatedCount > 0 && !empty($boardedIds)) {
            $updatedAttendances = TransportTripAttendance::whereIn('id', $boardedIds)->get();
            foreach ($updatedAttendances as $attendance) {
                try {
                    $this->notifications()->notifyTransportStudentStatus($attendance, $trip);
                } catch (\Throwable $e) {
                    Log::warning('TransportTripService::dropAllBoarded notification failed', [
                        'trip_id' => $trip->id,
                        'attendance_id' => $attendance->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $updatedCount;
    }

    public function reassignResources(TransportTrip $trip, array $data): TransportTrip
    {
        if (in_array($trip->status, [TransportTrip::STATUS_COMPLETED, TransportTrip::STATUS_CANCELLED], true)) {
            throw ValidationException::withMessages([
                'trip' => 'لا يمكن تعديل موارد رحلة مكتملة أو ملغاة.',
            ]);
        }

        $updates = [];

        if (array_key_exists('vehicle_id', $data)) {
            $vehicleId = $data['vehicle_id'] ? (int) $data['vehicle_id'] : null;
            if ($vehicleId !== null) {
                $vehicleValid = TransportVehicle::withoutGlobalScope('branch_isolation')
                    ->where('id', $vehicleId)
                    ->where('branch_id', $trip->branch_id)
                    ->where('status', TransportVehicle::STATUS_ACTIVE)
                    ->exists();
                if (!$vehicleValid) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'الحافلة البديلة غير نشطة أو لا تنتمي إلى نفس الفرع.',
                    ]);
                }
            }
            $updates['vehicle_id'] = $vehicleId;
        }

        if (array_key_exists('driver_id', $data)) {
            $driverId = $data['driver_id'] ? (int) $data['driver_id'] : null;
            if ($driverId !== null) {
                $driverValid = TransportStaff::withoutGlobalScope('branch_isolation')
                    ->where('id', $driverId)
                    ->where('branch_id', $trip->branch_id)
                    ->where('role_type', TransportStaff::ROLE_DRIVER)
                    ->where('is_active', true)
                    ->exists();
                if (!$driverValid) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'السائق البديل غير نشط أو لا ينتمي إلى نفس الفرع.',
                    ]);
                }
            }
            $updates['driver_id'] = $driverId;
        }

        if (array_key_exists('attendant_id', $data)) {
            $attendantId = $data['attendant_id'] ? (int) $data['attendant_id'] : null;
            if ($attendantId !== null) {
                $attendantValid = TransportStaff::withoutGlobalScope('branch_isolation')
                    ->where('id', $attendantId)
                    ->where('branch_id', $trip->branch_id)
                    ->where('role_type', TransportStaff::ROLE_ATTENDANT)
                    ->where('is_active', true)
                    ->exists();
                if (!$attendantValid) {
                    throw ValidationException::withMessages([
                        'attendant_id' => 'مشرف الحافلة البديل غير نشط أو لا ينتمي إلى نفس الفرع.',
                    ]);
                }
            }
            $updates['attendant_id'] = $attendantId;
        }

        if (array_key_exists('notes', $data)) {
            $updates['notes'] = $data['notes'];
        }

        if (!empty($updates)) {
            $trip->update($updates);
        }

        return $trip->fresh([
            'route:id,name,code,route_type',
            'vehicle:id,bus_number,school_bus_number,plate_number,capacity',
            'driver.employee.user:id,name,phone',
            'attendant.employee.user:id,name,phone',
        ]);
    }

    public function cancelTrip(TransportTrip $trip, ?string $notes = null): TransportTrip
    {
        if ($trip->status === TransportTrip::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'trip' => 'لا يمكن إلغاء رحلة مكتملة.',
            ]);
        }

        $trip->update([
            'status' => TransportTrip::STATUS_CANCELLED,
            'notes' => $notes !== null ? $notes : $trip->notes,
        ]);

        return $trip->fresh();
    }
}
