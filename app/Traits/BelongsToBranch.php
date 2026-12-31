<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToBranch
{
    // علم برمجى لمنع التكرار اللانهائي (Infinite Recursion) عند جلب بيانات المستخدم المسجل
    protected static $resolvingBranchScope = false;

    protected static function bootBelongsToBranch()
    {
        static::addGlobalScope('branch_isolation', function (Builder $builder) {
            // إذا كنا نقوم حالياً بحل الصلاحية أو جلب المستخدم المسجل، نتخطى الفلترة لتجنب الدوران اللانهائي
            if (static::$resolvingBranchScope) {
                return;
            }

            static::$resolvingBranchScope = true;

            try {
                if (auth()->check()) {
                    $user = auth()->user();

                    $from = $builder->getQuery()->from;
                    if (is_string($from) && stripos($from, ' as ') !== false) {
                        $parts = preg_split('/\s+as\s+/i', $from);
                        $table = trim($parts[1]);
                    } else {
                        $table = is_string($from) ? $from : $builder->getModel()->getTable();
                    }

                    $user->loadMissing('role');

                    // إذا كان مدير نظام وقام باختيار محاكاة فرع معين عبر الجلسة (Session)
                    if ($user->role && $user->role->name === 'مدير النظام') {
                        if (request()->hasSession() && session()->has('active_branch_id')) {
                            $builder->where($table . '.branch_id', session('active_branch_id'));
                        }
                    }
                    // إذا كان رئيس مجلس الإدارة أو يملك صلاحية إدارة لوحة القيادة التنفيذية
                    elseif ($user->canManageExecutive()) {
                        if (request()->is('executive', 'executive/*')) {
                            // مسارات القيادة التنفيذية عابرة للفروع وتدير الفلترة صراحةً
                        } elseif (request()->hasSession() && ($selected = session('chairman_active_branch_id', 'all')) && $selected !== 'all') {
                            $builder->where($table . '.branch_id', (int) $selected);
                        } elseif ($user->branch_id !== null) {
                            $builder->where($table . '.branch_id', $user->branch_id);
                        }
                    }
                    // إذا لم يكن مديراً نظاماً أو تنفيذياً، نقصر البيانات على فرعه الخاص به فقط
                    elseif ($user->role && $user->role->name !== 'مدير النظام') {
                        $builder->where($table . '.branch_id', $user->branch_id);
                    }
                }
            } finally {
                static::$resolvingBranchScope = false;
            }
        });

        // عند إنشاء أي سجل جديد، يتم ربطه تلقائياً بفرع المستخدم
        static::creating(function ($model) {
            if (static::$resolvingBranchScope) {
                return;
            }

            static::$resolvingBranchScope = true;

            try {
                if (auth()->check() && !$model->branch_id) {
                    $model->branch_id = auth()->user()->branch_id;
                }
            } finally {
                static::$resolvingBranchScope = false;
            }
        });
    }

    /**
     * العلاقة مع الفرع التابع له هذا النموذج
     */
    public function branch()
    {
        return $this->belongsTo(\App\Models\Branch::class, 'branch_id');
    }
}
