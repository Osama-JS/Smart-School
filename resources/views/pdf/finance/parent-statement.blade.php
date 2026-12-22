<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب ولي أمر موحد - {{ $statement['parent']['name'] }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid #0f172a; margin-bottom: 12px; }
        .header td { padding-bottom: 8px; vertical-align: top; }
        .title { background: #0f172a; color: #fff; text-align: center; padding: 7px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 8px; }
        .subtitle { text-align: center; color: #475569; font-size: 9.5px; margin-bottom: 12px; }
        h4 { margin: 10px 0 5px; font-size: 10.5px; color: #0f172a; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4.5px 6px; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 6px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .badge-blocked { background: #fee2e2; color: #b91c1c; padding: 1px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .footer { margin-top: 16px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <strong>{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</strong><br>
                {{ $design['branch_name'] ?? '' }}
            </td>
            <td style="text-align:left;">
                ولي الأمر: <strong>{{ $statement['parent']['name'] }}</strong><br>
                الجوال: <span class="num">{{ $statement['parent']['phone'] ?: '—' }}</span>
            </td>
        </tr>
    </table>

    <div class="title">كشف حساب ولي أمر موحد (جميع الأبناء)</div>
    <div class="subtitle">
        الفترة: {{ $fromDate ?: 'من البداية' }} إلى {{ $toDate ?: 'حتى تاريخه' }}
        — عدد الأبناء: {{ count($statement['children']) }}
        — العملة: {{ $setting->currency_symbol }}
    </div>

    <table class="summary">
        <tr>
            <td>الرصيد الافتتاحي<br><strong class="num">{{ number_format((float)$statement['opening_balance'], 2) }}</strong></td>
            <td>إجمالي المدين<br><strong class="num">{{ number_format((float)$statement['total_debit'], 2) }}</strong></td>
            <td>إجمالي الدائن<br><strong class="num">{{ number_format((float)$statement['total_credit'], 2) }}</strong></td>
            <td>الرصيد الختامي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$statement['closing_balance'], 2) }}</strong></td>
        </tr>
    </table>

    @if(!empty($statement['children']))
        <h4>ملخص أرصدة الأبناء</h4>
        <table class="data">
            <thead>
                <tr>
                    <th>الطالب</th>
                    <th>الرقم الأكاديمي</th>
                    <th>الصف / الشعبة</th>
                    <th>الرصيد السابق</th>
                    <th>المدين</th>
                    <th>الدائن</th>
                    <th>الرصيد الختامي</th>
                    <th>الحركات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($statement['children'] as $child)
                    <tr>
                        <td>
                            <strong>{{ $child['student_name'] }}</strong>
                            @if($child['is_result_blocked'])
                                <span class="badge-blocked">محجوب</span>
                            @endif
                        </td>
                        <td class="num">{{ $child['username'] }}</td>
                        <td>{{ $child['grade_name'] }} / {{ $child['division_name'] }}</td>
                        <td class="num">{{ number_format((float)$child['opening_balance'], 2) }}</td>
                        <td class="num">{{ number_format((float)$child['total_debit'], 2) }}</td>
                        <td class="num">{{ number_format((float)$child['total_credit'], 2) }}</td>
                        <td class="num"><strong>{{ number_format((float)$child['closing_balance'], 2) }}</strong></td>
                        <td class="num">{{ $child['entries_count'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h4>التسلسل الزمني الموحّد للحركات</h4>
    <table class="data">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>الطالب</th>
                <th>النوع</th>
                <th>البيان</th>
                <th>مدين (+)</th>
                <th>دائن (-)</th>
                <th>الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            <tr style="background:#f8fafc;">
                <td colspan="6"><strong>الرصيد الافتتاحي قبل الفترة</strong></td>
                <td class="num"><strong>{{ number_format((float)$statement['opening_balance'], 2) }}</strong></td>
            </tr>
            @php
                $typeLabels = [
                    'invoice' => 'فاتورة',
                    'payment' => 'سند قبض',
                    'discount' => 'خصم / منحة',
                    'refund' => 'استرداد',
                    'credit_note' => 'إشعار دائن',
                    'void' => 'إلغاء',
                    'carry_forward' => 'رصيد مرحّل',
                    'adjustment' => 'تعديل رسوم',
                ];
            @endphp
            @forelse($statement['entries'] as $entry)
                <tr>
                    <td class="num">{{ $entry['entry_date'] }}</td>
                    <td>{{ $entry['student_name'] }}</td>
                    <td>{{ $typeLabels[$entry['entry_type']] ?? $entry['entry_type'] }}</td>
                    <td>{{ $entry['description'] }}</td>
                    <td class="num">{{ $entry['debit'] > 0 ? number_format((float)$entry['debit'], 2) : '—' }}</td>
                    <td class="num">{{ $entry['credit'] > 0 ? number_format((float)$entry['credit'], 2) : '—' }}</td>
                    <td class="num"><strong>{{ number_format((float)$entry['running_balance'], 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b;padding:12px;">لا توجد حركات مالية مسجلة ضمن الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">الإجمالي العام / الرصيد الختامي</td>
                <td class="num">{{ number_format((float)$statement['total_debit'], 2) }}</td>
                <td class="num">{{ number_format((float)$statement['total_credit'], 2) }}</td>
                <td class="num">{{ number_format((float)$statement['closing_balance'], 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
