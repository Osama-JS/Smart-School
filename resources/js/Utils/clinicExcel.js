import ExcelJS from 'exceljs';
import { saveAs } from 'file-saver';

// Unified Alqiam Civil Schools olive palette (matching transportExcel.js / financeExcel.js)
const PALETTE = {
    deepOlive: 'FF1E3A0E',
    olivePrimary: 'FF558A2A',
    oliveDark: 'FF325518',
    oliveSoft: 'FFF0F7EB',
    oliveZebra: 'FFF7FAF4',
    oliveBorder: 'FFC9DBB9',
    crimsonDark: 'FF991B1B',
    crimsonSoft: 'FFFEF2F2',
    crimsonBorder: 'FFFECACA',
    amberDark: 'FF92400E',
    amberSoft: 'FFFFFBEB',
    amberBorder: 'FFFDE68A',
    ink: 'FF0F1419',
    muted: 'FF495057',
    white: 'FFFFFFFF',
};

const FONT_NAME = 'Segoe UI';

export const CLINIC_STATUS_LABELS = {
    returned_to_class: 'عاد للفصل',
    sent_home: 'غادر للمنزل',
    emergency: 'حالة طارئة',
};

function thinBorder(color = PALETTE.oliveBorder) {
    return { style: 'thin', color: { argb: color } };
}

function allBorders(color = PALETTE.oliveBorder) {
    const b = thinBorder(color);
    return { top: b, bottom: b, left: b, right: b };
}

function statusColors(status) {
    if (status === 'emergency') {
        return { bg: PALETTE.crimsonSoft, fg: PALETTE.crimsonDark, border: PALETTE.crimsonBorder };
    }
    if (status === 'sent_home') {
        return { bg: PALETTE.amberSoft, fg: PALETTE.amberDark, border: PALETTE.amberBorder };
    }
    return { bg: PALETTE.oliveSoft, fg: PALETTE.oliveDark, border: PALETTE.oliveBorder };
}

function formatMedicalSummary(record) {
    if (!record) return 'لا يوجد سجل';
    const parts = [];
    if (record.blood_type) parts.push(`فصيلة: ${record.blood_type}`);
    if (record.allergies) parts.push(`حساسية: ${record.allergies}`);
    if (record.chronic_diseases) parts.push(`أمراض: ${record.chronic_diseases}`);
    return parts.length > 0 ? parts.join(' | ') : 'سليم';
}

