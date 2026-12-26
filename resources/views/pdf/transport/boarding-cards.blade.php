@php
    use App\Support\TransportPdfPresenter as T;

    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $schoolName = $design['school_name'] ?? 'مدارس القيم الأهلية';
    $branchName = $design['branch_name'] ?? '';
    $logoSrc = T::resolveLogoSrc($design);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطاقات صعود الطلاب</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Tajawal', 'Segoe UI', 'Tahoma', sans-serif;
            direction: rtl;
            color: #0f1419;
            font-size: 9.5px;
            line-height: 1.4;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        .group-header {
            background-color: #eef5e8;
            border: 1px solid #c9dbb9;
            border-right: 4px solid #1e3a0e;
            color: #1e3a0e;
            padding: 5px 10px;
            font-weight: bold;
            font-size: 11px;
            margin-bottom: 8px;
        }
        .page-break { page-break-before: always; }
        table.cards-grid {
            width: 100%;
            border-collapse: collapse;
        }
        table.cards-grid > tbody > tr > td.card-slot {
            width: 48.8%;
            vertical-align: top;
            padding-bottom: 10px;
        }
        table.cards-grid > tbody > tr > td.card-gap {
            width: 2.4%;
            padding: 0;
        }
        .card-box {
            border: 1.5px solid #1e3a0e;
            border-top: 4px solid #558a2a;
            background-color: #ffffff;
        }
        table.card-head {
            width: 100%;
            border-collapse: collapse;
            background-color: #1e3a0e;
            border-bottom: 2px solid #558a2a;
        }
        table.card-head td {
            padding: 5px 7px;
            vertical-align: middle;
            color: #ffffff;
        }
        .card-head-school {
            font-size: 8px;
            color: #dcefd1;
            line-height: 1.25;
        }
        .card-head-title {
            font-size: 10.2px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.3;
        }
        .card-logo-wrap {
            background-color: #ffffff;
            padding: 2px;
            text-align: center;
            border: 1px solid #c9dbb9;
        }
        .card-body {
            padding: 7px 8px 8px 8px;
        }
        table.card-info {
            width: 100%;
            border-collapse: collapse;
        }
        table.card-info td {
            padding: 3px 5px;
            border-bottom: 1px solid #e4eedc;
            font-size: 8.8px;
            vertical-align: middle;
        }
        table.card-info td.lbl {
            width: 32%;
            color: #325518;
            font-weight: bold;
            background-color: #f7faf4;
            border-left: 1px solid #e4eedc;
        }
        table.card-info td.val {
            width: 68%;
            color: #0f1419;
        }
        .card-student-name {
            font-size: 10.5px;
            font-weight: bold;
            color: #1e3a0e;
            background-color: #f0f7eb;
            border: 1px solid #b9dfa3;
            padding: 4px 7px;
            margin-bottom: 5px;
            text-align: center;
        }
        .dir-badge {
            padding: 1px 5px;
            font-size: 7.5px;
            font-weight: bold;
            background-color: #eef5e8;
            color: #1e3a0e;
            border: 1px solid #c9dbb9;
        }
        .phones-bar {
            margin-top: 5px;
            font-size: 7.8px;
            color: #495057;
            text-align: center;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 2.5px 5px;
        }
        .code-box {
            margin-top: 6px;
            padding: 4px 6px;
            text-align: center;
            background-color: #f7faf4;
            border: 1px dashed #558a2a;
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 9.8px;
            font-weight: bold;
            color: #1e3a0e;
            direction: ltr;
            letter-spacing: 0.6px;
        }
        .cut-hint {
            font-size: 7px;
            color: #6c757d;
            text-align: left;
            margin-top: 2px;
        }
        .num { direction: ltr; white-space: nowrap; }
    </style>
