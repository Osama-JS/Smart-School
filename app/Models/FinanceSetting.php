<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class FinanceSetting extends Model
{
    use BelongsToBranch, LogsActivity;

    public const POSTING_AUTO = 'auto_post';
    public const POSTING_DRAFT = 'draft_then_post';
    public const POSTING_THRESHOLD = 'threshold_post';

    protected $fillable = [
        'branch_id',
        'currency_code',
        'currency_symbol',
        'currency_subunit',
        'vat_enabled',
        'vat_rate',
        'tax_registration_number',
        'invoice_prefix',
        'receipt_prefix',
        'refund_prefix',
        'numbering_reset_yearly',
        'accounting_lock_date',
        'allow_backdated_payments',
        'voucher_posting_mode',
        'posting_approval_threshold',
        'require_daily_cashbox_closing',
        'auto_block_enabled',
        'auto_block_overdue_days',
        'auto_block_min_amount',
        'reminder_days_before',
        'bank_accounts',
        'invoice_footer_notes',
    ];

    protected $casts = [
        'vat_enabled' => 'boolean',
        'vat_rate' => 'decimal:2',
        'numbering_reset_yearly' => 'boolean',
        'accounting_lock_date' => 'date',
        'allow_backdated_payments' => 'boolean',
        'posting_approval_threshold' => 'decimal:2',
        'require_daily_cashbox_closing' => 'boolean',
        'auto_block_enabled' => 'boolean',
        'auto_block_overdue_days' => 'integer',
        'auto_block_min_amount' => 'decimal:2',
        'reminder_days_before' => 'array',
        'bank_accounts' => 'array',
    ];

    public static function forBranch(?int $branchId): ?self
    {
        if ($branchId !== null) {
            $setting = static::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->first();

            if ($setting) {
                return $setting;
            }
        }

        return static::withoutGlobalScope('branch_isolation')
            ->whereNull('branch_id')
            ->first();
    }
}
