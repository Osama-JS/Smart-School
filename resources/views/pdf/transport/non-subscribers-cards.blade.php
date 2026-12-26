@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $schoolName = $design['school_name'] ?? 'مدارس القيم الأهلية';
    $branchName = $design['branch_name'] ?? '';
    $logoSrc = \App\Support\TransportPdfPresenter::resolveLogoSrc($design);
    $chunks = $students->chunk(2);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطائق غير المشتركين في المواصلات</title>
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
            border: 1.5px solid #343a40;
            border-top: 4px solid #b45309;
            background-color: #ffffff;
        }
        table.card-head {
            width: 100%;
            border-collapse: collapse;
            background-color: #343a40;
            border-bottom: 2px solid #b45309;
        }
        table.card-head td {
            padding: 5px 7px;
            vertical-align: middle;
            color: #ffffff;
        }
        .card-head-school {
            font-size: 8px;
            color: #dee2e6;
            line-height: 1.25;
        }
        .card-head-title {
            font-size: 10px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.3;
        }
        .card-logo-wrap {
            background-color: #ffffff;
            padding: 2px;
            text-align: center;
            border: 1px solid #ced4da;
        }
        .card-body {
            padding: 7px 8px 8px 8px;
        }
        .status-strip {
            text-align: center;
            margin-bottom: 5px;
        }
        .amber-badge {
            padding: 2px 9px;
            background-color: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
            font-size: 8.5px;
            font-weight: bold;
        }
        .card-student-name {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f1419;
            background-color: #f8f9fa;
            border: 1px solid #ced4da;
            padding: 4px 7px;
            margin-bottom: 5px;
            text-align: center;
        }
        table.card-info {
            width: 100%;
            border-collapse: collapse;
        }
        table.card-info td {
            padding: 3.5px 5px;
            border-bottom: 1px solid #e9ecef;
            font-size: 8.8px;
            vertical-align: middle;
        }
        table.card-info td.lbl {
            width: 34%;
            color: #343a40;
            font-weight: bold;
            background-color: #f8f9fa;
            border-left: 1px solid #e9ecef;
        }
        table.card-info td.val {
            width: 66%;
            color: #0f1419;
        }
        .code-box {
            margin-top: 6px;
            padding: 4px 6px;
            text-align: center;
            background-color: #f8f9fa;
            border: 1px dashed #6c757d;
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 9.8px;
            font-weight: bold;
            color: #343a40;
            direction: ltr;
            letter-spacing: 0.6px;
        }
        .num { direction: ltr; white-space: nowrap; }
    </style>
</head>
<body>
    @if($students->count() > 0)
        <table class="cards-grid">
            <tbody>
                @foreach($chunks as $pair)
                    <tr>
                        @foreach($pair->values() as $idx => $stu)
                            @if($idx === 1)
                                <td class="card-gap"></td>
                            @endif
                            @php
                                $div = $stu->currentEnrollment?->division;
                                $gradeLabel = trim(implode(' — ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                                $parent = $stu->parents?->first();
                            @endphp
                            <td class="card-slot">
                                <div class="card-box">
                                    <table class="card-head">
                                        <tr>
                                            @if($logoSrc)
                                                <td style="width: 34px; text-align: center;">
                                                    <div class="card-logo-wrap">
                                                        <img src="{{ $logoSrc }}" alt="شعار" height="24" style="height: 24px; width: auto;">
                                                    </div>
                                                </td>
                                            @endif
                                            <td>
                                                <div class="card-head-school">{{ $schoolName }}@if($branchName) — {{ $branchName }}@endif</div>
                                                <div class="card-head-title">بطاقة انصراف — غير مشترك بالمواصلات</div>
                                            </td>
                                        </tr>
                                    </table>
                                    <div class="card-body">
                                        <div class="status-strip">
                                            <span class="amber-badge">انصراف مع ولي الأمر</span>
                                        </div>
                                        <div class="card-student-name">{{ $stu->user?->name ?? '#' . $stu->id }}</div>
                                        <table class="card-info">
                                            <tr>
                                                <td class="lbl">الصف / الشعبة</td>
                                                <td class="val">{{ $gradeLabel }}</td>
                                            </tr>
                                            <tr>
                                                <td class="lbl">ولي الأمر</td>
                                                <td class="val">{{ $parent?->name ?? '—' }}</td>
                                            </tr>
                                            <tr>
                                                <td class="lbl">هاتف ولي الأمر</td>
                                                <td class="val num" style="text-align: right;">{{ $parent?->phone ?? '—' }}</td>
                                            </tr>
                                        </table>
                                        <div class="code-box">STU:{{ $stu->id }}</div>
                                    </div>
                                </div>
                            </td>
                        @endforeach
                        @if($pair->count() === 1)
                            <td class="card-gap"></td>
                            <td class="card-slot"></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div style="text-align: center; padding: 30px; color: #6c757d;">لا يوجد طلاب غير مشتركين مطابقون للتصفية</div>
    @endif
</body>
</html>
