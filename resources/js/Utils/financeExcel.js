import axios from 'axios';

// Official Alqiam Civil Schools logo palette (ARGB)
const PALETTE = {
    deepOlive: 'FF1E3A0E',
    olivePrimary: 'FF558A2A',
    oliveDark: 'FF325518',
    oliveSoft: 'FFF0F7EB',
    oliveZebra: 'FFF7FAF4',
    oliveTint: 'FFEEF5E8',
    oliveBorder: 'FFC9DBB9',
    oliveBadgeBorder: 'FFB9DFA3',
    crimson: 'FFCC2B2B',
    crimsonDark: 'FF991B1B',
    crimsonSoft: 'FFFEF2F2',
    crimsonBorder: 'FFFECACA',
    amber: 'FFB45309',
    amberDark: 'FF92400E',
    amberSoft: 'FFFFFBEB',
    amberBorder: 'FFFDE68A',
    ink: 'FF0F1419',
    dark: 'FF343A40',
    muted: 'FF495057',
    subtle: 'FF6C757D',
    neutralBg: 'FFF8F9FA',
    neutralBorder: 'FFCED4DA',
    white: 'FFFFFFFF',
};

const FONT_NAME = 'Segoe UI';

export const FINANCE_EXCEL_REGISTRY = {
    general: {
        title: 'التقرير المالي العام',
        subtitle: 'ملخص تنفيذي شامل للفواتير والتحصيل والمتبقي والخصومات والجهات المانحة',
        filename: 'general_financial_report',
        orientation: 'landscape',
        accent: 'brand',
        sheetNames: ['الملخص المالي العام', 'حسب الصف الدراسي', 'حسب بند الرسوم'],
    },
    'revenue-budget': {
        title: 'تقرير ميزانية الإيرادات (المستهدف مقابل الفعلي)',
        subtitle: 'مقارنة الإيرادات المستهدفة بالمفوترة والمحصّلة والانحراف',
        filename: 'revenue_budget_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'cashflow-budget': {
        title: 'تقرير ميزانية التدفق النقدي',
        subtitle: 'مقارنة التدفقات النقدية المستهدفة بالمحصّل والاستردادات وصافي التدفق',
        filename: 'cashflow_budget_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'discounts-budget': {
        title: 'تقرير ميزانية الخصومات والمنح',
        subtitle: 'متابعة سقوف الخصومات المعتمدة مقابل المنصرف الفعلي والانحراف',
        filename: 'discounts_budget_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    discounts: {
        title: 'تقرير الخصومات والمنح التفصيلي',
        subtitle: 'كشف جميع الخصومات المعتمدة والمطبّقة على فواتير الطلاب',
        filename: 'discounts_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'discounts-summary': {
        title: 'كشف التخفيضات (مختصر)',
        subtitle: 'ملخص الخصومات والمنح حسب الفئة والنوع',
        filename: 'discounts_summary_report',
        orientation: 'portrait',
        accent: 'brand',
    },
    'discounts-fixed': {
        title: 'تقرير الخصومات الثابتة (بالمبلغ)',
        subtitle: 'كشف الخصومات الممنوحة كمبالغ مالية ثابتة',
        filename: 'fixed_discounts_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'discounts-percentage': {
        title: 'تقرير الخصومات بالنسبة المئوية',
        subtitle: 'كشف الخصومات والمنح المطبّقة كنسبة مئوية من الرسوم',
        filename: 'percentage_discounts_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'discounts-variances': {
        title: 'تقرير تباينات نسب الخصم',
        subtitle: 'رصد الفروقات والانحرافات عن نسب الخصم المقرّرة',
        filename: 'discounts_variances_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'discounts-digest-summary': {
        title: 'ملخص الخصومات والمنح (الموجز)',
        subtitle: 'تجميع تنفيذي لقيم الخصومات وعدد المستفيدين',
        filename: 'discounts_digest_summary',
        orientation: 'portrait',
        accent: 'brand',
    },
    'discounts-digest-detailed': {
        title: 'تفصيل الخصومات والمنح (الموجز)',
        subtitle: 'تفصيل كامل للخصومات مجمّعاً حسب الطالب أو الفئة',
        filename: 'discounts_digest_detailed',
        orientation: 'landscape',
        accent: 'brand',
    },
    'students-without-discounts': {
        title: 'كشف الطلاب بدون خصومات',
        subtitle: 'الطلبة المفوترون الذين لم يحصلوا على أي خصم أو منحة',
        filename: 'students_without_discounts',
        orientation: 'landscape',
        accent: 'brand',
    },
    'branches-comparison': {
        title: 'تقرير مقارنة الفروع المالي',
        subtitle: 'تحليل مقارن للفوترة والتحصيل والمتبقي ونسب الإنجاز بين الفروع',
        filename: 'branches_comparison_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'voided-refunds': {
        title: 'تقرير السندات الملغاة والمستردات',
        subtitle: 'سجل الرقابة المالية على العمليات الملغاة وسندات الاسترداد',
        filename: 'voided_refunds_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    transfers: {
        title: 'تقرير سندات التحويل والتسوية',
        subtitle: 'حركات تحويل الأرصدة بين الفواتير والطلاب وحالات المراجعة',
        filename: 'transfer_vouchers_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'financial-holds': {
        title: 'تقرير الإيقاف المالي والاستثناءات',
        subtitle: 'الطلبة الخاضعون للإيقاف المالي والاستثناءات الممنوحة وصلاحيتها',
        filename: 'financial_holds_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'batch-statements': {
        title: 'كشوفات دفعات الترحيل والإقفال',
        subtitle: 'تفصيل دفعات إقفال الصندوق والمطابقة المالية',
        filename: 'batch_statements_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'credit-balances': {
        title: 'تقرير الأرصدة الدائنة للطلاب',
        subtitle: 'المبالغ الفائضة والأرصدة الدائنة المستحقة للتسوية أو الترحيل',
        filename: 'credit_balances_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'collector-statement': {
        title: 'كشف حساب المحصّل / أمين الصندوق',
        subtitle: 'حركة المقبوضات والاستردادات والعهدة المالية للمحصّل',
        filename: 'collector_statement_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'bank-statement': {
        title: 'كشف الحركة البنكية والتحويلات',
        subtitle: 'سجل الإيداعات والتحويلات البنكية وأرقام المراجع والمطابقة',
        filename: 'bank_statement_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    collection: {
        title: 'تقرير التحصيل اليومي والفتري',
        subtitle: 'كشف سندات القبض والاسترداد حسب التاريخ وطريقة الدفع والمحصّل',
        filename: 'collection_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    aging: {
        title: 'تقرير أعمار الديون والمتأخرات',
        subtitle: 'توزيع المديونيات المتأخرة حسب شرائح التأخير (0-30 / 31-60 / 61-90 / +90 يوماً)',
        filename: 'aging_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'non-payers': {
        title: 'كشف الطلاب غير المسددين',
        subtitle: 'الطلبة الذين لم يسددوا أي دفعات أو لديهم مستحقات متأخرة',
        filename: 'non_payers_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    movements: {
        title: 'تقرير حركات حسابات الطلاب',
        subtitle: 'سجل الفواتير والقبض والاسترداد والخصومات والتسويات',
        filename: 'student_movements_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    cashbox: {
        title: 'تقرير حركة الصندوق والرصيد التراكمي',
        subtitle: 'الرصيد الافتتاحي والوارد والمنصرف والرصيد الختامي المرحّل',
        filename: 'cashbox_movement_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'by-paid': {
        title: 'تقرير التحصيل حسب المدفوع',
        subtitle: 'تفصيل الطلبة وفق إجمالي المبالغ المدفوعة ونسب السداد',
        filename: 'by_paid_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'by-item': {
        title: 'تقرير الرسوم والتحصيل حسب البند',
        subtitle: 'توزيع الفوترة والخصومات والتحصيل والمتبقي لكل بند رسوم',
        filename: 'by_fee_item_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    'tuition-details': {
        title: 'تقرير تفاصيل الرسوم الدراسية الشامل',
        subtitle: 'تفصيل بنود الفواتير لكل طالب مع المجاميع والمقارنات',
        filename: 'detailed_tuition_report',
        orientation: 'landscape',
        accent: 'brand',
    },
    remaining: {
        title: 'تقرير الرسوم المتبقية على الطلاب',
        subtitle: 'أرصدة المتبقي المستحقة للتحصيل لكل طالب',
        filename: 'remaining_fees_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'remaining-installments': {
        title: 'تقرير الأقساط المتبقية للطلاب',
        subtitle: 'تفصيل الأقساط غير المسددة وتواريخ الاستحقاق وأيام التأخير',
        filename: 'remaining_installments_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'remaining-by-parent': {
        title: 'تقرير المتبقي مجمّعاً حسب ولي الأمر',
        subtitle: 'إجمالي المستحقات والمتأخرات على مستوى الأسرة / ولي الأمر',
        filename: 'remaining_by_parent_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'remaining-parent-installments': {
        title: 'تقرير الأقساط المتبقية حسب ولي الأمر',
        subtitle: 'جدول الأقساط غير المسددة مجمّعاً لكل ولي أمر',
        filename: 'remaining_parent_installments_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'missing-fees': {
        title: 'تقرير الرسوم المفقودة وغير المفوترة',
        subtitle: 'الطلبة الذين تنقصهم بنود رسوم متوقعة أو لم تُصدر لهم فواتير',
        filename: 'missing_fees_report',
        orientation: 'landscape',
        accent: 'danger',
    },
    'parent-statement': {
        title: 'كشف حساب ولي الأمر المالي',
        subtitle: 'كشف تفصيلي موحّد لجميع أبناء ولي الأمر والفواتير والدفعات',
        filename: 'parent_statement',
        orientation: 'landscape',
        accent: 'brand',
    },
    // Phase-3 operational reports (ready in registry)
    invoices: { title: 'كشف فواتير الطلاب', subtitle: 'قائمة الفواتير وحالات السداد والمبالغ الصافية والمتبقية', filename: 'student_invoices', orientation: 'landscape', accent: 'brand' },
    unbilled: { title: 'كشف الطلاب غير المفوترين', subtitle: 'الطلبة النشطون الذين لم تصدر لهم فواتير للعام المحدد', filename: 'unbilled_students', orientation: 'landscape', accent: 'danger' },
    'fee-adjustments': { title: 'كشف دفعة تعديلات الرسوم', subtitle: 'مقارنة المبالغ قبل وبعد التعديل والفروقات الناتجة', filename: 'fee_adjustment_batch', orientation: 'portrait', accent: 'brand' },
    'date-monitor': { title: 'تقرير مراقبة تواريخ السندات', subtitle: 'رصد التفاوت بين تاريخ السند وتاريخ التسجيل الفعلي', filename: 'voucher_date_monitor', orientation: 'landscape', accent: 'danger' },
    'voucher-errors': { title: 'تقرير أخطاء السندات المالية', subtitle: 'نتائج الفحص الآلي للأخطاء والمخالفات المحاسبية في السندات', filename: 'voucher_errors', orientation: 'landscape', accent: 'danger' },
    'voucher-duplicates': { title: 'تقرير السندات المكررة المحتملة', subtitle: 'مجموعات التشابه ودرجات الثقة في تكرار سندات القبض', filename: 'duplicate_vouchers', orientation: 'landscape', accent: 'danger' },
    'voucher-different-items': { title: 'تقرير السندات موزعة على بنود مختلفة', subtitle: 'السندات الموزعة على أكثر من فاتورة أو قسط أو بند رسوم', filename: 'different_payment_items', orientation: 'landscape', accent: 'brand' },
    approvals: { title: 'تقرير طلبات الموافقات المالية', subtitle: 'سجل طلبات الخصومات والتحويلات وحالات الاعتماد والرفض', filename: 'finance_approvals', orientation: 'landscape', accent: 'brand' },
    'sponsors-summary': { title: 'ملخص الجهات المانحة والكفالات', subtitle: 'إجماليات الكفالات والمدفوع والمتبقي ونسب التحصيل لكل جهة', filename: 'sponsors_summary', orientation: 'landscape', accent: 'brand' },
    'sponsor-detailed': { title: 'كشف حساب الجهة المانحة التفصيلي', subtitle: 'حركة المدين والدائن والرصيد التراكمي للجهة المانحة', filename: 'sponsor_statement', orientation: 'landscape', accent: 'brand' },
    'billing-preview': { title: 'معاينة الفوترة الجماعية', subtitle: 'معاينة الطلبة والمبالغ المتوقعة قبل اعتماد إصدار الفواتير', filename: 'billing_preview', orientation: 'landscape', accent: 'brand' },
};

