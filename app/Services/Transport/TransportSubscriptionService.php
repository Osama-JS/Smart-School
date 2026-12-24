<?php

namespace App\Services\Transport;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransportSubscriptionService
{
    public function getRouteCapacityStats(TransportRoute $route): array
    {
        $route->loadMissing('vehicle:id,capacity');
        $capacity = (int) ($route->vehicle?->capacity ?? 0);
        $activeCount = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('route_id', $route->id)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->count();

        $availableSeats = $capacity > 0 ? max(0, $capacity - $activeCount) : null;
        $occupancyPercent = $capacity > 0 ? round(($activeCount / $capacity) * 100, 1) : 0.0;

        return [
            'capacity' => $capacity,
            'active_count' => $activeCount,
            'available_seats' => $availableSeats,
            'occupancy_percent' => $occupancyPercent,
        ];
    }

    public function assertStudentBelongsToBranch(int $studentId, int $branchId): void
    {
        $student = Student::with('user:id,branch_id')->find($studentId);
        if (!$student || (int) ($student->user?->branch_id ?? 0) !== $branchId) {
            throw ValidationException::withMessages([
                'student_id' => 'الطالب المختار لا ينتمي إلى فرع هذا المسار.',
            ]);
        }
    }

    public function assertRouteIsActive(TransportRoute $route): void
    {
        if (!$route->is_active) {
            throw ValidationException::withMessages([
                'route_id' => 'لا يمكن التسجيل أو النقل إلى مسار متوقف حالياً.',
            ]);
        }
    }

    public function assertDirectionMatchesRouteType(TransportRoute $route, string $direction): void
    {
        if (
            $route->route_type === TransportRoute::TYPE_MORNING
            && $direction !== StudentTransportSubscription::DIRECTION_PICKUP_ONLY
        ) {
            throw ValidationException::withMessages([
                'direction' => 'هذا المسار صباحي فقط؛ يجب اختيار اتجاه «ذهاب فقط».',
            ]);
        }

        if (
            $route->route_type === TransportRoute::TYPE_EVENING
            && $direction !== StudentTransportSubscription::DIRECTION_DROPOFF_ONLY
        ) {
            throw ValidationException::withMessages([
                'direction' => 'هذا المسار مسائي فقط؛ يجب اختيار اتجاه «عودة فقط».',
            ]);
        }
    }

    public function assertStopsBelongToRoute(TransportRoute $route, ?int $pickupStopId, ?int $dropoffStopId): void
    {
        foreach ([
            'pickup_stop_id' => $pickupStopId,
            'dropoff_stop_id' => $dropoffStopId,
        ] as $field => $stopId) {
            if (!$stopId) {
                continue;
            }

            $stop = TransportStop::find($stopId);
            if (!$stop || (int) $stop->route_id !== (int) $route->id) {
                throw ValidationException::withMessages([
                    $field => 'المحطة المختارة لا تتبع هذا المسار.',
                ]);
            }

            if (!$stop->is_active) {
                throw ValidationException::withMessages([
                    $field => 'المحطة المختارة متوقفة حالياً ولا يمكن اختيارها.',
                ]);
            }
        }
    }

