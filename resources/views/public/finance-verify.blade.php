<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التحقق الرسمي من {{ $docTitle }} - {{ $docNumber }}</title>
    <style>
        body { font-family: 'Tajawal', 'Segoe UI', Tahoma, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px; direction: rtl; }
        .card { max-width: 560px; margin: 32px auto; background: #fff; border-radius: 20px; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); overflow: hidden; border: 1px solid #e2e8f0; }
        .banner { padding: 22px; text-align: center; color: #fff; background: {{ $isValid ? '#059669' : '#dc2626' }}; }
        .banner h1 { margin: 0 0 6px; font-size: 20px; }
        .banner p { margin: 0; font-size: 13px; opacity: .92; }
        .content { padding: 22px; }
        .row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 14px; }
        .row:last-child { border-bottom: none; }
        .label { color: #64748b; font-weight: 600; }
        .val { font-weight: 700; color: #0f172a; }
        .amount { text-align: center; background: #f8fafc; border-radius: 14px; padding: 14px; margin-bottom: 16px; border: 1px dashed #cbd5e1; }
        .amount strong { font-size: 22px; color: {{ $isValid ? '#047857' : '#b91c1c' }}; }
        .footer { background: #f8fafc; padding: 12px 20px; text-align: center; font-size: 11px; color: #64748b; }
    </style>
</head>
<body>
    <div class="card">
        <div class="banner">
            <h1>{{ $isValid ? 'وثيقة مالية موثّقة وصحيحة' : 'تنبيه: وثيقة ملغاة' }}</h1>
            <p>{{ $docTitle }} — رقم {{ $docNumber }}</p>
        </div>
        <div class="content">
            <div class="amount">
                <div style="font-size:12px;color:#64748b;margin-bottom:4px;">المبلغ</div>
                <strong>{{ number_format((float) $amount, 2) }} {{ $currency }}</strong>
            </div>
            <div class="row"><span class="label">اسم الطالب</span><span class="val">{{ $studentName }}</span></div>
            <div class="row"><span class="label">الفرع</span><span class="val">{{ $branchName }}</span></div>
            <div class="row"><span class="label">التاريخ</span><span class="val">{{ $date ?? '—' }}</span></div>
            @if(($docType ?? '') === 'invoice')
                <div class="row"><span class="label">السنة الدراسية</span><span class="val">{{ $academicYear }}</span></div>
            @endif
            <div class="row"><span class="label">{{ $extraLabel }}</span><span class="val">{{ $extraValue }}</span></div>
            <div class="row"><span class="label">الحالة</span><span class="val">{{ $status }}</span></div>
        </div>
        <div class="footer">مدارس القيم الأهلية — نظام التحقق الإلكتروني من المستندات المالية</div>
    </div>
</body>
</html>