function colLetter(index1Based) {
    let n = index1Based;
    let s = '';
    while (n > 0) {
        const rem = (n - 1) % 26;
        s = String.fromCharCode(65 + rem) + s;
        n = Math.floor((n - 1) / 26);
    }
    return s;
}

function thinBorder(color = PALETTE.oliveBorder) {
    return { style: 'thin', color: { argb: color } };
}

function allBorders(color = PALETTE.oliveBorder) {
    const b = thinBorder(color);
    return { top: b, bottom: b, left: b, right: b };
}

function toneStyle(tone) {
    switch (tone) {
        case 'success':
        case 'emerald':
            return { bg: PALETTE.oliveSoft, fg: PALETTE.oliveDark, border: PALETTE.oliveBadgeBorder, accent: PALETTE.olivePrimary };
        case 'danger':
        case 'rose':
            return { bg: PALETTE.crimsonSoft, fg: PALETTE.crimsonDark, border: PALETTE.crimsonBorder, accent: PALETTE.crimson };
        case 'warning':
        case 'amber':
            return { bg: PALETTE.amberSoft, fg: PALETTE.amberDark, border: PALETTE.amberBorder, accent: PALETTE.amber };
        case 'info':
            return { bg: PALETTE.oliveTint, fg: PALETTE.deepOlive, border: PALETTE.oliveBorder, accent: PALETTE.deepOlive };
        case 'brand':
            return { bg: PALETTE.oliveZebra, fg: PALETTE.ink, border: PALETTE.oliveBorder, accent: PALETTE.olivePrimary };
        default:
            return { bg: PALETTE.neutralBg, fg: PALETTE.dark, border: PALETTE.neutralBorder, accent: PALETTE.dark };
    }
}