export async function exportClinicVisitsExcel({ visits = [], filters = {}, title = 'السجل اليومي للعيادة المدرسية' }) {
    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'Smart-School Clinic';
    workbook.created = new Date();

    const sheet = workbook.addWorksheet('زيارات العيادة', {
        views: [{ rightToLeft: true, showGridLines: true }],
        pageSetup: { orientation: 'landscape', paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });

    const columns = [
        { header: 'م', width: 6 },
        { header: 'التاريخ', width: 13 },
        { header: 'الوقت', width: 9 },
        { header: 'اسم الطالب', width: 26 },
        { header: 'الصف / الشعبة', width: 20 },
        { header: 'الملف الطبي', width: 28 },
        { header: 'الأعراض / الشكوى', width: 28 },
        { header: 'الإجراء المتخذ', width: 28 },
        { header: 'الحالة', width: 14 },
        { header: 'الممرض / المسجّل', width: 18 },
    ];
    sheet.columns = columns.map((c) => ({ width: c.width }));
    const colCount = columns.length;

    // 1. Title Banner
    sheet.mergeCells(1, 1, 1, colCount);
    const titleCell = sheet.getCell(1, 1);
    titleCell.value = title;
    titleCell.font = { name: FONT_NAME, size: 15, bold: true, color: { argb: PALETTE.white } };
    titleCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.deepOlive } };
    titleCell.alignment = { horizontal: 'center', vertical: 'middle', readingOrder: 'rtl' };
    sheet.getRow(1).height = 32;

    // 2. Subtitle / Filter Summary
    const filterParts = [];
    if (filters.start_date) filterParts.push(`من: ${filters.start_date}`);
    if (filters.end_date) filterParts.push(`إلى: ${filters.end_date}`);
    if (filters.status) filterParts.push(`التصنيف: ${CLINIC_STATUS_LABELS[filters.status] || filters.status}`);
    filterParts.push(`تاريخ التصدير: ${new Date().toISOString().slice(0, 16).replace('T', ' ')}`);

    sheet.mergeCells(2, 1, 2, colCount);
    const subCell = sheet.getCell(2, 1);
    subCell.value = `إدارة الشؤون الطبية والصحية  •  ${filterParts.join('  •  ')}`;
    subCell.font = { name: FONT_NAME, size: 10, color: { argb: PALETTE.oliveDark } };
    subCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveSoft } };
    subCell.alignment = { horizontal: 'center', vertical: 'middle', readingOrder: 'rtl' };
    sheet.getRow(2).height = 22;

    // 3. KPI Strip (Row 4)
    const total = visits.length;
    const returnedCount = visits.filter((v) => v.status === 'returned_to_class').length;
    const sentHomeCount = visits.filter((v) => v.status === 'sent_home').length;
    const emergencyCount = visits.filter((v) => v.status === 'emergency').length;

    const kpis = [
        { range: [1, 2], label: `إجمالي الزيارات: ${total}`, bg: PALETTE.oliveZebra, fg: PALETTE.ink },
        { range: [3, 5], label: `عاد للفصل: ${returnedCount}`, bg: PALETTE.oliveSoft, fg: PALETTE.oliveDark },
        { range: [6, 8], label: `غادر للمنزل: ${sentHomeCount}`, bg: PALETTE.amberSoft, fg: PALETTE.amberDark },
        { range: [9, 10], label: `حالات طارئة: ${emergencyCount}`, bg: PALETTE.crimsonSoft, fg: PALETTE.crimsonDark },
    ];
    sheet.getRow(3).height = 8;
    sheet.getRow(4).height = 24;
    kpis.forEach((k) => {
        sheet.mergeCells(4, k.range[0], 4, k.range[1]);
        const cell = sheet.getCell(4, k.range[0]);
        cell.value = k.label;
        cell.font = { name: FONT_NAME, size: 10.5, bold: true, color: { argb: k.fg } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: k.bg } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', readingOrder: 'rtl' };
        cell.border = allBorders();
    });
    sheet.getRow(5).height = 8;

    // 4. Table Header (Row 6)
    const headerRow = sheet.getRow(6);
    headerRow.height = 26;
    columns.forEach((col, i) => {
        const cell = headerRow.getCell(i + 1);
        cell.value = col.header;
        cell.font = { name: FONT_NAME, size: 10, bold: true, color: { argb: PALETTE.white } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.olivePrimary } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true, readingOrder: 'rtl' };
        cell.border = allBorders(PALETTE.deepOlive);
    });

    // 5. Data Rows
    visits.forEach((visit, idx) => {
        const r = sheet.getRow(7 + idx);
        const isEven = idx % 2 === 1;
        const dt = visit.visited_at ? new Date(visit.visited_at) : null;
        const dateStr = dt ? dt.toISOString().slice(0, 10) : '—';
        const timeStr = dt
            ? dt.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
            : '—';
        const gradeDiv = visit.student?.current_enrollment
            ? [
                visit.student.current_enrollment.division?.grade?.name,
                visit.student.current_enrollment.division?.name,
            ].filter(Boolean).join(' - ')
            : '—';
        const statusLabel = CLINIC_STATUS_LABELS[visit.status] || visit.status || '—';

        const values = [
            idx + 1,
            dateStr,
            timeStr,
            visit.student?.user?.name || 'غير معروف',
            gradeDiv || '—',
            formatMedicalSummary(visit.student?.medical_record),
            visit.symptoms || '—',
            visit.action_taken || '—',
            statusLabel,
            visit.nurse?.name || '—',
        ];

        r.height = 22;
        values.forEach((val, cIdx) => {
            const cell = r.getCell(cIdx + 1);
            cell.value = val;
            cell.font = { name: FONT_NAME, size: 9.5, color: { argb: PALETTE.ink } };
            cell.fill = {
                type: 'pattern',
                pattern: 'solid',
                fgColor: { argb: isEven ? PALETTE.oliveZebra : PALETTE.white },
            };
            cell.alignment = {
                horizontal: cIdx <= 2 || cIdx === 8 ? 'center' : 'right',
                vertical: 'middle',
                wrapText: true,
                readingOrder: cIdx === 1 || cIdx === 2 ? 'ltr' : 'rtl',
            };
            cell.border = allBorders();

            if (cIdx === 8) {
                const sc = statusColors(visit.status);
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: sc.bg } };
                cell.font = { name: FONT_NAME, size: 9.5, bold: true, color: { argb: sc.fg } };
                cell.border = allBorders(sc.border);
            }
        });
    });

    sheet.autoFilter = {
        from: { row: 6, column: 1 },
        to: { row: Math.max(6, 6 + visits.length), column: colCount },
    };

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const stamp = new Date().toISOString().slice(0, 10);
    saveAs(blob, `clinic_visits_${stamp}.xlsx`);
}