</head>
<body>
    @php
        $renderGrid = function ($items) use ($schoolName, $branchName, $logoSrc) {
            $chunks = $items->chunk(2);
            $html = '<table class="cards-grid"><tbody>';
            foreach ($chunks as $pair) {
                $html .= '<tr>';
                foreach ($pair->values() as $idx => $sub) {
                    if ($idx === 1) {
                        $html .= '<td class="card-gap"></td>';
                    }
                    $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                    $gradeLabel = trim(implode(' — ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                    $veh = $sub->route?->vehicle;
                    $busText = ($veh?->bus_number ?? '—')
                        . ($veh?->school_bus_number ? ' (مدرسي: ' . $veh->school_bus_number . ')' : '')
                        . ($veh?->plate_number ? ' — ' . $veh->plate_number : '');
                    $driverPhone = $sub->route?->driver?->emergency_phone ?: ($sub->route?->driver?->employee?->user?->phone ?? '');
                    $attPhone = $sub->route?->attendant?->emergency_phone ?: ($sub->route?->attendant?->employee?->user?->phone ?? '');
                    $pTime = $sub->pickupStop?->morning_time ? ' (' . substr($sub->pickupStop->morning_time, 0, 5) . ')' : '';
                    $dTime = $sub->dropoffStop?->evening_time ? ' (' . substr($sub->dropoffStop->evening_time, 0, 5) . ')' : '';
                    $dirLabel = T::directionLabel($sub->direction);

                    $html .= '<td class="card-slot"><div class="card-box">';
                    $html .= '<table class="card-head"><tr>';
                    if ($logoSrc) {
                        $html .= '<td style="width: 34px; text-align: center;"><div class="card-logo-wrap"><img src="' . e($logoSrc) . '" height="24" style="height: 24px; width: auto;"></div></td>';
                    }
                    $html .= '<td><div class="card-head-school">' . e($schoolName . ($branchName ? ' — ' . $branchName : '')) . '</div>';
                    $html .= '<div class="card-head-title">بطاقة صعود الحافلة المدرسية</div></td>';
                    $html .= '<td style="width: 58px; text-align: left; font-size: 8px; color: #dcefd1;">' . ($sub->seat_number ? 'مقعد<br><strong style="font-size:11px; color:#fff;">' . e($sub->seat_number) . '</strong>' : 'نشط') . '</td>';
                    $html .= '</tr></table>';

                    $html .= '<div class="card-body">';
                    $html .= '<div class="card-student-name">' . e($sub->student?->user?->name ?? '#' . $sub->student_id) . '</div>';
                    $html .= '<table class="card-info">';
                    $html .= '<tr><td class="lbl">الصف / الشعبة</td><td class="val">' . e($gradeLabel) . '</td></tr>';
                    $html .= '<tr><td class="lbl">المسار / الاتجاه</td><td class="val"><strong>' . e($sub->route?->name ?? '—') . '</strong> &nbsp;<span class="dir-badge">' . e($dirLabel) . '</span></td></tr>';
                    $html .= '<tr><td class="lbl">الحافلة</td><td class="val">' . e($busText) . '</td></tr>';
                    $html .= '<tr><td class="lbl">محطة الصعود</td><td class="val">' . e($sub->pickupStop?->name ?? '—') . ($pTime ? ' <span class="num" style="color:#495057;">' . e($pTime) . '</span>' : '') . '</td></tr>';
                    $html .= '<tr><td class="lbl">محطة النزول</td><td class="val">' . e($sub->dropoffStop?->name ?? '—') . ($dTime ? ' <span class="num" style="color:#495057;">' . e($dTime) . '</span>' : '') . '</td></tr>';
                    $html .= '</table>';

                    if ($driverPhone || $attPhone) {
                        $parts = [];
                        if ($driverPhone) $parts[] = 'السائق: ' . $driverPhone;
                        if ($attPhone) $parts[] = 'المشرف: ' . $attPhone;
                        $html .= '<div class="phones-bar">' . e(implode('  |  ', $parts)) . '</div>';
                    }

                    $html .= '<div class="code-box">TRANSPORT:STU:' . (int) $sub->student_id . '</div>';
                    $html .= '</div></div></td>';
                }
                if ($pair->count() === 1) {
                    $html .= '<td class="card-gap"></td><td class="card-slot"></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            return $html;
        };
    @endphp

    @if(!empty($groupByGrade))
        @forelse($grouped as $groupLabel => $items)
            <div class="{{ !$loop->first ? 'page-break' : '' }}">
                <div class="group-header">{{ $groupLabel }} &nbsp;—&nbsp; ({{ $items->count() }} بطاقة)</div>
                {!! $renderGrid($items) !!}
            </div>
        @empty
            <div style="text-align: center; padding: 30px; color: #6c757d;">لا توجد اشتراكات نشطة لطباعة بطاقاتها</div>
        @endforelse
    @else
        @if($subscriptions->count() > 0)
            {!! $renderGrid($subscriptions) !!}
        @else
            <div style="text-align: center; padding: 30px; color: #6c757d;">لا توجد اشتراكات نشطة لطباعة بطاقاتها</div>
        @endif
    @endif
</body>
</html>
