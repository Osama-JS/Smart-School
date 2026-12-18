<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Section extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = ['branch_id', 'name'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** جلب جميع الصفوف التابعة لهذه المرحلة */
    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    /** المستخدمون (الوكلاء والمشرفون) المرتبطون بهذه المرحلة */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_sections')->withTimestamps();
    }

    public function scopeForBranch($query, $branchId)
    {
        if ($branchId) {
            return $query->where('branch_id', $branchId);
        }
        return $query;
    }
}