/**
 * RFC-4180 CSV parser that splits blank-line-separated sections into independent tables.
 */
export function parseCsvSections(rawText) {
    const text = String(rawText || '').replace(/^\uFEFF/, '');
    const allRows = [];
    let row = [];
    let field = '';
    let inQuotes = false;

    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        const next = text[i + 1];

        if (inQuotes) {
            if (ch === '"' && next === '"') {
                field += '"';
                i++;
            } else if (ch === '"') {
                inQuotes = false;
            } else {
                field += ch;
            }
        } else if (ch === '"') {
            inQuotes = true;
        } else if (ch === ',') {
            row.push(field);
            field = '';
        } else if (ch === '\r' && next === '\n') {
            row.push(field);
            allRows.push(row);
            row = [];
            field = '';
            i++;
        } else if (ch === '\n' || ch === '\r') {
            row.push(field);
            allRows.push(row);
            row = [];
            field = '';
        } else {
            field += ch;
        }
    }
    if (field.length > 0 || row.length > 0) {
        row.push(field);
        allRows.push(row);
    }

    const sections = [];
    let current = [];
    for (const r of allRows) {
        const isBlank = r.every((c) => String(c ?? '').trim() === '');
        if (isBlank) {
            if (current.length > 0) {
                sections.push(current);
                current = [];
            }
        } else {
            current.push(r);
        }
    }
    if (current.length > 0) {
        sections.push(current);
    }

    return sections.map((sec) => ({
        headers: sec[0].map((h) => String(h ?? '').trim()),
        rows: sec.slice(1),
    })).filter((s) => s.headers.some((h) => h !== ''));
}

