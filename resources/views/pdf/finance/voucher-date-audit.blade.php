@extends('pdf.finance.layouts.report')

@section('title', 'تقرير مراقبة وتعديل تواريخ السندات')

@section('content')
    @php $sym = $setting->currency_symbol ?? 'ريال'; @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير مراقبة وتعديل تواريخ السندات',
        'subtitle' => 'سجل التدقيق الكامل للسندات المعدّل تاريخها أو المسجّلة بأثر رجعي / مستقبلي',
        'filtersSummary' => ['تاريخ الإقفال المحاسبي: ' . ($kpis['accounting_lock_date'] ?? 'غير محدد')],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'سندات بأثر رجعي', 'value' => number_format((int) ($kpis['backdated_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'بتاريخ مستقبلي', 'value' => number_format((int) ($kpis['future_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'سندات معدّل تاريخها', 'value' => number_format((int) ($kpis['modified_count'] ?? 0)), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي التعديلات', 'value' => number_format((int) ($kpis['total_changes_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'تاريخ الإقفال المحاسبي', 'value' => $kpis['accounting_lock_date'] ?? 'غير محدد', 'tone' => 'slate', 'is_num' => !empty($kpis['accounting_lock_date'])],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 26px;">#</th>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th class="text-center">التاريخ القديم</th>
                <th class="text-center">التاريخ الجديد</th>
                <th>السبب</th>
                <th>المنفّذ</th>
                <th class="text-center">وقت التعديل</th>
                <th class="text-center">IP</th>
            </tr>
        </thead>
        <tbody>
            @forelse($auditLogs as $idx => $log)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right bold">{{ $log->payment?->receipt_number ?? '—' }}</td>
                    <td class="bold">{{ $log->payment?->student?->user?->name ?? '—' }}</td>
                    <td class="num text-left">{{ number_format((float) ($log->payment?->amount ?? 0), 2) }}</td>
                    <td class="num text-center">{{ $log->old_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="num text-center bold">{{ $log->new_date?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $log->reason }}</td>
                    <td>{{ $log->changedBy?->name ?? '—' }}</td>
                    <td class="num text-center">{{ $log->created_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="num text-center">{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد تعديلات مسجلة على تواريخ السندات في هذه الفترة.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', [
        'design' => $design,
        'signatures' => [
            ['title' => 'المراقب المالي', 'name' => ''],
            ['title' => 'المدير المالي', 'name' => ''],
            ['title' => 'اعتماد الإدارة والختم', 'name' => '', 'is_stamp_box' => true],
        ],
    ])
@endsection
