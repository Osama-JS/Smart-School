<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancePostingBatch extends Model
{
    use BelongsToBranch, LogsActivity;

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'branch_id',
        'batch_number',
        'batch_date',
        'status',
        'cashier_id',
        'posted_by',
        'posted_at',
        'payments_count',
        'total_cash',
        'total_bank_transfer',
        'total_pos_card',
        'total_other',
        'total_refunds',
        'net_total',
        'notes',
    ];

    protected $casts = [
        'batch_date' => 'date',
        'posted_at' => 'datetime',
        'payments_count' => 'integer',
        'total_cash' => 'decimal:2',
        'total_bank_transfer' => 'decimal:2',
        'total_pos_card' => 'decimal:2',
        'total_other' => 'decimal:2',
        'total_refunds' => 'decimal:2',
        'net_total' => 'decimal:2',
    ];

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(StudentPayment::class, 'posting_batch_id');
    }
}
