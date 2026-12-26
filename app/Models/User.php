<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Casts\SafeEncrypted;
use App\Traits\BelongsToBranch;

class User extends Authenticatable
{
    use \App\Traits\LogsActivity;
    use HasApiTokens, Notifiable, BelongsToBranch;

    protected $fillable = [
        'branch_id', 'role_id', 'name', 'username', 'password', 'visible_password', 'must_change_password', 'is_active', 'email', 'phone', 'avatar'
    ];

    protected $casts = [
        'visible_password' => SafeEncrypted::class,
        'must_change_password' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $hidden = ['password', 'remember_token', 'visible_password'];

    // العلاقات الأساسية
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function role(): BelongsTo { return $this->belongsTo(Role::class); }

    // الرقابة والنشاطات
    public function activityLogs(): HasMany { return $this->hasMany(ActivityLog::class); }
    public function notifications(): HasMany { return $this->hasMany(Notification::class); }
    public function loginLogs(): HasMany { return $this->hasMany(UserLoginLog::class); }
    public function attendanceLogs(): HasMany { return $this->hasMany(AttendanceLog::class); }
    public function classAttendances(): HasMany { return $this->hasMany(ClassAttendance::class, 'student_id'); }

    // جلب الأبناء المرتبطين بولي الأمر هذا
    public function children()
    {
        return $this->belongsToMany(Student::class, 'parent_student', 'parent_id', 'student_id')
                    ->withPivot('relationship_type') // لجلب نوع القرابة (أب، أم)
                    ->withTimestamps();
    }

    // العلاقات الأكاديمية (حسب الدور)
    public function student(): HasOne { return $this->hasOne(Student::class); }
    public function employee(): HasOne { return $this->hasOne(Employee::class); }
    public function lessonPreparations(): HasMany { return $this->hasMany(LessonPreparation::class, 'teacher_id'); }
    public function classroomVisits(): HasMany { return $this->hasMany(ClassroomVisit::class, 'teacher_id'); }
    public function proctoringExams(): \Illuminate\Database\Eloquent\Relations\BelongsToMany { return $this->belongsToMany(ExamScheduleItem::class, 'exam_schedule_item_user'); }

    // نطاقات الإشراف المسندة للمستخدم (مراحل/أقسام + صفوف + شعب + مواد دراسية + استثناءات فردية)
    public function assignedSections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'user_sections')->withTimestamps();
    }

    public function assignedGrades(): BelongsToMany
    {
        return $this->belongsToMany(Grade::class, 'user_grades')->withTimestamps();
    }

    public function assignedDivisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'user_divisions')->withTimestamps();
    }

    public function assignedSubjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'user_subjects')->withTimestamps();
    }

    public function supervisionOverride(): HasOne
    {
        return $this->hasOne(UserSupervisionOverride::class);
    }

    // المفضلة وتقييم المكتبة الرقمية
    public function bookmarkedLibraryItems()
    {
        return $this->belongsToMany(LibraryItem::class, 'library_bookmarks')->withTimestamps();
    }

    public function libraryRatings()
    {
        return $this->belongsToMany(LibraryItem::class, 'library_ratings')->withPivot('rating')->withTimestamps();
    }

    /**
     * التحقق من أن المستخدم يحمل دور رئيس مجلس الإدارة
     */
    public function isChairman(): bool
    {
        $roleName = trim((string) ($this->role?->name ?? ''));

        return in_array($roleName, Role::CHAIRMAN_NAMES, true);
    }

    /**
     * دالة برمجية للتحقق من امتلاك المستخدم لصلاحية معينة
     */
    public function hasPermission(string $permissionName): bool
    {
        if (!$this->role) {
            return false;
        }
        if ($this->role->name === 'مدير النظام') {
            // مدير النظام مسؤول عن البنية التقنية والإعدادات العامة فقط ولا يملك وصولاً للتقارير المدرسية والتشغيلية
            if (in_array($permissionName, ['إدارة التقارير', 'عرض التقارير', 'إضافة تقرير', 'تعديل تقرير', 'إدارة قوالب التقارير'])) {
                return false;
            }
            return true;
        }
        if ($this->isChairman()) {
            // رئيس مجلس الإدارة يملك صلاحية التعديل والاعتماد الكاملة داخل جميع الفروع
            return true;
        }
        if ($this->role->name === 'مدير عام') {
            return true;
        }
        if ($this->role->name === 'طالب' && $permissionName === 'عرض المكتبة الرقمية') {
            return true;
        }
        return $this->role->permissions()->where('name', $permissionName)->exists();
    }

    /**
     * توليد مفتاح تخزين مؤقت معزول تلقائياً بحسب فرع المستخدم
     */
    public function branchCacheKey(string $key): string
    {
        return "branch_{$this->branch_id}_{$key}";
    }

    /**
     * توليد مسار تخزين ملفات معزول تلقائياً بحسب فرع المستخدم
     */
    public function branchStoragePath(string $subPath): string
    {
        return "branches/{$this->branch_id}/" . ltrim($subPath, '/');
    }

    /**
     * توجيه إشعارات الواتساب إلى رقم جوال المستخدم
     */
    public function routeNotificationForWhatsApp()
    {
        if (!$this->phone) {
            return null;
        }

        // إزالة أي رموز أو مسافات من الرقم
        $phone = preg_replace('/[^0-9]/', '', $this->phone);

        // إذا كان الرقم يبدأ بـ 05 (رقم سعودي محلي)، نقوم بتحويله للصيغة الدولية
        if (str_starts_with($phone, '05')) {
            $phone = '966' . substr($phone, 1);
        }

        return $phone;
    }

    /**
     * جلب الحسابات المرتبطة للمستخدم في الفروع الأخرى
     */
    public function getLinkedAccounts()
    {
        $nationalId = $this->national_id ?? $this->employee?->national_id;
        $phone = $this->phone;
        $email = $this->email;

        if (empty($nationalId) && empty($phone) && empty($email)) {
            return collect([]);
        }

        return self::with(['branch:id,name', 'role:id,name'])
            ->where('id', '!=', $this->id)
            ->where('is_active', true)
            ->where(function ($query) use ($nationalId, $phone, $email) {
                if (!empty($nationalId)) {
                    $query->orWhere('national_id', $nationalId)
                          ->orWhereHas('employee', function ($eq) use ($nationalId) {
                              $eq->where('national_id', $nationalId);
                          });
                }
                if (!empty($phone)) {
                    $query->orWhere('phone', $phone);
                }
                if (!empty($email)) {
                    $query->orWhere('email', $email);
                }
            })
            ->get();
    }

    /**
     * استرجاع كلمة المرور القابلة للعرض بشكل آمن بعد فك التشفير
     */
    public function getDecryptedVisiblePassword(): ?string
    {
        try {
            $value = $this->visible_password;
            return is_string($value) && $value !== '' ? $value : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function deviceTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    /**
     * جميع رموز أجهزة FCM الفريدة للمستخدم (من جدول الأجهزة المتعددة + العمود القديم للتوافق)
     *
     * @return string[]
     */
    public function allFcmTokens(): array
    {
        $tokens = $this->relationLoaded('deviceTokens')
            ? $this->deviceTokens->pluck('token')->all()
            : $this->deviceTokens()->pluck('token')->all();

        if (!empty($this->fcm_token)) {
            $tokens[] = $this->fcm_token;
        }

        $cleaned = [];
        foreach ($tokens as $token) {
            if (is_string($token)) {
                $trimmed = trim($token);
                if ($trimmed !== '') {
                    $cleaned[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($cleaned));
    }
}