function inferColumnType(header) {
    const h = String(header || '').trim();
    if (/(%|نسبة|النسبة)/.test(h)) return 'percent';
    if (/(هاتف|جوال|رقم السند|الفاتورة|المرجع|الرقم الأكاديمي|الكود|دفعة الإقفال|معرف|اسم المستخدم|رقم المجموعة)/.test(h)) return 'code';
    if (/(عدد|أيام|أقصى|المدة|درجة الثقة)/.test(h)) return 'number';
    if (/(تاريخ|ينتهي في|وقت التسجيل|البدء|الانتهاء)/.test(h)) return 'date';
    if (/(الحالة|النوع|طريقة الدفع|المراجعة|الخطورة|علامة|نوع الحركة|نوع التحويل|اشتراك)/.test(h)) return 'badge';
    if (/(المبلغ|مبلغ|الصافي|المحصّل|المحصل|المدفوع|مدفوع|المتبقي|متبقي|المتأخر|متأخر|الخصم|الخصومات|الوارد|المنصرف|الرصيد|رصيد|الإجمالي|إجمالي|مدين|دائن|الكفالات|المستهدف|الفعلي|الفارق|الفرق|رسوم|0-30|31-60|61-90|\+90|قبل|بعد|القيمة)/.test(h)) return 'currency';
    return 'text';
}

function parseNumeric(val) {
    if (typeof val === 'number') return Number.isFinite(val) ? val : null;
    const str = String(val ?? '').trim();
    if (str === '' || str === '—' || str === '-') return null;
    const cleaned = str.replace(/[,\s%]/g, '').replace(/[^\d.-]/g, '');
    if (cleaned === '' || !/^-?\d+(\.\d+)?$/.test(cleaned)) return null;
    const num = Number(cleaned);
    return Number.isFinite(num) ? num : null;
}

function detectBadgeTone(val) {
    const s = String(val ?? '').trim();
    if (!s) return null;
    if (/(مدفوعة بالكامل|مسدد|مرحّل|مرحل|معتمد|قبض|نشط|مطابق|مقبول|ساري|موافق|نعم)/.test(s)) return 'success';
    if (/(متأخر|ملغ|استرداد|مرفوض|موقوف|عالي|حرج|خطأ|عكس|غير مسدد|لا يوجد|منته)/.test(s)) return 'danger';
    if (/(جزئي|مسودة|قيد|معلق|متوسط|فرق|متباين|تحذير|قريب|استثناء)/.test(s)) return 'warning';
    if (/(تحويل|إشعار|دائن|بنك|بطاقة|إلكتروني|شيك)/.test(s)) return 'info';
    return null;
}

function isOpeningRow(row) {
    const first = String(row?.[0] ?? '').trim();
    return /رصيد افتتاحي/.test(first);
}

function isTotalRow(row) {
    const first = String(row?.[0] ?? '').trim();
    return /^(الإجمالي|إجمالي|المجموع|الإجمالي العام|الإجمالي \/ الختامي|المجموع الكلي)/.test(first);
}

function isNegativeHeader(header) {
    return /(المتبقي|متبقي|المتأخر|متأخر|استرداد|المنصرف|الفارق|الفرق|الخصم)/.test(String(header || ''));
}

function sanitizeSheetName(name, fallbackIdx = 1) {
    const cleaned = String(name || `ورقة ${fallbackIdx}`).replace(/[\\/?*[\]:]/g, ' ').trim();
    return (cleaned || `ورقة ${fallbackIdx}`).slice(0, 31);
}

function estimateTextWidth(val) {
    if (val === null || val === undefined) return 0;
    return String(val).split('\n').reduce((m, l) => Math.max(m, l.length), 0);
}

function isSummableColumn(header, type) {
    if (type !== 'currency' && type !== 'number') return false;
    const h = String(header || '').trim();
    if (/(الرصيد|التراكمي|أقصى|أيام|سنة|رقم|هاتف|جوال|القيمة|الفعلي %)/.test(h)) return false;
    return true;
}

function buildAutoKpis(section, colTypes, currency) {
    const dataRows = section.rows.filter((r) => !isOpeningRow(r) && !isTotalRow(r));
    const kpis = [{ label: 'عدد السجلات', value: dataRows.length, tone: 'slate' }];

    const currencyCols = [];
    section.headers.forEach((h, i) => {
        if (colTypes[i] === 'currency' && isSummableColumn(h, colTypes[i])) {
            let sum = 0;
            let count = 0;
            for (const r of dataRows) {
                const n = parseNumeric(r[i]);
                if (n !== null) {
                    sum += n;
                    count++;
                }
            }
            if (count > 0 && Math.abs(sum) > 0) {
                currencyCols.push({ header: h, sum, isNeg: isNegativeHeader(h) });
            }
        }
    });

    // Pick up to 3 most informative monetary totals
    currencyCols.slice(0, 3).forEach((c) => {
        kpis.push({
            label: c.header,
            value: `${c.sum.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency || ''}`.trim(),
            tone: c.isNeg ? 'rose' : 'emerald',
        });
    });

    return kpis;
}

