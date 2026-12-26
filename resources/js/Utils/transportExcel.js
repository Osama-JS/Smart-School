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

function estimateTextWidth(val) {
    if (val === null || val === undefined) return 0;
    const str = String(val);
    return str.split('\n').reduce((max, line) => Math.max(max, line.length), 0);
}

function sanitizeSheetName(name, fallbackIdx = 1) {
    const cleaned = String(name || `تقرير ${fallbackIdx}`).replace(/[\\/?*[\]:]/g, ' ').trim();
    return (cleaned || `تقرير ${fallbackIdx}`).slice(0, 31);
}

function formatCellValueAndFormat(cell, val, type) {
    if (type === 'phone') {
        cell.value = val !== null && val !== undefined && val !== '' ? String(val) : '—';
        cell.numFmt = '@';
        return;
    }
    if (type === 'currency') {
        const num = Number(val);
        cell.value = Number.isFinite(num) ? num : 0;
        cell.numFmt = '#,##0.00';
        return;
    }
    if (type === 'number') {
        const num = Number(val);
        cell.value = val !== '' && val !== null && val !== undefined && Number.isFinite(num) ? num : (val ?? '—');
        if (typeof cell.value === 'number') {
            cell.numFmt = Number.isInteger(cell.value) ? '#,##0' : '#,##0.00';
        }
        return;
    }
    if (type === 'percent') {
        const num = Number(val);
        cell.value = Number.isFinite(num) ? num : 0;
        cell.numFmt = '0.0%';
        return;
    }
    cell.value = val !== null && val !== undefined && val !== '' ? String(val) : '—';
}

function applyCellTone(cell, tone, bold = false) {
    if (!tone) return;
    const st = toneStyle(tone);
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: st.bg } };
    cell.font = { name: FONT_NAME, size: 9.5, bold: bold || tone === 'danger' || tone === 'warning' || tone === 'success', color: { argb: st.fg } };
    cell.border = allBorders(st.border);
}

