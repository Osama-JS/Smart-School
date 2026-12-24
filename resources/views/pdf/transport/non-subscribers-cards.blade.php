<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطائق غير المشتركين في المواصلات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 10px; }
        .grid { width: 100%; border-collapse: separate; border-spacing: 8px; }
        .card { width: 50%; border: 1.5px solid #334155; border-radius: 6px; padding: 9px; vertical-align: top; background: #fff; }
        .card-header { background: #334155; color: #fff; padding: 5px 8px; border-radius: 4px; font-weight: bold; font-size: 11px; margin-bottom: 7px; text-align: center; }
        .badge { display: inline-block; padding: 2px 6px; background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; border-radius: 3px; font-size: 9px; font-weight: bold; margin-bottom: 5px; }
        .row { margin-bottom: 3.5px; font-size: 9.5px; }
        .code { margin-top: 7px; padding: 4px; text-align: center; background: #f8fafc; border: 1px dashed #64748b; border-radius: 4px; font-family: monospace; font-size: 10px; font-weight: bold; direction: ltr; color: #334155; }
    </style>
</head>
<body>
    @php $chunks = $students->chunk(2); @endphp
    <table class="grid">
        @forelse($chunks as $pair)
            <tr>
                @foreach($pair as $stu)
                    @php
                        $div = $stu->currentEnrollment?->division;
                        $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                        $parent = $stu->parents?->first();
                    @endphp
                    <td class="card">
                        <div class="card-header">بطاقة انصراف — غير مشترك في المواصلات</div>
                        <div style="text-align:center;"><span class="badge">انصراف مع ولي الأمر</span></div>
                        <div class="row"><strong>الطالب:</strong> {{ $stu->user?->name ?? '#' . $stu->id }}</div>
                        <div class="row"><strong>المرحلة / الصف / الشعبة:</strong> {{ $gradeLabel }}</div>
                        <div class="row"><strong>ولي الأمر:</strong> {{ $parent?->name ?? '—' }}</div>
                        <div class="row"><strong>هاتف ولي الأمر:</strong> <span dir="ltr">{{ $parent?->phone ?? '—' }}</span></div>
                        <div class="code">STU:{{ $stu->id }}</div>
                    </td>
                @endforeach
                @if($pair->count() === 1)
                    <td style="width:50%;"></td>
                @endif
            </tr>
        @empty
            <tr><td style="text-align:center; padding:24px; color:#64748b;">لا يوجد طلاب غير مشتركين مطابقون للتصفية</td></tr>
        @endforelse
    </table>
</body>
</html>
