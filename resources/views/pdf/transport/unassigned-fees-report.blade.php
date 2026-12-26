@extends('pdf.transport.layouts.report')

@section('title', 'كشف الطلاب غير الموزعين وعليهم رسوم مواصلات')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;
        $flaggedCount = $rows->where('has_transport_flag', true)->count();
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'compact' => true,
        'brandColor' => '#cc2b2b',
        'title' => 'كشف الطلاب غير الموزعين وعليهم رسوم مواصلات',
        'subtitle' => 'تقرير رقابي لمطابقة الفواتير المالية مع التسكين الفعلي على مسارات الحافلات',
        'filtersSummary' => array_filter([
            'عدد الحالات: ' . $rows->count(),
            'العملة: ' . ($currencySymbol ?? 'ريال'),
        ]),
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'الطلاب غير الموزعين', 'value' => $rows->count(), 'sub' => 'بحاجة إلى تسكين أو مراجعة', 'tone' => $rows->count() > 0 ? 'rose' : 'emerald', 'is_num' => true],
            ['label' => 'لديهم علامة نقل بالملف', 'value' => $flaggedCount, 'sub' => 'مفعّل بملف الطالب', 'tone' => $flaggedCount > 0 ? 'amber' : 'slate', 'is_num' => true],
            ['label' => 'إجمالي الرسوم المفوترة', 'value' => T::money($totalBilled ?? 0, $currencySymbol ?? 'ريال'), 'sub' => 'غير موزعة على مسار', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="trp-table compact">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 15%;">الطالب</th>
                <th style="width: 14%;">المرحلة / الصف / الشعبة</th>
                <th style="width: 9%;" class="text-center">هاتف الطالب</th>
                <th style="width: 13%;">ولي الأمر</th>
                <th style="width: 9%;" class="text-center">هاتف ولي الأمر</th>
                <th style="width: 6%;" class="text-center">علامة النقل</th>
                <th style="width: 10%;" class="text-center">رقم الفاتورة</th>
                <th style="width: 9%;" class="text-left">الرسوم ({{ $currencySymbol ?? 'ريال' }})</th>
                <th style="width: 12%;">السبب / الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_label'] ?: '—' }}</td>
                    <td class="text-center num">{{ $row['student_phone'] ?: '—' }}</td>
                    <td>{{ $row['parent_name'] ?: '—' }}</td>
                    <td class="text-center num">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ $row['has_transport_flag'] ? 'badge-warning' : 'badge-neutral' }}">
                            {{ $row['has_transport_flag'] ? 'نعم' : 'لا' }}
                        </span>
                    </td>
                    <td class="text-center num">{{ $row['invoice_numbers'] ?: '—' }}</td>
                    <td class="text-left num bold">{{ number_format((float) $row['billed_fee'], 2) }}</td>
                    <td>{{ $row['status_reason'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا يوجد طلاب غير موزعين وعليهم رسوم مواصلات</td></tr>
            @endforelse
        </tbody>
        @if($rows->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="8" class="text-left">الإجمالي العام ({{ $rows->count() }} طالب):</td>
                    <td class="text-left num">{{ number_format((float) $totalBilled, 2) }}</td>
                    <td>{{ $currencySymbol ?? 'ريال' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', [
        'design' => $design ?? null,
        'signatures' => [
            ['title' => 'مسؤول النقل والمواصلات', 'name' => '', 'active' => true],
            ['title' => 'المراجعة المالية', 'name' => '', 'active' => true],
            ['title' => 'اعتماد / مدير الفرع', 'name' => $design['sig3_name'] ?? '', 'active' => true, 'is_stamp_box' => true],
        ],
    ])
@endsection
