<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطاقات صعود الطلاب</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 10px; }
        .group-header { background: #f1f5f9; border: 1.5px solid #1e3a0e; color: #1e3a0e; padding: 6px 10px; border-radius: 5px; font-weight: bold; font-size: 12px; margin: 6px 6px 2px; }
        .page-break { page-break-before: always; }
        .grid { width: 100%; border-collapse: separate; border-spacing: 8px; }
        .card { width: 50%; border: 1.5px solid #1e3a0e; border-radius: 6px; padding: 9px; vertical-align: top; background: #fff; }
        .card-header { background: #1e3a0e; color: #fff; padding: 5px 8px; border-radius: 4px; font-weight: bold; font-size: 11px; margin-bottom: 7px; text-align: center; }
        .row { margin-bottom: 3.5px; font-size: 9.5px; }
        .muted { color: #64748b; font-size: 8.5px; }
        .code { margin-top: 7px; padding: 4px; text-align: center; background: #f1f5f9; border: 1px dashed #64748b; border-radius: 4px; font-family: monospace; font-size: 10.5px; font-weight: bold; direction: ltr; }
    </style>
</head>
<body>
    @php
        $dirLabels = ['round_trip' => 'ذهاب وعودة', 'pickup_only' => 'ذهاب فقط', 'dropoff_only' => 'عودة فقط'];
        $renderGrid = function ($items) use ($dirLabels) {
            $chunks = $items->chunk(2);
            $html = '<table class="grid">';
            foreach ($chunks as $pair) {
                $html .= '<tr>';
                foreach ($pair as $sub) {
                    $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                    $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                    $veh = $sub->route?->vehicle;
                    $busText = ($veh?->bus_number ?? '—') . ($veh?->school_bus_number ? ' (مدرسي: ' . $veh->school_bus_number . ')' : '') . ($veh?->plate_number ? ' — ' . $veh->plate_number : '');
                    $driverPhone = $sub->route?->driver?->emergency_phone ?: ($sub->route?->driver?->employee?->user?->phone ?? '');
                    $attPhone = $sub->route?->attendant?->emergency_phone ?: ($sub->route?->attendant?->employee?->user?->phone ?? '');
                    $pTime = $sub->pickupStop?->morning_time ? ' (' . substr($sub->pickupStop->morning_time, 0, 5) . ')' : '';
                    $dTime = $sub->dropoffStop?->evening_time ? ' (' . substr($sub->dropoffStop->evening_time, 0, 5) . ')' : '';
                    $html .= '<td class="card">';
                    $html .= '<div class="card-header">بطاقة مشترك في المواصلات المدرسية</div>';
                    $html .= '<div class="row"><strong>الطالب:</strong> ' . e($sub->student?->user?->name ?? '#' . $sub->student_id) . '</div>';
                    $html .= '<div class="row"><strong>الصف:</strong> ' . e($gradeLabel) . '</div>';
                    $html .= '<div class="row"><strong>المسار:</strong> ' . e($sub->route?->name ?? '—') . ' — <span class="muted">' . e($dirLabels[$sub->direction] ?? $sub->direction) . '</span></div>';
                    $html .= '<div class="row"><strong>الحافلة:</strong> ' . e($busText) . '</div>';
                    $html .= '<div class="row"><strong>محطة الصعود:</strong> ' . e($sub->pickupStop?->name ?? '—') . e($pTime) . '</div>';
                    $html .= '<div class="row"><strong>محطة النزول:</strong> ' . e($sub->dropoffStop?->name ?? '—') . e($dTime) . '</div>';
                    if ($sub->seat_number) {
                        $html .= '<div class="row"><strong>رقم المقعد:</strong> ' . e($sub->seat_number) . '</div>';
                    }
                    if ($driverPhone || $attPhone) {
                        $phones = trim(($driverPhone ? 'السائق: ' . $driverPhone : '') . ($driverPhone && $attPhone ? ' | ' : '') . ($attPhone ? 'المشرف: ' . $attPhone : ''));
                        $html .= '<div class="row muted">' . e($phones) . '</div>';
                    }
                    $html .= '<div class="code">TRANSPORT:STU:' . (int) $sub->student_id . '</div>';
                    $html .= '</td>';
                }
                if ($pair->count() === 1) {
                    $html .= '<td style="width:50%;"></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
            return $html;
        };
    @endphp

    @if(!empty($groupByGrade))
        @forelse($grouped as $groupLabel => $items)
            <div class="{{ !$loop->first ? 'page-break' : '' }}">
                <div class="group-header">{{ $groupLabel }} — ({{ $items->count() }} بطاقة)</div>
                {!! $renderGrid($items) !!}
            </div>
        @empty
            <div style="text-align:center; padding:30px; color:#64748b;">لا توجد اشتراكات نشطة لطباعة بطاقاتها</div>
        @endforelse
    @else
        @if($subscriptions->count() > 0)
            {!! $renderGrid($subscriptions) !!}
        @else
            <div style="text-align:center; padding:30px; color:#64748b;">لا توجد اشتراكات نشطة لطباعة بطاقاتها</div>
        @endif
    @endif
</body>
</html>
