<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>قرار رفع/خفض الرسوم - {{ $batch->batch_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; background: #f8fafc; }
        table.meta td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10.5px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: center; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: center; font-size: 10px; }
        table.data td.right { text-align: right; }
        .signatures { width: 100%; margin-top: 26px; border-collapse: collapse; }
        .signatures td { width: 33.3%; text-align: center; font-size: 10.5px; padding-top: 24px; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $symbol = $setting->currency_symbol ?? 'ريال';
        $dirLabel = $batch->direction === 'increase' ? 'رفع الرسوم' : 'خفض الرسوم';
        $valLabel = $batch->value . ' ' . ($batch->adjustment_type === 'percentage' ? '%' : $symbol);
        $scopeLabels = [
            'structures' => 'التسعيرات والخطط فقط',
            'invoices' => 'الفواتير الصادرة فقط',
            'both' => 'التسعيرات والفواتير معاً',
        ];
        $typeLabels = [
            'fee_structure' => 'تسعيرة صف',
            'fee_plan_item' => 'بند خطة رسوم',
            'student_invoice' => 'فاتورة طالب',
        ];
    @endphp

    <div class="title">
        قرار {{ $dirLabel }} الدراسية — {{ $design['school_name'] ?? '' }} / {{ $design['branch_name'] ?? '' }}
    </div>

    <table class="meta">
        <tr>
            <td><strong>رقم الدفعة:</strong> {{ $batch->batch_number }}</td>
            <td><strong>رقم القرار الإداري:</strong> {{ $batch->decision_ref ?? '—' }}</td>
            <td><strong>الاتجاه والقيمة:</strong> {{ $dirLabel }} ({{ $valLabel }})</td>
            <td><strong>تاريخ السريان:</strong> {{ $batch->effective_date?->format('Y-m-d') }}</td>
        </tr>
        <tr>
            <td><strong>السنة الدراسية:</strong> {{ $batch->academicYear?->name ?? '—' }}</td>
            <td><strong>الهدف:</strong> {{ $scopeLabels[$batch->target_scope] ?? $batch->target_scope }}</td>
            <td><strong>الحالة:</strong> {{ $batch->status === 'reversed' ? 'متراجع عنها' : 'منفذة' }}</td>
            <td><strong>المنفّذ:</strong> {{ $batch->creator?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>السبب:</strong> {{ $batch->reason }}</td>
            <td><strong>الإجمالي قبل:</strong> {{ number_format((float) $batch->total_before, 2) }} {{ $symbol }}</td>
            <td><strong>الإجمالي بعد:</strong> {{ number_format((float) $batch->total_after, 2) }} {{ $symbol }} (فرق: {{ number_format((float) $batch->total_delta, 2) }})</td>
        </tr>
        @if($batch->reversal_reason)
            <tr>
                <td colspan="4"><strong>سبب التراجع:</strong> {{ $batch->reversal_reason }} ({{ $batch->reversedBy?->name ?? '' }} — {{ $batch->reversed_at?->format('Y-m-d H:i') }})</td>
            </tr>
        @endif
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>نوع السجل</th>
                <th>الوصف</th>
                <th>المبلغ القديم</th>
                <th>المبلغ الجديد</th>
                <th>الفرق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batch->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $typeLabels[$item->item_type] ?? $item->item_type }}</td>
                    <td class="right">{{ $item->label }}</td>
                    <td>{{ number_format((float) $item->old_amount, 2) }}</td>
                    <td><strong>{{ number_format((float) $item->new_amount, 2) }}</strong></td>
                    <td>{{ (float) $item->delta_amount >= 0 ? '+' : '' }}{{ number_format((float) $item->delta_amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="padding: 12px; color: #64748b;">لا توجد بنود متأثرة.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="signatures">
        <tr>
            <td>المحاسب / معدّ القرار<br><br>______________________</td>
            <td>المدير المالي<br><br>______________________</td>
            <td>اعتماد الإدارة العليا<br><br>______________________</td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