export async function buildFinanceWorkbook(sections, options = {}) {
    const {
        ExcelJS,
        logoBase64 = null,
        title = 'تقرير مالي',
        subtitle = '',
        accent = 'brand',
        orientation = 'landscape',
        sheetNames = [],
        filters = [],
        meta = {},
    } = options;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'مدارك الذكي — مدارس القيم الأهلية';
    workbook.created = new Date();

    const schoolName = meta.school_name || 'مدارس القيم الأهلية';
    const branchName = meta.branch_name || '';
    const department = meta.department || 'الإدارة المالية والحسابات';
    const currency = meta.currency || 'ريال';
    const exportedAt = meta.exported_at || new Date().toISOString().slice(0, 16).replace('T', ' ');
    const signatures = Array.isArray(meta.signatures) && meta.signatures.length > 0
        ? meta.signatures
        : ['المحاسب / إعداد', 'المراجع المالي', 'اعتماد / مدير الفرع'];

    const accentColor = accent === 'danger' ? PALETTE.crimson : PALETTE.olivePrimary;

    let logoId = null;
    if (logoBase64) {
        try {
            logoId = workbook.addImage({ base64: logoBase64, extension: 'png' });
        } catch {
            logoId = null;
        }
    }

    const safeSections = sections.length > 0 ? sections : [{ headers: ['البيان', 'القيمة'], rows: [] }];

    safeSections.forEach((sec, sIdx) => {
        const headers = sec.headers;
        const colCount = Math.max(headers.length, 3);
        const lastCol = colLetter(colCount);
        const colTypes = headers.map((h) => inferColumnType(h));
        const rawSheetName = sheetNames[sIdx] || (safeSections.length === 1 ? title : `ورقة ${sIdx + 1}`);
        const sheetName = sanitizeSheetName(rawSheetName, sIdx + 1);

        const isKeyValueSummary = headers.length === 2 && sIdx === 0 && safeSections.length > 1;
        const kpis = (!isKeyValueSummary && sIdx === 0) ? buildAutoKpis(sec, colTypes, currency) : [];
        const hasKpis = kpis.length >= 2;
        const headerRowNum = hasKpis ? 8 : 6;

        const ws = workbook.addWorksheet(sheetName, {
            views: [{ rightToLeft: true, state: 'frozen', ySplit: headerRowNum, showGridLines: true }],
            pageSetup: {
                paperSize: 9,
                orientation: headers.length >= 6 || orientation === 'landscape' ? 'landscape' : 'portrait',
                fitToPage: true,
                fitToWidth: 1,
                fitToHeight: 0,
                printTitlesRow: `${headerRowNum}:${headerRowNum}`,
                margins: { left: 0.25, right: 0.25, top: 0.55, bottom: 0.6, header: 0.2, footer: 0.25 },
            },
            headerFooter: {
                oddFooter: `&R${schoolName}${branchName ? ' — ' + branchName : ''}&Cصفحة &P من &N&L${exportedAt}`,
                evenFooter: `&R${schoolName}${branchName ? ' — ' + branchName : ''}&Cصفحة &P من &N&L${exportedAt}`,
            },
        });

        // ── Row 1: Top Accent Bar ──
        ws.getRow(1).height = 7;
        ws.mergeCells(`A1:${lastCol}1`);
        ws.getCell('A1').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: accentColor } };

        // ── Rows 2-4: Official Alqiam Letterhead ──
        ws.getRow(2).height = 24;
        ws.getRow(3).height = 19;
        ws.getRow(4).height = 18;

        const rightSpanEnd = Math.max(1, Math.ceil(colCount * 0.65));
        const leftSpanStart = Math.min(colCount, rightSpanEnd + 1);

        ws.mergeCells(`A2:${colLetter(rightSpanEnd)}2`);
        const orgCell = ws.getCell('A2');
        orgCell.value = `${schoolName}${branchName ? ' — ' + branchName : ''}  |  ${department}`;
        orgCell.font = { name: FONT_NAME, size: 12.5, bold: true, color: { argb: PALETTE.deepOlive } };
        orgCell.alignment = { horizontal: 'right', vertical: 'middle' };

        ws.mergeCells(`A3:${colLetter(rightSpanEnd)}3`);
        const titleCell = ws.getCell('A3');
        titleCell.value = safeSections.length > 1 && sIdx > 0 ? `${title} — ${sheetName}` : title;
        titleCell.font = { name: FONT_NAME, size: 11.5, bold: true, color: { argb: PALETTE.ink } };
        titleCell.alignment = { horizontal: 'right', vertical: 'middle' };

        ws.mergeCells(`A4:${colLetter(rightSpanEnd)}4`);
        const subCell = ws.getCell('A4');
        const filterStr = Array.isArray(filters) && filters.length > 0 ? filters.filter(Boolean).join('  |  ') : '';
        subCell.value = [subtitle, filterStr].filter(Boolean).join('  —  ');
        subCell.font = { name: FONT_NAME, size: 8.8, color: { argb: PALETTE.muted } };
        subCell.alignment = { horizontal: 'right', vertical: 'middle', wrapText: true };

        if (leftSpanStart <= colCount) {
            ws.mergeCells(`${colLetter(leftSpanStart)}2:${lastCol}2`);
            const m1 = ws.getCell(`${colLetter(leftSpanStart)}2`);
            m1.value = `تاريخ التصدير: ${exportedAt}`;
            m1.font = { name: FONT_NAME, size: 9, bold: true, color: { argb: PALETTE.dark } };
            m1.alignment = { horizontal: 'left', vertical: 'middle' };

            ws.mergeCells(`${colLetter(leftSpanStart)}3:${lastCol}3`);
            const m2 = ws.getCell(`${colLetter(leftSpanStart)}3`);
            m2.value = `العملة: ${currency}`;
            m2.font = { name: FONT_NAME, size: 9, color: { argb: PALETTE.muted } };
            m2.alignment = { horizontal: 'left', vertical: 'middle' };

            ws.mergeCells(`${colLetter(leftSpanStart)}4:${lastCol}4`);
            const m3 = ws.getCell(`${colLetter(leftSpanStart)}4`);
            m3.value = 'نظام مدارك الذكي';
            m3.font = { name: FONT_NAME, size: 8.5, color: { argb: PALETTE.subtle } };
            m3.alignment = { horizontal: 'left', vertical: 'middle' };
        }

        for (let c = 1; c <= colCount; c++) {
            ws.getCell(4, c).border = { bottom: { style: 'medium', color: { argb: accentColor } } };
        }

        if (logoId !== null) {
            ws.addImage(logoId, {
                tl: { col: Math.max(0, leftSpanStart - 1.05), row: 1.05 },
                ext: { width: 52, height: 52 },
            });
        }

        ws.getRow(5).height = 8;

        // ── Optional KPI Strip ──
        if (hasKpis) {
            ws.getRow(6).height = 20;
            ws.getRow(7).height = 24;
            const span = Math.max(1, Math.floor(colCount / kpis.length));
            let sc = 1;
            kpis.forEach((kpi, idx) => {
                const ec = idx === kpis.length - 1 ? colCount : Math.min(colCount, sc + span - 1);
                if (sc > colCount) return;
                const st = toneStyle(kpi.tone);
                if (ec > sc) {
                    ws.mergeCells(6, sc, 6, ec);
                    ws.mergeCells(7, sc, 7, ec);
                }
                const lc = ws.getCell(6, sc);
                lc.value = kpi.label;
                lc.font = { name: FONT_NAME, size: 8.5, bold: true, color: { argb: PALETTE.muted } };
                lc.alignment = { horizontal: 'center', vertical: 'middle' };
                lc.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: st.bg } };

                const vc = ws.getCell(7, sc);
                vc.value = kpi.value;
                vc.font = { name: FONT_NAME, size: 11.5, bold: true, color: { argb: st.fg } };
                vc.alignment = { horizontal: 'center', vertical: 'middle' };
                vc.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: st.bg } };

                for (let c = sc; c <= ec; c++) {
                    ws.getCell(6, c).border = {
                        top: { style: 'medium', color: { argb: st.accent } },
                        left: thinBorder(st.border),
                        right: thinBorder(st.border),
                    };
                    ws.getCell(7, c).border = {
                        bottom: thinBorder(st.border),
                        left: thinBorder(st.border),
                        right: thinBorder(st.border),
                    };
                }
                sc = ec + 1;
            });
        }

        // ── Table Header Row ──
        const hr = ws.getRow(headerRowNum);
        hr.height = 28;
        headers.forEach((h, i) => {
            const c = hr.getCell(i + 1);
            c.value = h;
            c.font = { name: FONT_NAME, size: 9.5, bold: true, color: { argb: PALETTE.white } };
            c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.deepOlive } };
            const t = colTypes[i];
            c.alignment = {
                horizontal: t === 'currency' ? 'left' : (t === 'number' || t === 'percent' || t === 'date' || t === 'badge' || t === 'code' ? 'center' : 'right'),
                vertical: 'middle',
                wrapText: true,
            };
            c.border = allBorders(PALETTE.deepOlive);
        });

        ws.autoFilter = {
            from: { row: headerRowNum, column: 1 },
            to: { row: headerRowNum, column: headers.length },
        };

        const maxLens = headers.map((h) => estimateTextWidth(h) + 3);
        let curRow = headerRowNum + 1;

        // Separate opening, body, and existing trailing total row
        const openingRows = [];
        const bodyRows = [];
        let existingTotalRow = null;

        sec.rows.forEach((r, idx) => {
            if (idx === 0 && isOpeningRow(r)) {
                openingRows.push(r);
            } else if (idx === sec.rows.length - 1 && isTotalRow(r)) {
                existingTotalRow = r;
            } else {
                bodyRows.push(r);
            }
        });

        const writeRow = (r, { bg, fg, bold = false, topBorderColor = null, topBorderStyle = 'thin' } = {}) => {
            const er = ws.getRow(curRow);
            er.height = 21;
            headers.forEach((h, i) => {
                const cell = er.getCell(i + 1);
                const raw = r[i] ?? '';
                const type = colTypes[i];

                if (isKeyValueSummary && i === 1) {
                    const labelText = String(r[0] ?? '');
                    const n = parseNumeric(raw);
                    if (/%|نسبة/.test(labelText) && n !== null) {
                        cell.value = n > 1 ? n / 100 : n;
                        cell.numFmt = '0.0%';
                    } else if (/عدد/.test(labelText) && n !== null) {
                        cell.value = n;
                        cell.numFmt = '#,##0';
                    } else if (n !== null) {
                        cell.value = n;
                        cell.numFmt = '#,##0.00';
                    } else {
                        cell.value = String(raw);
                    }
                    cell.alignment = { horizontal: 'left', vertical: 'middle', wrapText: true };
                } else if (type === 'code') {
                    cell.value = raw === '' ? '—' : String(raw);
                    cell.numFmt = '@';
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                } else if (type === 'currency') {
                    const n = parseNumeric(raw);
                    if (n !== null) {
                        cell.value = n;
                        cell.numFmt = '#,##0.00';
                    } else {
                        cell.value = raw === '' ? '—' : String(raw);
                    }
                    cell.alignment = { horizontal: 'left', vertical: 'middle' };
                } else if (type === 'percent') {
                    const n = parseNumeric(raw);
                    if (n !== null) {
                        const rawStr = String(raw);
                        cell.value = rawStr.includes('%') || Math.abs(n) > 1 ? n / 100 : n;
                        cell.numFmt = '0.0%';
                    } else {
                        cell.value = raw === '' ? '—' : String(raw);
                    }
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                } else if (type === 'number') {
                    const n = parseNumeric(raw);
                    if (n !== null) {
                        cell.value = n;
                        cell.numFmt = Number.isInteger(n) ? '#,##0' : '#,##0.00';
                    } else {
                        cell.value = raw === '' ? '—' : String(raw);
                    }
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                } else if (type === 'date') {
                    cell.value = raw === '' ? '—' : String(raw);
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                } else {
                    cell.value = raw === '' ? '—' : String(raw);
                    cell.alignment = { horizontal: type === 'badge' ? 'center' : 'right', vertical: 'middle', wrapText: true };
                }

                maxLens[i] = Math.max(maxLens[i], estimateTextWidth(cell.value));

                let cellBg = bg;
                let cellFg = fg;
                let cellBold = bold;
                let bColor = PALETTE.oliveBorder;

                if (type === 'badge' && !bold) {
                    const tone = detectBadgeTone(raw);
                    if (tone) {
                        const st = toneStyle(tone);
                        cellBg = st.bg;
                        cellFg = st.fg;
                        cellBold = true;
                        bColor = st.border;
                    }
                } else if (type === 'currency' && typeof cell.value === 'number' && cell.value < 0) {
                    cellFg = PALETTE.crimsonDark;
                    cellBold = true;
                } else if (type === 'currency' && typeof cell.value === 'number' && cell.value > 0 && isNegativeHeader(h) && !/الخصم/.test(h)) {
                    cellFg = PALETTE.crimsonDark;
                }

                cell.font = { name: FONT_NAME, size: bold ? 9.5 : 9.2, bold: cellBold, color: { argb: cellFg } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: cellBg } };
                cell.border = {
                    top: { style: topBorderStyle, color: { argb: topBorderColor || bColor } },
                    bottom: thinBorder(bColor),
                    left: thinBorder(bColor),
                    right: thinBorder(bColor),
                };
            });
            curRow++;
        };

        openingRows.forEach((r) => writeRow(r, { bg: PALETTE.oliveSoft, fg: PALETTE.deepOlive, bold: true }));

        const bodyStartRow = curRow;
        if (bodyRows.length === 0 && openingRows.length === 0) {
            ws.mergeCells(curRow, 1, curRow, headers.length);
            const empty = ws.getCell(curRow, 1);
            empty.value = 'لا توجد بيانات مطابقة للتصفية';
            empty.font = { name: FONT_NAME, size: 10, italic: true, color: { argb: PALETTE.subtle } };
            empty.alignment = { horizontal: 'center', vertical: 'middle' };
            ws.getRow(curRow).height = 28;
            curRow++;
        } else {
            bodyRows.forEach((r, idx) => writeRow(r, {
                bg: idx % 2 === 1 ? PALETTE.oliveZebra : PALETTE.white,
                fg: PALETTE.ink,
                bold: false,
            }));
        }
        const bodyEndRow = curRow - 1;

        // ── Grand Totals Row with Live =SUM() Formulas ──
        const hasSummableCols = !isKeyValueSummary && headers.some((h, i) => isSummableColumn(h, colTypes[i]));
        if (!isKeyValueSummary && bodyRows.length > 0 && (hasSummableCols || existingTotalRow)) {
            const tr = ws.getRow(curRow);
            tr.height = 25;
            headers.forEach((h, i) => {
                const cell = tr.getCell(i + 1);
                const type = colTypes[i];
                const letter = colLetter(i + 1);

                if (i === 0) {
                    cell.value = existingTotalRow?.[0] || 'الإجمالي العام';
                    cell.alignment = { horizontal: 'right', vertical: 'middle' };
                } else if (isSummableColumn(h, type)) {
                    cell.value = { formula: `SUM(${letter}${bodyStartRow}:${letter}${bodyEndRow})` };
                    cell.numFmt = type === 'currency' ? '#,##0.00' : '#,##0';
                    cell.alignment = { horizontal: type === 'currency' ? 'left' : 'center', vertical: 'middle' };
                } else if (existingTotalRow && existingTotalRow[i] !== undefined && existingTotalRow[i] !== '') {
                    const n = parseNumeric(existingTotalRow[i]);
                    if (type === 'currency' && n !== null) {
                        cell.value = n;
                        cell.numFmt = '#,##0.00';
                        cell.alignment = { horizontal: 'left', vertical: 'middle' };
                    } else if (type === 'percent' && n !== null) {
                        const rawStr = String(existingTotalRow[i]);
                        cell.value = rawStr.includes('%') || Math.abs(n) > 1 ? n / 100 : n;
                        cell.numFmt = '0.0%';
                        cell.alignment = { horizontal: 'center', vertical: 'middle' };
                    } else {
                        cell.value = String(existingTotalRow[i]);
                        cell.alignment = { horizontal: 'center', vertical: 'middle' };
                    }
                } else {
                    cell.value = '';
                }

                cell.font = { name: FONT_NAME, size: 10, bold: true, color: { argb: PALETTE.deepOlive } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveTint } };
                cell.border = {
                    top: { style: 'medium', color: { argb: PALETTE.oliveDark } },
                    bottom: { style: 'medium', color: { argb: accentColor } },
                    left: thinBorder(PALETTE.oliveBorder),
                    right: thinBorder(PALETTE.oliveBorder),
                };
            });
            curRow++;
        }

        // Auto-fit column widths
        headers.forEach((_, i) => {
            const w = Math.max(10, Math.min(38, maxLens[i] + 3));
            ws.getColumn(i + 1).width = w;
        });

        // ── Signature Block ──
        if (signatures.length > 0 && colCount >= 3) {
            curRow += 1;
            const span = Math.max(1, Math.floor(colCount / signatures.length));
            let sc = 1;
            ws.getRow(curRow).height = 20;
            ws.getRow(curRow + 1).height = 26;
            signatures.forEach((sigTitle, idx) => {
                const ec = idx === signatures.length - 1 ? colCount : Math.min(colCount, sc + span - 1);
                if (sc > colCount) return;
                if (ec > sc) {
                    ws.mergeCells(curRow, sc, curRow, ec);
                    ws.mergeCells(curRow + 1, sc, curRow + 1, ec);
                }
                const tc = ws.getCell(curRow, sc);
                tc.value = sigTitle;
                tc.font = { name: FONT_NAME, size: 9, bold: true, color: { argb: PALETTE.deepOlive } };
                tc.alignment = { horizontal: 'center', vertical: 'middle' };
                tc.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveZebra } };

                const lc = ws.getCell(curRow + 1, sc);
                lc.value = '................................';
                lc.font = { name: FONT_NAME, size: 9, color: { argb: PALETTE.subtle } };
                lc.alignment = { horizontal: 'center', vertical: 'bottom' };

                for (let c = sc; c <= ec; c++) {
                    ws.getCell(curRow, c).border = allBorders(PALETTE.oliveBorder);
                    ws.getCell(curRow + 1, c).border = {
                        left: thinBorder(PALETTE.oliveBorder),
                        right: thinBorder(PALETTE.oliveBorder),
                        bottom: thinBorder(PALETTE.oliveBorder),
                    };
                }
                sc = ec + 1;
            });
        }
    });

    return workbook;
}

