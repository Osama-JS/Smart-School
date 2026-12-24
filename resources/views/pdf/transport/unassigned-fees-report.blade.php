<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طلاب غير موزعين وعليهم رسوم مواصلات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9px; margin: 0; padding: 12px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 7px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 4px; text-align: right; font-size: 8.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px; font-size: 8.5px; vertical-align: top; }
        .flag-yes { color: #b45309; font-weight: bold; }
        .flag-no { color: #64748b; }
        .subtotal td { background: #f8fafc; font-weight: bold; border-top: 1.5px solid #94a3b8; }
        .footer { margin-top: 12px; text-align: center; font-size: 9.5px; color: #1e293b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="title">كشف الطلاب غير الموزعين وعليهم رسوم مواصلات</div>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>المرحلة / الصف / الشعبة</th>
                <th>هاتف الطالب</th>
                <th>ولي الأمر</th>
                <th>هاتف ولي الأمر</th>
                <th>علامة النقل بالملف</th>
                <th>رقم الفاتورة</th>
                <th>رسوم المواصلات المفوترة ({{ $currencySymbol }})</th>
                <th>السبب / الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['grade_label'] ?: '—' }}</td>
                    <td dir="ltr">{{ $row['student_phone'] ?: '—' }}</td>
                    <td>{{ $row['parent_name'] ?: '—' }}</td>
                    <td dir="ltr">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="{{ $row['has_transport_flag'] ? 'flag-yes' : 'flag-no' }}">{{ $row['has_transport_flag'] ? 'نعم' : 'لا' }}</td>
                    <td>{{ $row['invoice_numbers'] ?: '—' }}</td>
                    <td>{{ number_format((float) $row['billed_fee'], 2) }}</td>
                    <td>{{ $row['status_reason'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center; padding:14px;">لا يوجد طلاب غير موزعين وعليهم رسوم مواصلات</td></tr>
            @endforelse
            @if($rows->count() > 0)
                <tr class="subtotal">
                    <td colspan="8" style="text-align:left;">الإجمالي ({{ $rows->count() }} طالب):</td>
                    <td colspan="2">{{ number_format((float) $totalBilled, 2) }} {{ $currencySymbol }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <div class="footer">
        إجمالي الطلاب غير الموزعين: <strong>{{ $rows->count() }}</strong> |
        إجمالي رسوم المواصلات المفوترة: <strong>{{ number_format((float) $totalBilled, 2) }} {{ $currencySymbol }}</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
