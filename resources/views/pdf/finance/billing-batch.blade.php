<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف دفعة إنزال الرسوم - {{ $batch->batch_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; background: #f8fafc; }
        table.meta td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10.5px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: center; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: center; font-size: 10px; }
        table.data td.right { text-align: right; }
        .signatures { width: 100%; margin-top: 28px; border-collapse: collapse; }
        .signatures td { width: 33.3%; text-align: center; font-size: 10.5px; padding-top: 26px; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $symbol = $setting->currency_symbol ?? 'ريال';
        $modeLabel = $batch->mode === 'annual' ? 'إنزال رسوم أساسية' : 'إنزال بند إضافي (' . ($batch->feeType?->name ?? '') . ')';
        $statusMap = [
            'completed' => 'مكتملة',
            'partially_reversed' => 'تراجع جزئي',
            'reversed' => 'متراجع عنها',
        ];
    @endphp

    <div class="title">
        كشف دفعة إنزال الرسوم الدراسية — {{ $design['school_name'] ?? '' }} / {{ $design['branch_name'] ?? '' }}
    </div>

    <table class="meta">
        <tr>
            <td><strong>رقم الدفعة:</strong> {{ $batch->batch_number }}</td>
            <td><strong>السنة الدراسية:</strong> {{ $batch->academicYear?->name ?? '—' }}</td>
            <td><strong>النوع:</strong> {{ $modeLabel }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ $batch->issue_date?->format('Y-m-d') }}</td>
        </tr>
        <tr>
            <td><strong>النطاق:</strong> {{ $batch->scope_summary ?? '—' }}</td>
            <td><strong>نسبة الاحتساب:</strong> {{ number_format((float) $batch->proration_percent, 0) }}%</td>
            <td><strong>الحالة:</strong> {{ $statusMap[$batch->status] ?? $batch->status }}</td>
            <td><strong>المنفّذ:</strong> {{ $batch->creator?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td><strong>المستهدفون:</strong> {{ $batch->target_count }}</td>
            <td><strong>الفواتير المُصدرة:</strong> {{ $batch->created_count }} / <strong>المُحدَّثة:</strong> {{ $batch->updated_count }}</td>
            <td><strong>المتخطون:</strong> {{ $batch->skipped_count }}</td>
            <td><strong>إجمالي الدفعة:</strong> {{ number_format((float) $batch->total_amount, 2) }} {{ $symbol }}</td>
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
                <th>رقم الفاتورة</th>
                <th>اسم الطالب</th>
                <th>الصف / الشعبة</th>
                <th>المبلغ قبل الخصم</th>
                <th>الخصومات</th>
                <th>الضريبة</th>
                <th>الصافي</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batch->invoices as $idx => $inv)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $inv->invoice_number }}</strong></td>
                    <td class="right">{{ $inv->student?->user?->name ?? ('طالب #' . $inv->student_id) }}</td>
                    <td>{{ $inv->enrollment?->division?->grade?->name ?? '—' }} / {{ $inv->enrollment?->division?->name ?? '—' }}</td>
                    <td>{{ number_format((float) $inv->subtotal, 2) }}</td>
                    <td>{{ number_format((float) $inv->discount_total, 2) }}</td>
                    <td>{{ number_format((float) $inv->tax_total, 2) }}</td>
                    <td><strong>{{ number_format((float) $inv->net_total, 2) }}</strong></td>
                    <td>{{ number_format((float) $inv->paid_total, 2) }}</td>
                    <td>{{ number_format((float) $inv->remaining_balance, 2) }}</td>
                    <td>
                        @switch($inv->status)
                            @case('paid') مدفوعة @break
                            @case('partial') جزئية @break
                            @case('overdue') متأخرة @break
                            @case('cancelled') ملغاة @break
                            @default صادرة
                        @endswitch
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" style="padding: 14px; color: #64748b;">لا توجد فواتير مستقلة مرتبطة بهذه الدفعة (قد تكون بنوداً مضافة على فواتير قائمة).</td>
                </tr>
            @endforelse
        </tbody>
        @if($batch->invoices->isNotEmpty())
            <tfoot>
                <tr style="background:#f8fafc; font-weight:bold;">
                    <td colspan="4" class="right"><strong>الإجمالي الكلي للفواتير</strong></td>
                    <td>{{ number_format((float) $batch->invoices->sum('subtotal'), 2) }}</td>
                    <td>{{ number_format((float) $batch->invoices->sum('discount_total'), 2) }}</td>
                    <td>{{ number_format((float) $batch->invoices->sum('tax_total'), 2) }}</td>
                    <td>{{ number_format((float) $batch->invoices->sum('net_total'), 2) }}</td>
                    <td>{{ number_format((float) $batch->invoices->sum('paid_total'), 2) }}</td>
                    <td>{{ number_format((float) $batch->invoices->sum('remaining_balance'), 2) }}</td>
                    <td>{{ $symbol }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <table class="signatures">
        <tr>
            <td>المحاسب / منفذ الإنزال<br><br>______________________</td>
            <td>المدير المالي<br><br>______________________</td>
            <td>اعتماد الإدارة<br><br>______________________</td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