async function fetchLogoBase64(url = '/images/logo.png') {
    try {
        const res = await fetch(url);
        if (!res.ok) return null;
        const blob = await res.blob();
        if (!blob.type.startsWith('image/')) return null;
        return await new Promise((resolve) => {
            const reader = new FileReader();
            reader.onloadend = () => resolve(reader.result);
            reader.onerror = () => resolve(null);
            reader.readAsDataURL(blob);
        });
    } catch {
        return null;
    }
}

export async function exportFinanceExcelFromCsv({
    reportKey,
    csvUrl,
    branchId = null,
    filename = null,
    title = null,
    subtitle = null,
    accent = null,
    filters = [],
}) {
    const reg = FINANCE_EXCEL_REGISTRY[reportKey] || {};
    const metaUrl = (() => {
        try {
            return route('finance.reports.excel-meta', branchId ? { branch_id: branchId } : {});
        } catch {
            return null;
        }
    })();

    const [csvRes, metaRes, ExcelJSModule, fileSaverModule] = await Promise.all([
        axios.get(csvUrl, { responseType: 'text', transformResponse: [(d) => d] }),
        metaUrl ? axios.get(metaUrl).catch(() => ({ data: {} })) : Promise.resolve({ data: {} }),
        import('exceljs'),
        import('file-saver'),
    ]);

    const ExcelJS = ExcelJSModule.default || ExcelJSModule;
    const saveAs = fileSaverModule.saveAs || fileSaverModule.default?.saveAs || fileSaverModule.default;
    const meta = metaRes?.data || {};
    const logoBase64 = await fetchLogoBase64(meta.logo_url || '/images/logo.png');

    const sections = parseCsvSections(csvRes.data);
    const workbook = await buildFinanceWorkbook(sections, {
        ExcelJS,
        logoBase64,
        title: title || reg.title || 'تقرير مالي',
        subtitle: subtitle ?? reg.subtitle ?? '',
        accent: accent || reg.accent || 'brand',
        orientation: reg.orientation || 'landscape',
        sheetNames: reg.sheetNames || [],
        filters,
        meta,
    });

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    const today = new Date().toISOString().slice(0, 10);
    const finalName = `${filename || reg.filename || reportKey || 'finance_report'}_${today}.xlsx`;
    saveAs(blob, finalName);
    return finalName;
}