    public function assertSeatAvailable(int $routeId, ?string $seatNumber, ?int $ignoreSubscriptionId = null): void
    {
        $normalized = trim((string) $seatNumber);
        if ($normalized === '') {
            return;
        }

        $exists = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('route_id', $routeId)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->where('seat_number', $normalized)
            ->when($ignoreSubscriptionId, fn ($q) => $q->where('id', '!=', $ignoreSubscriptionId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'seat_number' => "رقم المقعد ({$normalized}) محجوز بالفعل لطالب آخر في هذا المسار.",
            ]);
        }
    }

    public function assertRouteHasCapacity(TransportRoute $route, ?int $ignoreSubscriptionId = null): void
    {
        $route->loadMissing('vehicle:id,bus_number,capacity');
        if (!$route->vehicle || (int) $route->vehicle->capacity <= 0) {
            return;
        }

        $query = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('route_id', $route->id)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE);

        if ($ignoreSubscriptionId) {
            $query->where('id', '!=', $ignoreSubscriptionId);
        }

        $activeCount = $query->count();
        if ($activeCount >= (int) $route->vehicle->capacity) {
            throw ValidationException::withMessages([
                'route_id' => "لا توجد مقاعد متاحة في الحافلة ({$route->vehicle->bus_number})؛ السعة القصوى ({$route->vehicle->capacity}) مكتملة.",
            ]);
        }
    }

    public function assertNoDuplicateActiveSubscription(
        int $studentId,
        int $academicYearId,
        ?int $ignoreSubscriptionId = null
    ): void {
        $query = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('student_id', $studentId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE);

        if ($ignoreSubscriptionId) {
            $query->where('id', '!=', $ignoreSubscriptionId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'student_id' => 'الطالب لديه اشتراك نقل نشط بالفعل في هذه السنة الدراسية.',
            ]);
        }
    }

    public function createSubscription(array $data, int $actorId): StudentTransportSubscription
    {
        return DB::transaction(function () use ($data, $actorId) {
            $route = TransportRoute::withoutGlobalScope('branch_isolation')
                ->with(['vehicle', 'zone'])
                ->findOrFail($data['route_id']);

            $studentId = (int) $data['student_id'];
            $academicYearId = (int) ($data['academic_year_id'] ?? $route->academic_year_id);
            $direction = $data['direction'] ?? StudentTransportSubscription::DIRECTION_ROUND_TRIP;
            $status = $data['status'] ?? StudentTransportSubscription::STATUS_ACTIVE;
            $pickupStopId = !empty($data['pickup_stop_id']) ? (int) $data['pickup_stop_id'] : null;
            $dropoffStopId = !empty($data['dropoff_stop_id']) ? (int) $data['dropoff_stop_id'] : null;
            $seatNumber = isset($data['seat_number']) && trim((string) $data['seat_number']) !== ''
                ? trim((string) $data['seat_number'])
                : null;

            $this->assertStudentBelongsToBranch($studentId, (int) $route->branch_id);
            $this->assertDirectionMatchesRouteType($route, $direction);
            $this->assertStopsBelongToRoute($route, $pickupStopId, $dropoffStopId);

            if ($status === StudentTransportSubscription::STATUS_ACTIVE) {
                $this->assertRouteIsActive($route);
                $this->assertNoDuplicateActiveSubscription($studentId, $academicYearId);
                $this->assertRouteHasCapacity($route);
                $this->assertSeatAvailable($route->id, $seatNumber);
            }

            $agreedFee = $data['agreed_fee'] ?? null;
            if ($agreedFee === null || $agreedFee === '') {
                if ($route->zone) {
                    $agreedFee = $direction === StudentTransportSubscription::DIRECTION_ROUND_TRIP
                        ? $route->zone->round_trip_fee
                        : $route->zone->one_way_fee;
                }
            }

            $enrollmentId = $data['enrollment_id'] ?? Enrollment::where('student_id', $studentId)
                ->where('academic_year_id', $academicYearId)
                ->orderByDesc('id')
                ->value('id');

            $subscription = StudentTransportSubscription::create([
                'branch_id' => $route->branch_id,
                'academic_year_id' => $academicYearId,
                'student_id' => $studentId,
                'enrollment_id' => $enrollmentId,
                'route_id' => $route->id,
                'pickup_stop_id' => $pickupStopId,
                'dropoff_stop_id' => $dropoffStopId,
                'direction' => $direction,
                'seat_number' => $seatNumber,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'agreed_fee' => $agreedFee,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actorId,
            ]);

            $this->syncStudentTransportFlag($studentId);

            return $subscription;
        });
    }

    public function bulkCreateSubscriptions(array $data, int $actorId): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $data['student_ids'] ?? []))));
        if (empty($studentIds)) {
            throw ValidationException::withMessages([
                'student_ids' => 'يجب اختيار طالب واحد على الأقل للتوزيع.',
            ]);
        }

        $route = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with(['vehicle:id,bus_number,capacity', 'zone:id,round_trip_fee,one_way_fee'])
            ->findOrFail((int) $data['route_id']);

        $academicYearId = (int) ($data['academic_year_id'] ?? $route->academic_year_id);
        $direction = $data['direction'] ?? StudentTransportSubscription::DIRECTION_ROUND_TRIP;
        $pickupStopId = !empty($data['pickup_stop_id']) ? (int) $data['pickup_stop_id'] : null;
        $dropoffStopId = !empty($data['dropoff_stop_id']) ? (int) $data['dropoff_stop_id'] : null;
        $autoAssignSeats = (bool) ($data['auto_assign_seats'] ?? false);

        $this->assertRouteIsActive($route);
        $this->assertDirectionMatchesRouteType($route, $direction);
        $this->assertStopsBelongToRoute($route, $pickupStopId, $dropoffStopId);

        return DB::transaction(function () use (
            $route,
            $studentIds,
            $academicYearId,
            $direction,
            $pickupStopId,
            $dropoffStopId,
            $autoAssignSeats,
            $data,
            $actorId
        ) {
            $cap = $this->getRouteCapacityStats($route);
            if ($cap['available_seats'] !== null && count($studentIds) > $cap['available_seats']) {
                throw ValidationException::withMessages([
                    'student_ids' => "المقاعد المتبقية في المسار ({$cap['available_seats']}) أقل من عدد الطلاب المختارين (" . count($studentIds) . ").",
                ]);
            }

            $existingActiveStudentIds = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
                ->whereIn('student_id', $studentIds)
                ->where('academic_year_id', $academicYearId)
                ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                ->pluck('student_id')
                ->all();

            if (!empty($existingActiveStudentIds)) {
                $dupNames = Student::with('user:id,name')
                    ->whereIn('id', $existingActiveStudentIds)
                    ->get()
                    ->map(fn ($s) => $s->user?->name ?? "#{$s->id}")
                    ->implode('، ');

                throw ValidationException::withMessages([
                    'student_ids' => "الطلاب التالية أسماؤهم لديهم اشتراك نقل نشط بالفعل في هذه السنة الدراسية: {$dupNames}.",
                ]);
            }

            foreach ($studentIds as $studentId) {
                $this->assertStudentBelongsToBranch($studentId, (int) $route->branch_id);
            }

            $takenSeats = [];
            if ($autoAssignSeats) {
                $takenSeats = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
                    ->where('route_id', $route->id)
                    ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                    ->whereNotNull('seat_number')
                    ->pluck('seat_number')
                    ->map(fn ($s) => trim((string) $s))
                    ->filter(fn ($s) => $s !== '')
                    ->flip()
                    ->all();
            }

            $agreedFee = $data['agreed_fee'] ?? null;
            if ($agreedFee === null || $agreedFee === '') {
                if ($route->zone) {
                    $agreedFee = $direction === StudentTransportSubscription::DIRECTION_ROUND_TRIP
                        ? $route->zone->round_trip_fee
                        : $route->zone->one_way_fee;
                }
            }

            $nextSeat = 1;
            $createdIds = [];

            foreach ($studentIds as $studentId) {
                $seatNumber = null;
                if ($autoAssignSeats) {
                    while (isset($takenSeats[(string) $nextSeat])) {
                        $nextSeat++;
                    }
                    $seatNumber = (string) $nextSeat;
                    $takenSeats[$seatNumber] = true;
                    $nextSeat++;
                }

                $enrollmentId = Enrollment::where('student_id', $studentId)
                    ->where('academic_year_id', $academicYearId)
                    ->orderByDesc('id')
                    ->value('id');

                $sub = StudentTransportSubscription::create([
                    'branch_id' => $route->branch_id,
                    'academic_year_id' => $academicYearId,
                    'student_id' => $studentId,
                    'enrollment_id' => $enrollmentId,
                    'route_id' => $route->id,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                    'direction' => $direction,
                    'seat_number' => $seatNumber,
                    'start_date' => $data['start_date'] ?? null,
                    'end_date' => $data['end_date'] ?? null,
                    'agreed_fee' => $agreedFee,
                    'status' => StudentTransportSubscription::STATUS_ACTIVE,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actorId,
                ]);

                $this->syncStudentTransportFlag($studentId);
                $createdIds[] = $sub->id;
            }

            return [
                'created_count' => count($createdIds),
                'route_name' => $route->name,
                'subscription_ids' => $createdIds,
            ];
        });
    }

    public function updateSubscription(
        StudentTransportSubscription $subscription,
        array $data
    ): StudentTransportSubscription {
        return DB::transaction(function () use ($subscription, $data) {
            $newRouteId = (int) ($data['route_id'] ?? $subscription->route_id);
            $newStatus = $data['status'] ?? $subscription->status;
            $newYearId = (int) ($data['academic_year_id'] ?? $subscription->academic_year_id);
            $newDirection = $data['direction'] ?? $subscription->direction;
            $newPickupStopId = array_key_exists('pickup_stop_id', $data)
                ? (!empty($data['pickup_stop_id']) ? (int) $data['pickup_stop_id'] : null)
                : $subscription->pickup_stop_id;
            $newDropoffStopId = array_key_exists('dropoff_stop_id', $data)
                ? (!empty($data['dropoff_stop_id']) ? (int) $data['dropoff_stop_id'] : null)
                : $subscription->dropoff_stop_id;
            $newSeat = array_key_exists('seat_number', $data)
                ? (trim((string) $data['seat_number']) !== '' ? trim((string) $data['seat_number']) : null)
                : $subscription->seat_number;

            $route = TransportRoute::withoutGlobalScope('branch_isolation')
                ->with(['vehicle', 'zone'])
                ->findOrFail($newRouteId);

            if ((int) $route->branch_id !== (int) $subscription->branch_id) {
                throw ValidationException::withMessages([
                    'route_id' => 'لا يمكن اختيار مسار تابع لفرع مختلف.',
                ]);
            }

            $this->assertDirectionMatchesRouteType($route, $newDirection);
            $this->assertStopsBelongToRoute($route, $newPickupStopId, $newDropoffStopId);

            if ($newStatus === StudentTransportSubscription::STATUS_ACTIVE) {
                $this->assertRouteIsActive($route);
                $this->assertNoDuplicateActiveSubscription($subscription->student_id, $newYearId, $subscription->id);
                $this->assertRouteHasCapacity($route, $subscription->id);
                $this->assertSeatAvailable($route->id, $newSeat, $subscription->id);
            }

            $subscription->update([
                'route_id' => $newRouteId,
                'pickup_stop_id' => $newPickupStopId,
                'dropoff_stop_id' => $newDropoffStopId,
                'direction' => $newDirection,
                'seat_number' => $newSeat,
                'start_date' => array_key_exists('start_date', $data) ? $data['start_date'] : $subscription->start_date,
                'end_date' => array_key_exists('end_date', $data) ? $data['end_date'] : $subscription->end_date,
                'agreed_fee' => array_key_exists('agreed_fee', $data) ? $data['agreed_fee'] : $subscription->agreed_fee,
                'status' => $newStatus,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $subscription->notes,
            ]);

            $this->syncStudentTransportFlag($subscription->student_id);

            return $subscription->fresh();
        });
    }

    public function transferRoute(
        StudentTransportSubscription $subscription,
        int $newRouteId,
        ?int $pickupStopId = null,
        ?int $dropoffStopId = null,
        ?string $seatNumber = null
    ): StudentTransportSubscription {
        return DB::transaction(function () use ($subscription, $newRouteId, $pickupStopId, $dropoffStopId, $seatNumber) {
            if ($subscription->status === StudentTransportSubscription::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'route_id' => 'لا يمكن نقل اشتراك ملغى.',
                ]);
            }

            $targetRoute = TransportRoute::withoutGlobalScope('branch_isolation')
                ->with('vehicle')
                ->findOrFail($newRouteId);

            if ((int) $targetRoute->branch_id !== (int) $subscription->branch_id) {
                throw ValidationException::withMessages([
                    'route_id' => 'لا يمكن نقل الطالب إلى مسار تابع لفرع مختلف.',
                ]);
            }

            $finalSeat = $seatNumber !== null
                ? (trim($seatNumber) !== '' ? trim($seatNumber) : null)
                : $subscription->seat_number;

            $this->assertRouteIsActive($targetRoute);
            $this->assertDirectionMatchesRouteType($targetRoute, $subscription->direction);
            $this->assertStopsBelongToRoute($targetRoute, $pickupStopId, $dropoffStopId);

            if ($subscription->status === StudentTransportSubscription::STATUS_ACTIVE) {
                $this->assertRouteHasCapacity($targetRoute, $subscription->id);
                $this->assertSeatAvailable($targetRoute->id, $finalSeat, $subscription->id);
            }

            $subscription->update([
                'route_id' => $targetRoute->id,
                'pickup_stop_id' => $pickupStopId,
                'dropoff_stop_id' => $dropoffStopId,
                'seat_number' => $finalSeat,
            ]);

            $this->syncStudentTransportFlag($subscription->student_id);

            return $subscription->fresh();
        });
    }

    public function suspendSubscription(
        StudentTransportSubscription $subscription,
        ?string $reason = null
    ): StudentTransportSubscription {
        if ($subscription->status === StudentTransportSubscription::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'status' => 'لا يمكن تعليق اشتراك ملغى مسبقاً.',
            ]);
        }

        return DB::transaction(function () use ($subscription, $reason) {
            $notes = $subscription->notes;
            if ($reason) {
                $notes = trim(($notes ? $notes . "\n" : '') . "سبب الإيقاف: {$reason}");
            }

            $subscription->update([
                'status' => StudentTransportSubscription::STATUS_SUSPENDED,
                'notes' => $notes,
            ]);

            $this->syncStudentTransportFlag($subscription->student_id);

            return $subscription->fresh();
        });
    }

    public function reactivateSubscription(StudentTransportSubscription $subscription): StudentTransportSubscription
    {
        if ($subscription->status !== StudentTransportSubscription::STATUS_SUSPENDED) {
            throw ValidationException::withMessages([
                'status' => 'يمكن إعادة تفعيل الاشتراكات المعلقة فقط.',
            ]);
        }

        return DB::transaction(function () use ($subscription) {
            $route = TransportRoute::withoutGlobalScope('branch_isolation')
                ->with('vehicle')
                ->findOrFail($subscription->route_id);

            $this->assertRouteIsActive($route);
            $this->assertDirectionMatchesRouteType($route, $subscription->direction);
            $this->assertStopsBelongToRoute($route, $subscription->pickup_stop_id, $subscription->dropoff_stop_id);
            $this->assertNoDuplicateActiveSubscription($subscription->student_id, $subscription->academic_year_id, $subscription->id);
            $this->assertRouteHasCapacity($route, $subscription->id);
            $this->assertSeatAvailable($route->id, $subscription->seat_number, $subscription->id);

            $subscription->update([
                'status' => StudentTransportSubscription::STATUS_ACTIVE,
            ]);

            $this->syncStudentTransportFlag($subscription->student_id);

            return $subscription->fresh();
        });
    }

    public function cancelSubscription(
        StudentTransportSubscription $subscription,
        int $actorId,
        ?string $reason = null
    ): StudentTransportSubscription {
        if ($subscription->status === StudentTransportSubscription::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'status' => 'هذا الاشتراك ملغى بالفعل.',
            ]);
        }

        return DB::transaction(function () use ($subscription, $actorId, $reason) {
            $subscription->update([
                'status' => StudentTransportSubscription::STATUS_CANCELLED,
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            $this->syncStudentTransportFlag($subscription->student_id);

            return $subscription->fresh();
        });
    }

    public function syncStudentTransportFlag(int $studentId): bool
    {
        $hasActive = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('student_id', $studentId)
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->exists();

        Student::where('id', $studentId)->update([
            'transport_subscription' => $hasActive,
        ]);

        return $hasActive;
    }
}
