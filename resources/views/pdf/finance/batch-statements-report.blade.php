<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشوفات حساب جماعية للطلاب</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 0; }
        .page { padding: 14px; page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 10px; }
        table.meta, table.summary, table.data { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; font-size: 10px; }
        table.summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; width: 25%; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .num { text-align: left; direction: ltr; }
        .footer { margin-top: 16px; text-align: center; font-size: 9px; color: #64748b; border-top: 1px dashed #cbd5e1; padding-top: 6px; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $statusLabels = ['paid' => 'مدفوع', 'partial' => 'جزئي', 'overdue' => 'متأخر', 'pending' => 'قيد السداد', 'waived' => 'معفى'];
    @endphp

    @forelse($report['students'] as $st)
        <div class="page">
            <div class="title">كشف حساب طالب — {{ $design['branch_name'] ?? '' }} ({{ $academicYear?->name ?? 'جميع الأعوام' }})</div>

            <table class="meta">
                <tr>
                    <td><strong>الطالب:</strong> {{ $st['student_name'] }} ({{ $st['username'] }})</td>
                    <td><strong>الصف / الشعبة:</strong> {{ $st['grade_name'] }} / {{ $st['division_name'] }}</td>
                    <td><strong>ولي الأمر:</strong> {{ $st['parent_name'] }} {{ $st['parent_phone'] ? '— ' . $st['parent_phone'] : '' }}</td>
                </tr>
                <tr>
                    <td colspan="2"><strong>الفواتير:</strong> {{ implode('، ', $st['invoice_numbers']) }}</td>
                    <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d') }}</td>
                </tr>
            </table>

            <table class="summary">
                <tr>
                    <td>إجمالي الصافي<br><strong>{{ number_format((float)$st['total_net'], 2) }} {{ $sym }}</strong></td>
                    <td>الخصومات<br><strong>{{ number_format((float)$st['total_discount'], 2) }} {{ $sym }}</strong></td>
                    <td>المدفوع<br><strong>{{ number_format((float)$st['total_paid'], 2) }} {{ $sym }}</strong></td>
                    <td>المتبقي المستحق<br><strong style="color:#be123c;">{{ number_format((float)$st['total_remaining'], 2) }} {{ $sym }}</strong></td>
                </tr>
            </table>

            <table class="data">
                <thead>
                    <tr>
                        <th>الفاتورة</th>
                        <th>القسط</th>
                        <th>تاريخ الاستحقاق</th>
                        <th>المبلغ</th>
                        <th>المدفوع</th>
                        <th>المتبقي</th>
                        <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($st['installments'] as $inst)
                        <tr>
                            <td>{{ $inst['invoice_number'] }}</td>
                            <td>{{ $inst['installment_number'] }}. {{ $inst['title'] }}</td>
                            <td>{{ $inst['due_date'] }}</td>
                            <td class="num">{{ number_format((float)$inst['amount'], 2) }}</td>
                            <td class="num">{{ number_format((float)$inst['paid_amount'], 2) }}</td>
                            <td class="num"><strong>{{ number_format((float)$inst['remaining_amount'], 2) }}</strong></td>
                            <td>{{ $statusLabels[$inst['status']] ?? $inst['status'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;">لا توجد أقساط تفصيلية</td></tr>
                    @endforelse
                </tbody>
            </table>

            <div class="footer">{{ $design['footer_notice'] ?? '' }} — يُرجى السداد في المواعيد المحددة ومراجعة قسم الحسابات عند الاستفسار.</div>
        </div>
    @empty
        <div class="page">
            <div class="title">كشوفات حساب جماعية للطلاب</div>
            <p style="text-align:center; padding: 30px;">لا توجد كشوفات طلاب مطابقة للمعايير المحددة.</p>
        </div>
    @endforelse
</body>
</html>