export async function exportFinanceExcelFromRows({
    reportKey,
    headers = [],
    rows = [],
    branchId = null,
    filename = null,
    title = null,
    subtitle = null,
    accent = null,
    filters = [],
}) {
    const reg = FINANCE_EXCEL_REGISTRY[reportKey] || {};
    const metaUrl = (() => {
        try {
            return route('finance.reports.excel-meta', branchId ? { branch_id: branchId } : {});
        } catch {
            return null;
        }
    })();

    const [metaRes, ExcelJSModule, fileSaverModule] = await Promise.all([
        metaUrl ? axios.get(metaUrl).catch(() => ({ data: {} })) : Promise.resolve({ data: {} }),
        import('exceljs'),
        import('file-saver'),
    ]);

    const ExcelJS = ExcelJSModule.default || ExcelJSModule;
    const saveAs = fileSaverModule.saveAs || fileSaverModule.default?.saveAs || fileSaverModule.default;
    const meta = metaRes?.data || {};
    const logoBase64 = await fetchLogoBase64(meta.logo_url || '/images/logo.png');

    const workbook = await buildFinanceWorkbook([{ headers, rows }], {
        ExcelJS,
        logoBase64,
        title: title || reg.title || 'تقرير مالي',
        subtitle: subtitle ?? reg.subtitle ?? '',
        accent: accent || reg.accent || 'brand',
        orientation: reg.orientation || 'landscape',
        sheetNames: reg.sheetNames || [],
        filters,
        meta,
    });

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    const today = new Date().toISOString().slice(0, 10);
    const finalName = `${filename || reg.filename || reportKey || 'finance_export'}_${today}.xlsx`;
    saveAs(blob, finalName);
    return finalName;
}
