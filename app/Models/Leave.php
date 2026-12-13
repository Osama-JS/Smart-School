<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Leave extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'employee_id',
        'academic_year_id',
        'semester_id',
        'leave_type_id',
        'employee_request_id',
        'start_date',
        'end_date',
        'counted_days',
        'paid_days',
        'unpaid_days',
        'is_paid',
        'is_exception',
        'status',
        'reason',
        'attachment_path',
    ];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'counted_days' => 'integer',
        'paid_days'    => 'integer',
        'unpaid_days'  => 'integer',
        'is_paid'      => 'boolean',
        'is_exception' => 'boolean',
    ];

    protected $appends = ['attachment_url'];

    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment_path ? asset('storage/' . $this->attachment_path) : null;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function semester()
    {
        return $this->belongsTo(Semester::class);
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function employeeRequest()
    {
        return $this->belongsTo(EmployeeRequest::class, 'employee_request_id');
    }
}
