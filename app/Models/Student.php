<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = ['user_id', 'transport_subscription'];

    // بيانات المستخدم الأساسية للطالب (الاسم، كلمة المرور)
    public function user(): BelongsTo { 
        return $this->belongsTo(User::class); 
    }

    // السجل الأكاديمي التاريخي (كل سنوات دراسته)
    public function enrollments(): HasMany { 
        return $this->hasMany(Enrollment::class); 
    }

    // الرصيد المالي وحالة الحساب
    public function financialMapping(): HasOne {
        return $this->hasOne(FinancialMapping::class);
    }

    // جلب أولياء أمور هذا الطالب
    public function parents()
    {
        return $this->belongsToMany(User::class, 'parent_student', 'student_id', 'parent_id')
                    ->withPivot('relationship_type')
                    ->withTimestamps();
    }

    /**
     * دالة مساعدة متقدمة: تجلب "التسجيل الحالي" للطالب فقط
     * بدلاً من جلب كل تاريخه الدراسي
     */
    public function currentEnrollment(): HasOne {
        return $this->hasOne(Enrollment::class)->latestOfMany();
    }

    // السجل الطبي للطالب في العيادة
    public function medicalRecord(): HasOne {
        return $this->hasOne(StudentMedicalRecord::class);
    }

    // سجل الإنجازات
    public function achievements(): HasMany {
        return $this->hasMany(StudentAchievement::class);
    }

    // زيارات الطالب للعيادة
    public function clinicVisits(): HasMany {
        return $this->hasMany(ClinicVisit::class);
    }

    // المخالفات
    public function violations(): HasMany {
        return $this->hasMany(StudentViolation::class);
    }

    // التعهدات
    public function pledges(): HasMany {
        return $this->hasMany(StudentPledge::class);
    }

    // استدعاءات أولياء الأمور
    public function parentSummons(): HasMany {
        return $this->hasMany(ParentSummon::class);
    }

    // زيارات أولياء الأمور
    public function parentVisits(): HasMany {
        return $this->hasMany(ParentVisit::class);
    }

    // الدرجات الشهرية
    public function monthlyGrades() {
        return $this->hasManyThrough(MonthlyGrade::class, Enrollment::class);
    }

    // نتائج الفصول
    public function semesterResults() {
        return $this->hasManyThrough(SemesterResult::class, Enrollment::class);
    }

    // سجلات الحضور
    public function attendanceLogs() {
        return $this->hasMany(AttendanceLog::class, 'user_id', 'user_id');
    }

    // الفواتير المالية للطالب
    public function invoices(): HasMany {
        return $this->hasMany(StudentInvoice::class);
    }

    // الأقساط المالية للطالب
    public function installments(): HasMany {
        return $this->hasMany(StudentInstallment::class);
    }

    // سندات القبض والاسترداد للطالب
    public function payments(): HasMany {
        return $this->hasMany(StudentPayment::class);
    }

    // الخصومات والمنح المطبقة على الطالب
    public function discounts(): HasMany {
        return $this->hasMany(StudentDiscount::class);
    }

    // إيصالات التحويل البنكي المرفوعة
    public function bankTransferSubmissions(): HasMany {
        return $this->hasMany(BankTransferSubmission::class);
    }

    // قيود دفتر الأستاذ المالي للطالب
    public function ledgerEntries(): HasMany {
        return $this->hasMany(StudentLedgerEntry::class)->orderBy('entry_date')->orderBy('id');
    }

    // اشتراكات النقل والمواصلات للطالب
    public function transportSubscriptions(): HasMany {
        return $this->hasMany(StudentTransportSubscription::class);
    }

    // الاشتراك النشط الحالي في النقل والمواصلات
    public function activeTransportSubscription(): HasOne {
        return $this->hasOne(StudentTransportSubscription::class)
            ->ofMany(['id' => 'max'], function ($query) {
                $query->where('status', StudentTransportSubscription::STATUS_ACTIVE);
            });
    }
}
