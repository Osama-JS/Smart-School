<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>مقارنة الفروع التنفيذي</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 9.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 9.5px; }
        table.data tfoot td { background: #f1f5f9; font-weight: bold; border-top: 2px solid #94a3b8; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $gt = $report['grand_totals'] ?? []; @endphp
    <div class="title">تقرير مقارنة الفروع التنفيذي</div>
    <table class="meta">
        <tr>
            <td><strong>السنة الدراسية المطابقة:</strong> {{ $report['academic_year_name'] ?? 'جميع الأعوام' }}</td>
            <td><strong>عدد الفروع:</strong> {{ count($report['branches'] ?? []) }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي المفوتر<br><strong>{{ number_format((float)($gt['total_billed'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي الخصومات<br><strong>{{ number_format((float)($gt['total_discounts'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المحصّل<br><strong>{{ number_format((float)($gt['total_collected'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $gt['collection_rate'] ?? 0 }}%)</td>
            <td>إجمالي المتبقي<br><strong>{{ number_format((float)($gt['total_remaining'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المتأخر<br><strong>{{ number_format((float)($gt['total_overdue'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>المحجوبون<br><strong>{{ $gt['blocked_students_count'] ?? 0 }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الفرع</th>
                <th>السنة المطابقة</th>
                <th>المفوتر الصافي</th>
                <th>الخصومات</th>
                <th>المحصّل</th>
                <th>المتبقي</th>
                <th>المتأخر</th>
                <th>التحصيل %</th>
                <th>محجوبون</th>
                <th>تحويلات معلقة</th>
                <th>خصومات معلقة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['branches'] ?? [] as $row)
                <tr>
                    <td><strong>{{ $row['branch_name'] }}</strong></td>
                    <td>{{ $row['academic_year_name'] }}</td>
                    <td class="num">{{ number_format((float)$row['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_discounts'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_collected'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_remaining'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_overdue'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['collection_rate'], 1) }}%</td>
                    <td class="num">{{ $row['blocked_students_count'] }}</td>
                    <td class="num">{{ $row['pending_transfers_count'] }}</td>
                    <td class="num">{{ $row['pending_discounts_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center;">لا توجد فروع نشطة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">الإجمالي الكلي</td>
                <td class="num">{{ number_format((float)($gt['total_billed'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float)($gt['total_discounts'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float)($gt['total_collected'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float)($gt['total_remaining'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float)($gt['total_overdue'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float)($gt['collection_rate'] ?? 0), 1) }}%</td>
                <td class="num">{{ $gt['blocked_students_count'] ?? 0 }}</td>
                <td class="num">{{ $gt['pending_transfers_count'] ?? 0 }}</td>
                <td class="num">{{ $gt['pending_discounts_count'] ?? 0 }}</td>
            </tr>
        </tfoot>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
