<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الطلاب المكفولين - {{ $sponsor->name }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .totals td { background: #f8fafc; font-weight: bold; border-top: 2px solid #94a3b8; }
        .num { text-align: left; direction: ltr; }
        .sigs { width: 100%; border-collapse: collapse; margin-top: 22px; }
        .sigs td { width: 33.3%; text-align: center; padding-top: 28px; font-size: 10px; color: #334155; }
        .sig-line { border-top: 1px dashed #94a3b8; width: 70%; margin: 0 auto 4px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $activeRows = $sponsorships->where('status', '!=', 'cancelled');
        $totalSponsored = (float) $activeRows->sum('sponsored_amount');
        $totalPaid = (float) $activeRows->sum('paid_amount');
        $totalRemaining = (float) $activeRows->sum('remaining_amount');
        $statusLabels = ['active' => 'نشطة', 'suspended' => 'معلقة', 'completed' => 'مسددة', 'cancelled' => 'ملغاة'];
    @endphp

    <div class="title">كشف الطلاب المكفولين — {{ $sponsor->name }} ({{ $design['branch_name'] ?? '' }})</div>

    <table class="meta">
        <tr>
            <td><strong>الجهة المانحة:</strong> {{ $sponsor->name }} @if($sponsor->code) ({{ $sponsor->code }}) @endif</td>
            <td><strong>السنة الدراسية:</strong> {{ $academicYear?->name ?? 'جميع السنوات' }}</td>
            <td><strong>عدد الطلاب (غير الملغاة):</strong> {{ $activeRows->pluck('student_id')->unique()->count() }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d') }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 22%;">اسم الطالب</th>
                <th style="width: 14%;">الصف / الشعبة</th>
                <th style="width: 12%;">رقم الفاتورة</th>
                <th style="width: 11%;">التغطية</th>
                <th style="width: 10%;">المبلغ المكفول</th>
                <th style="width: 10%;">المدفوع</th>
                <th style="width: 10%;">المتبقي</th>
                <th style="width: 7%;">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sponsorships as $idx => $row)
                @php
                    $grade = $row->student?->currentEnrollment?->division?->grade?->name;
                    $division = $row->student?->currentEnrollment?->division?->name;
                    $gradeLabel = trim(($grade ?? '') . ($division ? ' - ' . $division : '')) ?: '—';
                @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $row->student?->user?->name ?? '—' }}</td>
                    <td>{{ $gradeLabel }}</td>
                    <td>{{ $row->invoice?->invoice_number ?? '—' }}</td>
                    <td>{{ $row->coverage_type === 'percentage' ? $row->coverage_value . '%' : number_format((float)$row->coverage_value, 2) . ' ' . $sym }}</td>
                    <td class="num">{{ number_format((float)$row->sponsored_amount, 2) }}</td>
                    <td class="num">{{ number_format((float)$row->paid_amount, 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row->remaining_amount, 2) }}</strong></td>
                    <td>{{ $statusLabels[$row->status] ?? $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center; padding: 14px;">لا توجد كفالات طلاب مسجلة لهذه الجهة</td></tr>
            @endforelse
            @if($sponsorships->isNotEmpty())
                <tr class="totals">
                    <td colspan="5">الإجمالي (باستثناء الكفالات الملغاة)</td>
                    <td class="num">{{ number_format($totalSponsored, 2) }} {{ $sym }}</td>
                    <td class="num">{{ number_format($totalPaid, 2) }} {{ $sym }}</td>
                    <td class="num">{{ number_format($totalRemaining, 2) }} {{ $sym }}</td>
                    <td>—</td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="sigs">
        <tr>
            <td><div class="sig-line"></div>إعداد المحاسب</td>
            <td><div class="sig-line"></div>مراجعة المدير المالي</td>
            <td><div class="sig-line"></div>اعتماد إدارة المدرسة / الختم</td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
