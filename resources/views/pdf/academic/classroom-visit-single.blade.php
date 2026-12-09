<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>استمارة زيارة صفية #{{ $visit->id }}</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #ffffff;
            color: #1e293b;
            margin: 0;
            padding: 16px 22px;
            direction: rtl;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .top-bar {
            height: 5px;
            background: {{ $brandColor }};
            border-radius: 4px;
            margin-bottom: 14px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid {{ $brandColor }};
            padding-bottom: 14px;
            margin-bottom: 18px;
        }
        .header-right { width: 38%; }
        .header-center { width: 24%; text-align: center; }
        .header-left { width: 38%; text-align: left; font-size: 11px; color: #475569; line-height: 1.8; }
        .school-name { font-size: 18px; font-weight: 800; color: #0f172a; margin: 0 0 4px 0; }
        .dept-sub { font-size: 11px; font-weight: 600; color: #64748b; margin: 0 0 10px 0; }
        .report-title {
            display: inline-block;
            border-right: 4px solid {{ $brandColor }};
            padding-right: 10px;
            font-size: 16px;
            font-weight: 800;
            color: {{ $brandColor }};
            margin: 0;
        }
        .logo { max-width: 72px; max-height: 72px; object-fit: contain; }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 16px;
        }
        .meta-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 12px;
        }
        .meta-card.peer {
            background: #ecfdf5;
            border-color: #a7f3d0;
        }
        .meta-label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
            margin-bottom: 4px;
        }
        .meta-value {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
        }
        .section {
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .section-title {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 6px 0;
            padding-right: 8px;
            border-right: 3px solid {{ $brandColor }};
        }
        .section-body {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            min-height: 64px;
            font-size: 12px;
            line-height: 1.7;
            color: #334155;
        }
        .signatures {
            display: grid;
            grid-template-columns: repeat({{ $visit->visit_type === 'تبادلية' ? 3 : 2 }}, 1fr);
            gap: 14px;
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            page-break-inside: avoid;
        }
        .sig-box {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
            background: #ffffff;
        }
        .sig-box.peer {
            border-color: #a7f3d0;
            background: #f0fdf4;
        }
        .sig-title {
            font-size: 11px;
            font-weight: 800;
            color: #334155;
            margin-bottom: 4px;
        }
        .sig-name {
            font-size: 10px;
            color: #64748b;
            margin-bottom: 8px;
        }
        .sig-img-wrap {
            height: 78px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            background: #f8fafc;
            overflow: hidden;
        }
        .sig-img-wrap img {
            max-height: 72px;
            max-width: 100%;
            object-fit: contain;
        }
        .sig-empty {
            font-size: 10px;
            color: #94a3b8;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <div class="top-bar"></div>

    <div class="header">
        <div class="header-right">
            <h2 class="school-name">{{ $schoolName }}</h2>
            <p class="dept-sub">النظام الأكاديمي — استمارة توثيق زيارة صفية</p>
            <h1 class="report-title">استمارة زيارة صفية ({{ $visit->visit_type ?? '—' }})</h1>
        </div>
        <div class="header-center">
            @if($logoDataUri)
                <img src="{{ $logoDataUri }}" alt="شعار المدرسة" class="logo" />
            @endif
        </div>
        <div class="header-left">
            <div><strong>رقم الاستمارة:</strong> #{{ $visit->id }}</div>
            <div><strong>تاريخ الطباعة:</strong> {{ $printedAt }}</div>
            @if($visit->academicYear)
                <div><strong>العام الدراسي:</strong> {{ $visit->academicYear->name }}</div>
            @endif
        </div>
    </div>

    <div class="meta-grid">
        <div class="meta-card">
            <span class="meta-label">اليوم والتاريخ</span>
            <span class="meta-value">
                @if($visit->visit_date)
                    {{ \Carbon\Carbon::parse($visit->visit_date)->locale('ar')->dayName }} — {{ \Carbon\Carbon::parse($visit->visit_date)->format('Y-m-d') }}
                @else
                    —
                @endif
            </span>
        </div>
        <div class="meta-card">
            <span class="meta-label">الصف والشعبة</span>
            <span class="meta-value">{{ $visit->grade?->name ?? '—' }} — {{ $visit->division?->name ?? '—' }}</span>
        </div>
        <div class="meta-card">
            <span class="meta-label">حالة الاعتماد والتقييم</span>
            <span class="meta-value">
                {{ $visit->is_approved ? "معتمدة ({$visit->score}%)" : 'قيد المراجعة' }}
            </span>
        </div>
        <div class="meta-card">
            <span class="meta-label">المعلم المستضاف</span>
            <span class="meta-value">{{ $visit->teacher?->name ?? '—' }}</span>
        </div>
        @if($visit->visit_type === 'تبادلية')
            <div class="meta-card peer">
                <span class="meta-label">المعلم الزائر</span>
                <span class="meta-value">{{ $visit->visitingTeacher?->name ?? '—' }}</span>
            </div>
        @endif
        <div class="meta-card">
            <span class="meta-label">الموجه التربوي</span>
            <span class="meta-value">{{ $visit->supervisor?->name ?? '—' }}</span>
        </div>
    </div>

    <div class="section">
        <h3 class="section-title">النقاط التي تم مناقشتها مع المعلم</h3>
        <div class="section-body">
            {!! $visit->discussed_points ?: '<span style="color:#94a3b8;">لا يوجد</span>' !!}
        </div>
    </div>

    <div class="section">
        <h3 class="section-title">الملاحظات والتوصيات</h3>
        <div class="section-body">
            {!! $visit->notes ?: '<span style="color:#94a3b8;">لا يوجد</span>' !!}
        </div>
    </div>

    <div class="signatures">
        <div class="sig-box">
            <div class="sig-title">توقيع الموجه</div>
            <div class="sig-name">{{ $visit->supervisor?->name ?? '—' }}</div>
            <div class="sig-img-wrap">
                @if($supervisorSig)
                    <img src="{{ $supervisorSig }}" alt="توقيع الموجه" />
                @else
                    <span class="sig-empty">لا يوجد توقيع</span>
                @endif
            </div>
        </div>

        <div class="sig-box">
            <div class="sig-title">توقيع المعلم المستضاف</div>
            <div class="sig-name">{{ $visit->teacher?->name ?? '—' }}</div>
            <div class="sig-img-wrap">
                @if($teacherSig)
                    <img src="{{ $teacherSig }}" alt="توقيع المعلم المستضاف" />
                @else
                    <span class="sig-empty">بانتظار التوقيع</span>
                @endif
            </div>
        </div>

        @if($visit->visit_type === 'تبادلية')
            <div class="sig-box peer">
                <div class="sig-title">توقيع المعلم الزائر</div>
                <div class="sig-name">{{ $visit->visitingTeacher?->name ?? '—' }}</div>
                <div class="sig-img-wrap">
                    @if($visitingTeacherSig)
                        <img src="{{ $visitingTeacherSig }}" alt="توقيع المعلم الزائر" />
                    @else
                        <span class="sig-empty">بانتظار التوقيع</span>
                    @endif
                </div>
            </div>
        @endif
    </div>
</body>
</html>
