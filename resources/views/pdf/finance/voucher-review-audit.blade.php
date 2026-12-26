@extends('pdf.finance.layouts.report')

@section('title', 'تقرير فحص وتحرير مراجعة السندات')

@section('content')
    @php
        $reviewLabels = ['unreviewed' => 'غير مراجع', 'reviewed' => 'مراجع', 'flagged' => 'معلّم'];
        $actionLabels = ['reviewed' => 'اعتماد مراجعة', 'flagged' => 'تعليم بملاحظة', 'unreviewed' => 'تحرير مراجعة'];
        $actionBadges = ['reviewed' => 'badge-success', 'flagged' => 'badge-warning', 'unreviewed' => 'badge-neutral'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير تدقيق فحص وتحرير مراجعة السندات',
        'subtitle' => 'سجل عمليات اعتماد وتحرير وتعليم السندات من قبل المراجع المالي',
        'brandColor' => '#325518',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السندات', 'value' => number_format((int) ($summary['total_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'غير مراجعة', 'value' => number_format((int) ($summary['unreviewed_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'بها تنبيهات فحص', 'value' => number_format((int) ($summary['anomalies_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'معلّمة بملاحظة', 'value' => number_format((int) ($summary['flagged_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'مراجَعة ومعتمدة', 'value' => number_format((int) ($summary['reviewed_count'] ?? 0)), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th class="text-center">النوع</th>
                <th class="text-center">الإجراء</th>
                <th class="text-center">الانتقال</th>
                <th>السبب / الملاحظة</th>
                <th>بواسطة</th>
                <th class="text-center">IP</th>
                <th class="text-center">التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="num text-right bold">{{ $log->voucher_number }}</td>
                    <td class="text-center">{{ $log->voucher_type === 'transfer_voucher' ? 'سند تحويل' : 'سند قبض/استرداد' }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $actionBadges[$log->action] ?? 'badge-neutral' }}">
                            {{ $actionLabels[$log->action] ?? 'تحرير مراجعة' }}
                        </span>
                    </td>
                    <td class="text-center">
                        {{ $reviewLabels[$log->old_status] ?? $log->old_status }}
                        &larr;
                        <strong>{{ $reviewLabels[$log->new_status] ?? $log->new_status }}</strong>
                    </td>
                    <td>{{ $log->reason ?? '—' }}</td>
                    <td>{{ $log->performedBy?->name ?? '—' }}</td>
                    <td class="num text-center">{{ $log->ip_address ?? '—' }}</td>
                    <td class="num text-center">{{ $log->created_at?->format('Y-m-d H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد عمليات مراجعة مسجلة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
