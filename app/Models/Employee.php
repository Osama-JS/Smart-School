<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use \App\Traits\LogsActivity;
    protected $fillable = [
        'user_id', 'department_id', 'job_grade_id', 'manager_id', 'hire_date',
        'national_id', 'specialization', 'job_title', 'address', 'attachments'
    ];

    protected $casts = [
        'attachments' => 'array',
        'hire_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::created(function (self $employee) {
            try {
                app(\App\Services\HR\LeavePolicyService::class)->ensureEmployeeBalances($employee);
            } catch (\Throwable $e) {
                // Skip silently if tables/columns aren't migrated yet during setup
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function jobGrade()
    {
        return $this->belongsTo(JobGrade::class);
    }

    public function manager()
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function managers()
    {
        return $this->belongsToMany(Employee::class, 'employee_managers', 'employee_id', 'manager_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function subordinates()
    {
        return $this->belongsToMany(Employee::class, 'employee_managers', 'manager_id', 'employee_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function scopeManagedBy($query, int $managerEmployeeId)
    {
        return $query->where(function ($q) use ($managerEmployeeId) {
            $q->where('employees.manager_id', $managerEmployeeId)
              ->orWhereHas('managers', function ($mq) use ($managerEmployeeId) {
                  $mq->where('employee_managers.manager_id', $managerEmployeeId);
              });
        });
    }

    public function isManagedBy(int $managerEmployeeId): bool
    {
        if ((int) $this->manager_id === $managerEmployeeId) {
            return true;
        }

        if ($this->relationLoaded('managers')) {
            return $this->managers->contains('id', $managerEmployeeId);
        }

        return $this->managers()->where('employee_managers.manager_id', $managerEmployeeId)->exists();
    }

    public function scopePrimaryManagedBy($query, int $managerEmployeeId)
    {
        return $query->where(function ($q) use ($managerEmployeeId) {
            $q->whereHas('managers', function ($mq) use ($managerEmployeeId) {
                $mq->where('employee_managers.manager_id', $managerEmployeeId)
                   ->where('employee_managers.is_primary', true);
            })->orWhere(function ($fq) use ($managerEmployeeId) {
                $fq->where('employees.manager_id', $managerEmployeeId)
                   ->whereDoesntHave('managers', function ($pmq) {
                       $pmq->where('employee_managers.is_primary', true);
                   });
            });
        });
    }

    public function getPrimaryManagerEmployeeId(): ?int
    {
        $this->loadMissing('managers:id');
        $primaryPivot = $this->managers->first(fn ($m) => (bool) ($m->pivot?->is_primary ?? false));
        $primaryId = $primaryPivot ? (int) $primaryPivot->id : ($this->manager_id ? (int) $this->manager_id : null);

        if (! $primaryId || $primaryId === (int) $this->id) {
            return null;
        }

        return $primaryId;
    }

    public function getPrimaryManagerUserId(): ?int
    {
        $this->loadMissing(['managers:id,user_id', 'manager:id,user_id']);
        $primaryPivot = $this->managers->first(fn ($m) => (bool) ($m->pivot?->is_primary ?? false));
        $userId = $primaryPivot?->user_id
            ? (int) $primaryPivot->user_id
            : ($this->manager?->user_id ? (int) $this->manager->user_id : null);

        if (! $userId || $userId === (int) $this->user_id) {
            return null;
        }

        return $userId;
    }

    public function isPrimaryManager(int $managerEmployeeId): bool
    {
        return $this->getPrimaryManagerEmployeeId() === $managerEmployeeId;
    }

    /**
     * @return int[]
     */
    public function getAllManagerEmployeeIds(): array
    {
        $this->loadMissing('managers:id');
        $ids = $this->managers->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($this->manager_id) {
            $ids[] = (int) $this->manager_id;
        }

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0 && $id !== (int) $this->id)));
    }

    /**
     * @return int[]
     */
    public function getAllManagerUserIds(): array
    {
        $this->loadMissing(['managers:id,user_id', 'manager:id,user_id']);
        $userIds = $this->managers->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($this->manager?->user_id) {
            $userIds[] = (int) $this->manager->user_id;
        }

        return array_values(array_unique(array_filter(
            $userIds,
            fn (int $uid) => $uid > 0 && $uid !== (int) $this->user_id
        )));
    }

    /**
     * @param int[] $managerIds
     */
    public function syncManagers(array $managerIds, ?int $primaryManagerId = null): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $managerIds),
            fn (int $id) => $id > 0 && $id !== (int) $this->id
        )));

        $primary = ($primaryManagerId && in_array($primaryManagerId, $ids, true))
            ? $primaryManagerId
            : ($ids[0] ?? null);

        $syncPayload = [];
        foreach ($ids as $mid) {
            $syncPayload[$mid] = ['is_primary' => ($mid === $primary)];
        }

        $this->managers()->sync($syncPayload);

        if ((int) ($this->manager_id ?? 0) !== (int) ($primary ?? 0)) {
            $this->manager_id = $primary;
            $this->save();
        }
    }

    /**
     * تحديث المسؤولين المباشرين بنمط الإضافة أو الاستبدال أو الفك دون تكرار منطق المزامنة.
     *
     * @param int[] $managerIds
     */
    public function syncManagersWithMode(array $managerIds, string $mode = 'replace', ?int $primaryManagerId = null): void
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $managerIds),
            fn (int $id) => $id > 0 && $id !== (int) $this->id
        )));

        if ($mode === 'append') {
            $existingIds = $this->getAllManagerEmployeeIds();
            $merged = array_values(array_unique(array_merge($existingIds, $cleanIds)));
            $currentPrimary = $this->getPrimaryManagerEmployeeId();
            $targetPrimary = ($primaryManagerId && in_array($primaryManagerId, $merged, true))
                ? $primaryManagerId
                : ($currentPrimary && in_array($currentPrimary, $merged, true) ? $currentPrimary : ($merged[0] ?? null));

            $this->syncManagers($merged, $targetPrimary);
            return;
        }

        if ($mode === 'detach') {
            $existingIds = $this->getAllManagerEmployeeIds();
            $remaining = array_values(array_diff($existingIds, $cleanIds));
            $currentPrimary = $this->getPrimaryManagerEmployeeId();
            $targetPrimary = ($currentPrimary && in_array($currentPrimary, $remaining, true))
                ? $currentPrimary
                : ($remaining[0] ?? null);

            $this->syncManagers($remaining, $targetPrimary);
            return;
        }

        $this->syncManagers($cleanIds, $primaryManagerId);
    }

    public function shifts()
    {
        return $this->belongsToMany(Shift::class, 'branch_employee_shift')
                    ->withPivot('branch_id', 'working_days')
                    ->withTimestamps();
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function requests()
    {
        return $this->hasMany(EmployeeRequest::class);
    }

    public function violations()
    {
        return $this->hasMany(EmployeeViolation::class, 'user_id', 'user_id');
    }

    public function achievements()
    {
        return $this->hasMany(EmployeeAchievement::class, 'user_id', 'user_id');
    }

    public function masterTimetables()
    {
        return $this->hasMany(MasterTimetable::class, 'teacher_id', 'user_id');
    }

    public function substituteCoverages()
    {
        return $this->hasMany(ClassCoverage::class, 'substitute_teacher_id', 'user_id');
    }

    public function lessonPreparations()
    {
        return $this->hasMany(LessonPreparation::class, 'teacher_id', 'user_id');
    }

    public function meetingParticipations()
    {
        return $this->hasMany(MeetingParticipant::class, 'user_id', 'user_id');
    }
}
