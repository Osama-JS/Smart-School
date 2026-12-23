<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>التقرير المالي العام</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; }
        .kpis { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .kpis td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; width: 16.66%; }
        .sec { font-weight: bold; margin: 10px 0 4px; font-size: 12px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .num { text-align: left; direction: ltr; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'];
        $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'pos_card' => 'بطاقة / POS', 'cheque' => 'شيك', 'online' => 'إلكتروني'];
    @endphp
    <div class="title">التقرير المالي العام — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة (للتحصيل والاستردادات):</strong> {{ $fromDate ?: '...' }} ← {{ $toDate ?: '...' }}</td>
            <td><strong>تاريخ الطباعة:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>إجمالي الصافي المفوتر<br><strong>{{ number_format((float)$s['total_net'], 2) }} {{ $sym }}</strong></td>
            <td>الخصومات المعتمدة<br><strong>{{ number_format((float)$s['approved_discounts_total'], 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المحصّل<br><strong>{{ number_format((float)$s['total_paid'], 2) }} {{ $sym }}</strong> ({{ $s['collection_rate'] }}%)</td>
            <td>المتبقي للتحصيل<br><strong>{{ number_format((float)$s['total_remaining'], 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المتأخرات<br><strong>{{ number_format((float)$s['overdue_amount'], 2) }} {{ $sym }}</strong></td>
            <td>كفالات الجهات المانحة<br><strong>{{ number_format((float)$s['sponsored_total'], 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: ملخص الرسوم والتحصيل حسب الصفوف الدراسية</div>
    <table class="data">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                <th>عدد الفواتير</th>
                <th>إجمالي الصافي</th>
                <th>الخصومات</th>
                <th>المحصّل</th>
                <th>المتبقي</th>
                <th>نسبة التحصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_grade'] as $row)
                <tr>
                    <td>{{ $row['grade_name'] }}</td>
                    <td>{{ $row['invoices_count'] }}</td>
                    <td class="num">{{ number_format((float)$row['total_net'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_discount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_paid'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['total_remaining'], 2) }}</strong></td>
                    <td class="num">{{ $row['collection_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <table style="width:100%; border-collapse: collapse;">
        <tr>
            <td style="width:50%; vertical-align:top; padding-left:6px;">
                <div class="sec">ثانياً: التحصيل حسب طريقة الدفع (خلال الفترة)</div>
                <table class="data">
                    <thead><tr><th>طريقة الدفع</th><th>السندات</th><th>الإجمالي</th><th>النسبة</th></tr></thead>
                    <tbody>
                        @forelse($report['by_method'] as $row)
                            <tr>
                                <td>{{ $methodLabels[$row['payment_method']] ?? $row['payment_method'] }}</td>
                                <td>{{ $row['count'] }}</td>
                                <td class="num">{{ number_format((float)$row['total'], 2) }}</td>
                                <td class="num">{{ $row['share_percent'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="text-align:center;">لا توجد سندات في الفترة</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td style="width:50%; vertical-align:top; padding-right:6px;">
                <div class="sec">ثالثاً: ملخص بنود الرسوم</div>
                <table class="data">
                    <thead><tr><th>بند الرسوم</th><th>العدد</th><th>الإجمالي</th><th>النسبة</th></tr></thead>
                    <tbody>
                        @forelse($report['by_fee_item'] as $row)
                            <tr>
                                <td>{{ $row['fee_type_name'] }}</td>
                                <td>{{ $row['items_count'] }}</td>
                                <td class="num">{{ number_format((float)$row['total_amount'], 2) }}</td>
                                <td class="num">{{ $row['share_percent'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="text-align:center;">لا توجد بنود</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