export async function buildTransportWorkbook(payload, { ExcelJS, logoBase64 = null } = {}) {
    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'مدارك الذكي — مدارس القيم الأهلية';
    workbook.created = new Date();

    const meta = payload.meta || {};
    const accentColor = payload.accent === 'danger' ? PALETTE.crimson : PALETTE.olivePrimary;
    const schoolName = meta.school_name || 'مدارس القيم الأهلية';
    const branchName = meta.branch_name || '';
    const department = meta.department || 'إدارة النقل والمواصلات';
    const isLandscape = payload.orientation === 'landscape';

    let logoId = null;
    if (logoBase64) {
        try {
            logoId = workbook.addImage({ base64: logoBase64, extension: 'png' });
        } catch {
            logoId = null;
        }
    }

    const sheets = Array.isArray(payload.sheets) ? payload.sheets : [];

    sheets.forEach((sheetDef, sIdx) => {
        const columns = sheetDef.columns || [];
        const colCount = Math.max(columns.length, 3);
        const lastCol = colLetter(colCount);
        const sheetName = sanitizeSheetName(sheetDef.name, sIdx + 1);

        // Compute header row position dynamically
        const hasKpis = Array.isArray(payload.kpis) && payload.kpis.length > 0 && sIdx === 0;
        const headerRowNum = hasKpis ? 8 : 6;

        const ws = workbook.addWorksheet(sheetName, {
            views: [{ rightToLeft: true, state: 'frozen', ySplit: headerRowNum, showGridLines: true }],
            pageSetup: {
                paperSize: 9,
                orientation: isLandscape ? 'landscape' : 'portrait',
                fitToPage: true,
                fitToWidth: 1,
                fitToHeight: 0,
                printTitlesRow: `${headerRowNum}:${headerRowNum}`,
                margins: { left: 0.25, right: 0.25, top: 0.55, bottom: 0.6, header: 0.2, footer: 0.25 },
            },
            headerFooter: {
                oddFooter: `&R${schoolName}${branchName ? ' — ' + branchName : ''}&Cصفحة &P من &N&L${meta.exported_at || ''}`,
                evenFooter: `&R${schoolName}${branchName ? ' — ' + branchName : ''}&Cصفحة &P من &N&L${meta.exported_at || ''}`,
            },
        });

        // Set initial widths (will auto-adjust after populating rows)
        ws.columns = columns.map((c) => ({ width: c.width || 15 }));

        // ── Row 1: Top Accent Bar ──
        ws.getRow(1).height = 7;
        ws.mergeCells(`A1:${lastCol}1`);
        ws.getCell('A1').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: accentColor } };

        // ── Rows 2-4: Official Letterhead ──
        ws.getRow(2).height = 24;
        ws.getRow(3).height = 19;
        ws.getRow(4).height = 18;

        const leftEndCol = Math.max(1, Math.ceil(colCount * 0.65));
        const rightStartCol = Math.min(colCount, leftEndCol + 1);

        // Title / Organization (RTL right side = cols A..leftEndCol)
        ws.mergeCells(`A2:${colLetter(leftEndCol)}2`);
        const orgCell = ws.getCell('A2');
        orgCell.value = `${schoolName}${branchName ? ' — ' + branchName : ''}  |  ${department}`;
        orgCell.font = { name: FONT_NAME, size: 13, bold: true, color: { argb: PALETTE.deepOlive } };
        orgCell.alignment = { horizontal: 'right', vertical: 'middle' };

        ws.mergeCells(`A3:${colLetter(leftEndCol)}3`);
        const titleCell = ws.getCell('A3');
        titleCell.value = sIdx === 0 ? (payload.title || sheetName) : `${payload.title || ''} — ${sheetName}`;
        titleCell.font = { name: FONT_NAME, size: 11.5, bold: true, color: { argb: PALETTE.ink } };
        titleCell.alignment = { horizontal: 'right', vertical: 'middle' };

        ws.mergeCells(`A4:${colLetter(leftEndCol)}4`);
        const subCell = ws.getCell('A4');
        const filterText = Array.isArray(meta.filters) && meta.filters.length > 0 ? meta.filters.join('  |  ') : '';
        subCell.value = [payload.subtitle, filterText].filter(Boolean).join('  —  ');
        subCell.font = { name: FONT_NAME, size: 9, color: { argb: PALETTE.muted } };
        subCell.alignment = { horizontal: 'right', vertical: 'middle', wrapText: true };

        // Meta box (RTL left side)
        if (rightStartCol <= colCount) {
            ws.mergeCells(`${colLetter(rightStartCol)}2:${lastCol}2`);
            const m1 = ws.getCell(`${colLetter(rightStartCol)}2`);
            m1.value = `تاريخ التصدير: ${meta.exported_at || ''}`;
            m1.font = { name: FONT_NAME, size: 9, bold: true, color: { argb: PALETTE.dark } };
            m1.alignment = { horizontal: 'left', vertical: 'middle' };

            ws.mergeCells(`${colLetter(rightStartCol)}3:${lastCol}3`);
            const m2 = ws.getCell(`${colLetter(rightStartCol)}3`);
            m2.value = meta.currency ? `العملة: ${meta.currency}` : department;
            m2.font = { name: FONT_NAME, size: 9, color: { argb: PALETTE.muted } };
            m2.alignment = { horizontal: 'left', vertical: 'middle' };

            ws.mergeCells(`${colLetter(rightStartCol)}4:${lastCol}4`);
            const m3 = ws.getCell(`${colLetter(rightStartCol)}4`);
            m3.value = `إصدار النظام: مدارك الذكي`;
            m3.font = { name: FONT_NAME, size: 8.5, color: { argb: PALETTE.subtle } };
            m3.alignment = { horizontal: 'left', vertical: 'middle' };
        }

        // Bottom rule under header
        for (let c = 1; c <= colCount; c++) {
            ws.getCell(4, c).border = { bottom: { style: 'medium', color: { argb: accentColor } } };
        }

        // Embed Logo cleanly inside header area
        if (logoId !== null) {
            ws.addImage(logoId, {
                tl: { col: Math.max(0, rightStartCol - 1.05), row: 1.05 },
                ext: { width: 52, height: 52 },
            });
        }

        // Row 5 spacer
        ws.getRow(5).height = 8;

        // ── Optional KPI Strip (Rows 6-7 on primary sheet) ──
        if (hasKpis) {
            const kpis = payload.kpis;
            ws.getRow(6).height = 20;
            ws.getRow(7).height = 24;
            const span = Math.max(1, Math.floor(colCount / kpis.length));
            let startC = 1;
            kpis.forEach((kpi, idx) => {
                const endC = idx === kpis.length - 1 ? colCount : Math.min(colCount, startC + span - 1);
                if (startC > colCount) return;
                const st = toneStyle(kpi.tone || 'brand');
                if (endC > startC) {
                    ws.mergeCells(6, startC, 6, endC);
                    ws.mergeCells(7, startC, 7, endC);
                }
                const lblCell = ws.getCell(6, startC);
                lblCell.value = kpi.label;
                lblCell.font = { name: FONT_NAME, size: 8.5, bold: true, color: { argb: PALETTE.muted } };
                lblCell.alignment = { horizontal: 'center', vertical: 'middle' };
                lblCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: st.bg } };

                const valCell = ws.getCell(7, startC);
                valCell.value = kpi.value;
                valCell.font = { name: FONT_NAME, size: 12, bold: true, color: { argb: st.fg } };
                valCell.alignment = { horizontal: 'center', vertical: 'middle' };
                valCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: st.bg } };

                for (let c = startC; c <= endC; c++) {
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
                startC = endC + 1;
            });
        }

        // ── Table Header Row ──
        const hr = ws.getRow(headerRowNum);
        hr.height = 28;
        columns.forEach((col, i) => {
            const cell = hr.getCell(i + 1);
            cell.value = col.header;
            cell.font = { name: FONT_NAME, size: 9.5, bold: true, color: { argb: PALETTE.white } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.deepOlive } };
            cell.alignment = { horizontal: col.align || 'center', vertical: 'middle', wrapText: true };
            cell.border = allBorders(PALETTE.deepOlive);
        });

        // AutoFilter on flat sheets only (Excel handles AutoFilter best without group banners)
        const hasGroups = Array.isArray(sheetDef.groups) && sheetDef.groups.length > 0;
        if (!hasGroups) {
            ws.autoFilter = {
                from: { row: headerRowNum, column: 1 },
                to: { row: headerRowNum, column: colCount },
            };
        }

        // Track widths for auto-fit
        const maxLens = columns.map((c) => estimateTextWidth(c.header) + 3);
        const keyToColIdx = {};
        columns.forEach((c, i) => { keyToColIdx[c.key] = i + 1; });

        let curRow = headerRowNum + 1;
        const dataStartRow = curRow;
        const subtotalRowNums = [];

        const writeDataRow = (rowObj, zebraIdx) => {
            const excelRow = ws.getRow(curRow);
            const rowTone = rowObj._rowTone || null;
            const cellTones = rowObj._cellTones || {};
            const defaultBg = rowTone
                ? toneStyle(rowTone).bg
                : (zebraIdx % 2 === 1 ? PALETTE.oliveZebra : PALETTE.white);
            const defaultFg = rowTone ? toneStyle(rowTone).fg : PALETTE.ink;

            columns.forEach((col, i) => {
                const cell = excelRow.getCell(i + 1);
                const val = rowObj[col.key];
                formatCellValueAndFormat(cell, val, col.type);
                maxLens[i] = Math.max(maxLens[i], estimateTextWidth(cell.value));

                cell.font = {
                    name: FONT_NAME,
                    size: 9.2,
                    bold: rowTone === 'danger' || col.key === 'student' || col.key === 'route',
                    color: { argb: defaultFg },
                };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: defaultBg } };
                cell.alignment = {
                    horizontal: col.align || 'right',
                    vertical: 'middle',
                    wrapText: true,
                };
                cell.border = allBorders(PALETTE.oliveBorder);

                if (cellTones[col.key]) {
                    applyCellTone(cell, cellTones[col.key], col.type === 'badge');
                }
            });
            excelRow.height = 21;
            curRow++;
        };

        if (hasGroups) {
            sheetDef.groups.forEach((group) => {
                // Group banner row
                const gr = ws.getRow(curRow);
                gr.height = 22;
                ws.mergeCells(curRow, 1, curRow, colCount);
                const gCell = gr.getCell(1);
                gCell.value = group.title;
                gCell.font = { name: FONT_NAME, size: 10, bold: true, color: { argb: PALETTE.deepOlive } };
                gCell.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
                for (let c = 1; c <= colCount; c++) {
                    gr.getCell(c).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveTint } };
                    gr.getCell(c).border = {
                        top: thinBorder(PALETTE.oliveBorder),
                        bottom: thinBorder(PALETTE.oliveBorder),
                        right: c === 1 ? { style: 'medium', color: { argb: PALETTE.deepOlive } } : thinBorder(PALETTE.oliveBorder),
                        left: thinBorder(PALETTE.oliveBorder),
                    };
                }
                curRow++;

                const groupStart = curRow;
                (group.rows || []).forEach((rObj, idx) => writeDataRow(rObj, idx));
                const groupEnd = curRow - 1;

                // Group subtotal row with live SUM formulas
                if (groupEnd >= groupStart && columns.some((c) => c.sum)) {
                    const sr = ws.getRow(curRow);
                    sr.height = 22;
                    subtotalRowNums.push(curRow);
                    const firstSumCol = Math.min(...columns.map((c, i) => (c.sum ? i + 1 : 999)));
                    if (firstSumCol > 1) {
                        ws.mergeCells(curRow, 1, curRow, firstSumCol - 1);
                        const lbl = sr.getCell(1);
                        lbl.value = group.subtotalLabel || 'إجمالي المجموعة';
                        lbl.alignment = { horizontal: 'left', vertical: 'middle' };
                    }
                    columns.forEach((col, i) => {
                        const c = i + 1;
                        const cell = sr.getCell(c);
                        cell.font = { name: FONT_NAME, size: 9.5, bold: true, color: { argb: PALETTE.deepOlive } };
                        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveSoft } };
                        cell.border = {
                            top: { style: 'thin', color: { argb: PALETTE.olivePrimary } },
                            bottom: thinBorder(PALETTE.oliveBorder),
                            left: thinBorder(PALETTE.oliveBorder),
                            right: thinBorder(PALETTE.oliveBorder),
                        };
                        if (col.sum) {
                            const letter = colLetter(c);
                            cell.value = { formula: `SUM(${letter}${groupStart}:${letter}${groupEnd})` };
                            cell.numFmt = col.type === 'currency' ? '#,##0.00' : '#,##0';
                            cell.alignment = { horizontal: col.align || 'left', vertical: 'middle' };
                        }
                    });
                    curRow++;
                }
            });
        } else {
            const rows = sheetDef.rows || [];
            if (rows.length === 0) {
                ws.mergeCells(curRow, 1, curRow, colCount);
                const empty = ws.getCell(curRow, 1);
                empty.value = 'لا توجد بيانات مطابقة للتصفية';
                empty.font = { name: FONT_NAME, size: 10, italic: true, color: { argb: PALETTE.subtle } };
                empty.alignment = { horizontal: 'center', vertical: 'middle' };
                ws.getRow(curRow).height = 28;
                curRow++;
            } else {
                rows.forEach((rObj, idx) => writeDataRow(rObj, idx));
            }
        }

        const dataEndRow = curRow - 1;

        // ── Grand Totals Row with Live Excel Formulas ──
        if (sheetDef.totals && dataEndRow >= dataStartRow) {
            const totals = sheetDef.totals;
            const formulas = totals.formulas || {};
            const tr = ws.getRow(curRow);
            tr.height = 25;

            const formulaCols = Object.keys(formulas).map((k) => keyToColIdx[k]).filter(Boolean);
            const firstFormulaCol = formulaCols.length > 0 ? Math.min(...formulaCols) : colCount + 1;

            if (firstFormulaCol > 1) {
                ws.mergeCells(curRow, 1, curRow, firstFormulaCol - 1);
                const tLbl = tr.getCell(1);
                tLbl.value = totals.label || 'الإجمالي العام';
                tLbl.alignment = { horizontal: 'left', vertical: 'middle' };
            }

            for (let c = 1; c <= colCount; c++) {
                const cell = tr.getCell(c);
                cell.font = { name: FONT_NAME, size: 10, bold: true, color: { argb: PALETTE.deepOlive } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveTint } };
                cell.border = {
                    top: { style: 'medium', color: { argb: PALETTE.oliveDark } },
                    bottom: { style: 'medium', color: { argb: accentColor } },
                    left: thinBorder(PALETTE.oliveBorder),
                    right: thinBorder(PALETTE.oliveBorder),
                };
            }

            columns.forEach((col, i) => {
                const spec = formulas[col.key];
                if (!spec) return;
                const c = i + 1;
                const letter = colLetter(c);
                const cell = tr.getCell(c);

                if (spec === 'sum') {
                    if (hasGroups && subtotalRowNums.length > 0) {
                        const refs = subtotalRowNums.map((rn) => `${letter}${rn}`).join(',');
                        cell.value = { formula: `SUM(${refs})` };
                    } else {
                        cell.value = { formula: `SUM(${letter}${dataStartRow}:${letter}${dataEndRow})` };
                    }
                    cell.numFmt = col.type === 'currency' ? '#,##0.00' : '#,##0';
                } else if (spec && typeof spec === 'object' && spec.type === 'ratio') {
                    const numLetter = colLetter(keyToColIdx[spec.numKey]);
                    const denLetter = colLetter(keyToColIdx[spec.denKey]);
                    cell.value = { formula: `IF(${denLetter}${curRow}>0,${numLetter}${curRow}/${denLetter}${curRow},0)` };
                    cell.numFmt = '0.0%';
                }
                cell.alignment = { horizontal: col.align || 'center', vertical: 'middle' };
            });

            curRow++;
        }

        // ── Auto-fit Column Widths ──
        columns.forEach((col, i) => {
            const suggested = Math.max(col.width || 12, Math.min(38, maxLens[i] + 3));
            ws.getColumn(i + 1).width = Math.max(7, suggested);
        });

        // ── Signature Block ──
        const sigs = Array.isArray(payload.signatures) ? payload.signatures : [];
        if (sigs.length > 0) {
            curRow += 1;
            const span = Math.max(1, Math.floor(colCount / sigs.length));
            let sCol = 1;
            ws.getRow(curRow).height = 20;
            ws.getRow(curRow + 1).height = 26;
            sigs.forEach((sigTitle, idx) => {
                const eCol = idx === sigs.length - 1 ? colCount : Math.min(colCount, sCol + span - 1);
                if (sCol > colCount) return;
                if (eCol > sCol) {
                    ws.mergeCells(curRow, sCol, curRow, eCol);
                    ws.mergeCells(curRow + 1, sCol, curRow + 1, eCol);
                }
                const titleC = ws.getCell(curRow, sCol);
                titleC.value = sigTitle;
                titleC.font = { name: FONT_NAME, size: 9, bold: true, color: { argb: PALETTE.deepOlive } };
                titleC.alignment = { horizontal: 'center', vertical: 'middle' };
                titleC.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: PALETTE.oliveZebra } };

                const lineC = ws.getCell(curRow + 1, sCol);
                lineC.value = '................................';
                lineC.font = { name: FONT_NAME, size: 9, color: { argb: PALETTE.subtle } };
                lineC.alignment = { horizontal: 'center', vertical: 'bottom' };

                for (let c = sCol; c <= eCol; c++) {
                    ws.getCell(curRow, c).border = { top: thinBorder(PALETTE.oliveBorder), left: thinBorder(PALETTE.oliveBorder), right: thinBorder(PALETTE.oliveBorder), bottom: thinBorder(PALETTE.oliveBorder) };
                    ws.getCell(curRow + 1, c).border = { left: thinBorder(PALETTE.oliveBorder), right: thinBorder(PALETTE.oliveBorder), bottom: thinBorder(PALETTE.oliveBorder) };
                }
                sCol = eCol + 1;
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

export async function exportTransportExcel(reportKey, params = {}) {
    const cleanParams = Object.fromEntries(
        Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')
    );

    const url = route('transport.reports.excel-data', { report: reportKey, ...cleanParams });
    const [{ data: payload }, ExcelJSModule, fileSaverModule] = await Promise.all([
        axios.get(url),
        import('exceljs'),
        import('file-saver'),
    ]);

    const ExcelJS = ExcelJSModule.default || ExcelJSModule;
    const saveAs = fileSaverModule.saveAs || fileSaverModule.default?.saveAs || fileSaverModule.default;
    const logoBase64 = await fetchLogoBase64(payload?.meta?.logo_url || '/images/logo.png');

    const workbook = await buildTransportWorkbook(payload, { ExcelJS, logoBase64 });
    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    const filename = `${payload.filename || `transport_${reportKey}`}.xlsx`;
    saveAs(blob, filename);
    return filename;
}
