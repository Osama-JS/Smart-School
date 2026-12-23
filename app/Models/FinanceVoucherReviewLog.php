<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceVoucherReviewLog extends Model
{
    use BelongsToBranch;

    public const VOUCHER_PAYMENT = 'student_payment';
    public const VOUCHER_TRANSFER = 'transfer_voucher';

    public const ACTION_REVIEWED = 'reviewed';
    public const ACTION_FLAGGED = 'flagged';
    public const ACTION_RELEASED = 'released';

    protected $fillable = [
        'branch_id',
        'voucher_type',
        'voucher_id',
        'voucher_number',
        'action',
        'old_status',
        'new_status',
        'reason',
        'performed_by',
        'ip_address',
    ];

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
