import React, { useState, useRef, useEffect } from 'react';
import { Head, Link, usePage, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import FlatpickrInput from '@/Components/FlatpickrInput';
import SelectInput from '@/Components/SelectInput';
import ExcelJS from 'exceljs';
import Swal from 'sweetalert2';
import { 
    Search, Plus, Filter, Mail, Building, ShieldCheck,
    MoreVertical, Edit2, Trash2, X, Check, Users, Calendar, 
    AlertTriangle, LayoutGrid, List, Download, Printer, RotateCcw,
    ArrowUpDown, ArrowUp, ArrowDown, UserCheck, UserX, CheckCircle2,
    XCircle, ChevronDown, ArrowUpRight, ArrowDownRight, Upload, KeyRound, MessageCircle
} from 'lucide-react';
import ImportModal from './Components/ImportModal';
import ResetPasswordModal from './Components/ResetPasswordModal';
import CredentialsPrintModal from './Components/CredentialsPrintModal';
import BulkAssignModal from './Components/BulkAssignModal';
import BulkResetPasswordModal from './Components/BulkResetPasswordModal';
import BulkResetAllPasswordsModal from './Components/BulkResetAllPasswordsModal';
import BulkCredentialsPrintModal from './Components/BulkCredentialsPrintModal';
import BulkWhatsAppModal from './Components/BulkWhatsAppModal';
import { Link as InertiaLink } from '@inertiajs/react';

// ─── Action Menu ──────────────────────────────────────────────────────────────
function ActionMenu({ emp, onOpenPrint, onOpenResetPassword }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    useEffect(() => {
        const h = (e) => { if (ref.current && !ref.current.contains(e.target)) setOpen(false); };
        document.addEventListener('mousedown', h);
        return () => document.removeEventListener('mousedown', h);
    }, []);

    return (
        <div ref={ref} className="relative">
            <button onClick={(e) => { e.stopPropagation(); setOpen(!open); }}
                className="text-slate-400 hover:text-primary-600 dark:hover:text-primary-400 p-2 rounded-xl hover:bg-primary-50/70 dark:hover:bg-primary-500/10 transition-colors inline-flex border border-transparent">
                <MoreVertical size={18} />
            </button>
            {open && (
                <div className="absolute left-0 top-full mt-1.5 w-48 bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl rounded-2xl shadow-xl border border-slate-100 dark:border-slate-800 z-20 overflow-hidden animate-slide-down">
                    <button
                        type="button"
                        onClick={(e) => { e.stopPropagation(); setOpen(false); onOpenPrint(emp); }}
                        className="w-full flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-850 transition-colors text-right"
                    >
                        <Printer size={14} className="text-indigo-500" /> طباعة بيانات الدخول
                    </button>
                    <button
                        type="button"
                        onClick={(e) => { e.stopPropagation(); setOpen(false); onOpenResetPassword(emp); }}
                        className="w-full flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-850 transition-colors text-right"
                    >
                        <RotateCcw size={14} className="text-emerald-500" /> إعادة تعيين كلمة المرور
                    </button>
                    <div className="border-t border-slate-100 dark:border-slate-800 my-1"></div>
                    <Link href={route('hr.employees.edit', emp.id)} className="w-full flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-850 transition-colors text-right">
                        <Edit2 size={14} className="text-primary-500" /> تعديل البيانات
                    </Link>
                    <Link href={route('hr.leaves', { employee_id: emp.id })} className="w-full flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-850 transition-colors text-right">
                        <Calendar size={14} className="text-amber-500" /> سجل الإجازات
                    </Link>
                    <Link href={route('hr.employees.destroy', emp.id)} method="delete" as="button" className="w-full flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-accent-600 dark:text-accent-400 hover:bg-accent-50 dark:hover:bg-accent-500/10 transition-colors text-right">
                        <Trash2 size={14} /> حذف الموظف
                    </Link>
                </div>

            )}
        </div>
    );
}

// ─── Pagination ───────────────────────────────────────────────────────────────
function Pagination({ data }) {
    if (!data || data.last_page <= 1) return null;
    return (
        <div className="px-6 py-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/30 dark:bg-slate-900/30 flex-wrap gap-3">
            <p className="text-xs text-slate-500 dark:text-slate-400 font-medium font-sans">
                عرض {data.from ?? 0} إلى {data.to ?? 0} من أصل {data.total} موظف
            </p>
            <div className="flex items-center gap-1.5 flex-wrap font-sans" dir="ltr">
                {data.links.map((link, i) => (
                    <button key={i} disabled={!link.url || link.active}
                        onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true })}
                        className={`px-3.5 py-2 text-xs font-bold rounded-xl border transition-all duration-200 ${
                            link.active
                                ? 'bg-primary-500 text-white border-primary-500 shadow-sm dark:bg-primary-600 dark:border-primary-600'
                                : link.url
                                    ? 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-850 hover:text-primary-600 dark:hover:text-primary-400'
                                    : 'bg-white dark:bg-slate-950 text-slate-300 dark:text-slate-650 border-slate-100 dark:border-slate-850/50 cursor-not-allowed'
                        }`}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
            </div>
        </div>
    );
}

// ─── Main ─────────────────────────────────────────────────────────────────────
export default function EmployeesIndex({ employees, stats, departments, jobGrades, managerCandidates = [], filters }) {
    const { flash, logo_url, reportDesign, canManageCredentials } = usePage().props;
    
    // Safety check for filters properties
    const getFilterVal = (key, fallback = '') => {
        if (!filters || Array.isArray(filters)) return fallback;
        const val = filters[key];
        return typeof val === 'string' || typeof val === 'number' ? String(val) : fallback;
    };

    const [searchValue, setSearch] = useState(getFilterVal('search'));
    const [deptFilter, setDeptFilter] = useState(getFilterVal('department_id'));
    const [gradeFilter, setGradeFilter] = useState(getFilterVal('job_grade_id'));
    const [statusValue, setStatusValue] = useState(getFilterVal('status', 'all'));
    const [hireDateStart, setHireDateStart] = useState(getFilterVal('hire_date_start'));
    const [hireDateEnd, setHireDateEnd] = useState(getFilterVal('hire_date_end'));
    const [sortBy, setSortBy] = useState(getFilterVal('sort_by', 'hire_date'));
    const [sortDir, setSortDir] = useState(getFilterVal('sort_dir', 'desc'));

    const [viewMode, setViewMode] = useState('table'); // 'table' or 'grid'
    const [showFilters, setShowFilters] = useState(false);
    const [showImportModal, setShowImportModal] = useState(false);
    const [resetPasswordEmployee, setResetPasswordEmployee] = useState(null);
    const [printCredentialsData, setPrintCredentialsData] = useState(null);
    const [isQuickResetting, setIsQuickResetting] = useState(false);
    const [selectedIds, setSelectedIds] = useState([]);
    const [lastSelectedId, setLastSelectedId] = useState(null);
    const [showBulkAssignModal, setShowBulkAssignModal] = useState(false);
    const [showBulkResetModal, setShowBulkResetModal] = useState(false);
    const [showBulkResetAllModal, setShowBulkResetAllModal] = useState(false);
    const [showBulkWhatsAppModal, setShowBulkWhatsAppModal] = useState(false);
    const [bulkPrintCredentials, setBulkPrintCredentials] = useState(null);
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const headerCheckboxRef = useRef(null);
    const lastFlashKeyRef = useRef(null);
    const lastBulkFlashKeyRef = useRef(null);
    const searchInputRef = useRef(null);
    const isFirstRender = useRef(true);

    // Column visibility toggle states
    const [visibleColumns, setVisibleColumns] = useState({
        employee: true,
        email: true,
        details: true,
        hire_date: true,
        status: true,
        actions: true
    });
    const [showColumnToggle, setShowColumnToggle] = useState(false);
    const columnToggleRef = useRef(null);

    useEffect(() => {
        const handleClickOutside = (e) => {
            if (columnToggleRef.current && !columnToggleRef.current.contains(e.target)) {
                setShowColumnToggle(false);
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    // Check for bulk generated credentials flash message
    useEffect(() => {
        const bulkCreds = flash?.bulk_generated_credentials;
        if (!bulkCreds || !Array.isArray(bulkCreds.items) || bulkCreds.items.length === 0) return;
        const flashKey = bulkCreds.issued_at || JSON.stringify(bulkCreds);
        if (lastBulkFlashKeyRef.current === flashKey) return;
        lastBulkFlashKeyRef.current = flashKey;
        setBulkPrintCredentials(bulkCreds.items);
    }, [flash?.bulk_generated_credentials]);

    // Check for generated credentials flash message
    useEffect(() => {
        const creds = flash?.generated_credentials;
        if (!creds) return;
        const flashKey = creds.issued_at || JSON.stringify(creds);
        if (lastFlashKeyRef.current === flashKey) return;
        lastFlashKeyRef.current = flashKey;
        setPrintCredentialsData(creds);
    }, [flash?.generated_credentials]);

    useEffect(() => {
        if (flash?.success && typeof flash.success === 'string' && flash.success.includes('من الموظفين بنجاح')) {
            Swal.fire({
                title: 'تمت العملية بنجاح!',
                text: flash.success,
                icon: 'success',
                showCancelButton: true,
                confirmButtonText: 'طباعة بطاقات الدخول PDF الآن',
                cancelButtonText: 'إغلاق',
                confirmButtonColor: '#4f46e5',
            }).then((result) => {
                if (result.isConfirmed) {
                    handleDownloadCredentialsPdf();
                }
            });
        }
    }, [flash?.success]);

    const openPrintForEmployee = (emp) => {
        setPrintCredentialsData({
            action: 'view',
            employee_id: emp.id,
            name: emp.name,
            username: emp.username,
            password: emp.login_password || null,
            phone: emp.phone || '',
            branch: emp.branch || '—',
            department: emp.department || 'غير محدد',
            jobGrade: emp.jobGrade || 'غير محدد',
            job_title: emp.job_title || '',
            role: emp.role || '—',
            must_change_password: Boolean(emp.must_change_password),
            revoked_tokens: false,
        });
    };

    const handleQuickResetFromPrint = (employeeId) => {
        if (!employeeId) return;
        router.post(
            route('hr.employees.reset-password', employeeId),
            {
                mode: 'auto',
                style: 'digits',
                must_change_password: false,
                revoke_tokens: false,
                open_print_modal: true,
            },
            {
                preserveScroll: true,
                onStart: () => setIsQuickResetting(true),
                onFinish: () => setIsQuickResetting(false),
            }
        );
    };

    const handleOpenResetFromPrint = (employeeId) => {
        const matched = (employees?.data ?? []).find((item) => item.id === employeeId);
        const targetEmployee = matched || (printCredentialsData ? {
            id: printCredentialsData.employee_id,
            name: printCredentialsData.name,
            username: printCredentialsData.username,
            department: printCredentialsData.department,
            jobGrade: printCredentialsData.jobGrade,
            is_active: true,
            must_change_password: printCredentialsData.must_change_password,
            avatar: `https://ui-avatars.com/api/?name=${encodeURIComponent(printCredentialsData.name || 'U')}&background=5b8a2d&color=fff&bold=true`,
        } : null);

        setPrintCredentialsData(null);
        if (targetEmployee) {
            setResetPasswordEmployee(targetEmployee);
        }
    };


    // Keyboard Shortcut (/) to focus search
    useEffect(() => {
        const handleKeyDown = (e) => {
            if (e.key === '/' && document.activeElement !== searchInputRef.current) {
                const target = e.target;
                if (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable) {
                    return;
                }
                e.preventDefault();
                searchInputRef.current?.focus();
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    const applyFilters = (updates) => {
        const params = {
            search: updates.hasOwnProperty('search') ? updates.search : searchValue,
            department_id: updates.hasOwnProperty('department_id') ? updates.department_id : deptFilter,
            job_grade_id: updates.hasOwnProperty('job_grade_id') ? updates.job_grade_id : gradeFilter,
            status: updates.hasOwnProperty('status') ? updates.status : statusValue,
            hire_date_start: updates.hasOwnProperty('hire_date_start') ? updates.hire_date_start : hireDateStart,
            hire_date_end: updates.hasOwnProperty('hire_date_end') ? updates.hire_date_end : hireDateEnd,
            sort_by: updates.hasOwnProperty('sort_by') ? updates.sort_by : sortBy,
            sort_dir: updates.hasOwnProperty('sort_dir') ? updates.sort_dir : sortDir,
        };

        // Clean empty parameters
        Object.keys(params).forEach(key => {
            if (params[key] === '' || params[key] === null || params[key] === undefined || (key === 'status' && params[key] === 'all')) {
                delete params[key];
            }
        });

        router.get(route('hr.employees'), params, { preserveState: true, replace: true });
    };

    // Debounce for input fields (search, hire_date_start, hire_date_end)
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const delay = setTimeout(() => {
            applyFilters({});
        }, 400);
        return () => clearTimeout(delay);
    }, [searchValue, hireDateStart, hireDateEnd]);

    const handleDeptChange = (val) => {
        setDeptFilter(val);
        applyFilters({ department_id: val });
    };

    const handleGradeChange = (val) => {
        setGradeFilter(val);
        applyFilters({ job_grade_id: val });
    };

    const handleStatusChange = (val) => {
        setStatusValue(val);
        applyFilters({ status: val });
    };

    const handleSort = (field) => {
        const isAsc = sortBy === field && sortDir === 'asc';
        const newDir = isAsc ? 'desc' : 'asc';
        setSortBy(field);
        setSortDir(newDir);
        applyFilters({ sort_by: field, sort_dir: newDir });
    };

    const resetAllFilters = () => {
        setSearch('');
        setDeptFilter('');
        setGradeFilter('');
        setStatusValue('all');
        setHireDateStart('');
        setHireDateEnd('');
        setSortBy('hire_date');
        setSortDir('desc');
        router.get(route('hr.employees'), {}, { preserveState: true, replace: true });
    };

    const toggleStatus = (emp) => {
        router.patch(route('hr.employees.quick-update', emp.id), {
            is_active: !emp.is_active
        }, { preserveScroll: true });
    };

    const [isExporting, setIsExporting] = useState(false);

    const exportToExcel = async (targetList = null) => {
        const rowsToExport = Array.isArray(targetList) && targetList.length > 0 ? targetList : empData;
        if (rowsToExport.length === 0) return;

        setIsExporting(true);
        try {
            const workbook = new ExcelJS.Workbook();
            const sheet = workbook.addWorksheet('دليل الموظفين', {
                views: [{ rightToLeft: true, state: 'frozen', ySplit: 9 }],
                pageSetup: {
                    paperSize: 9,
                    orientation: 'landscape',
                    fitToPage: true,
                    fitToWidth: 1,
                    fitToHeight: 0,
                    margins: { left: 0.25, right: 0.25, top: 0.75, bottom: 0.75, header: 0.3, footer: 0.3 }
                },
                headerFooter: {
                    oddFooter: '&Rتاريخ الطباعة: &D &T&Cالصفحة &P من &N&Lمدارس القيم الأهلية - إدارة النظام',
                    evenFooter: '&Rتاريخ الطباعة: &D &T&Cالصفحة &P من &N&Lمدارس القيم الأهلية - إدارة النظام'
                }
            });

            // Logo Fetching
            let logoId = null;
            const logoPath = logo_url || '/images/logo.png';
            const getLogoBase64 = async (url) => {
                try {
                    const response = await fetch(url);
                    if (response.ok) {
                        const blob = await response.blob();
                        if (blob.type.startsWith('image/')) {
                            const reader = new FileReader();
                            return await new Promise((resolve) => {
                                reader.readAsDataURL(blob);
                                reader.onloadend = () => resolve(reader.result);
                            });
                        }
                    }
                } catch (e) {}
                return new Promise((resolve) => {
                    const img = new Image();
                    img.crossOrigin = 'Anonymous';
                    img.onload = () => {
                        const canvas = document.createElement('canvas');
                        canvas.width = img.width;
                        canvas.height = img.height;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0);
                        resolve(canvas.toDataURL('image/png'));
                    };
                    img.onerror = () => resolve(null);
                    img.src = url;
                });
            };

            const base64Clean = await getLogoBase64(logoPath);
            if (base64Clean) {
                logoId = workbook.addImage({ base64: base64Clean, extension: 'png' });
            }

            // Columns layout matching header below
            sheet.columns = [
                { width: 15 }, // ID
                { width: 40 }, // Name
                { width: 25 }, // Email/Username
                { width: 25 }, // Dept
                { width: 20 }, // Grade
                { width: 20 }, // Hire Date
                { width: 15 }  // Status
            ];

            sheet.getRow(1).height = 10;
            sheet.mergeCells('A1:G1');
            sheet.getCell('A1').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF6B9B37' } };

            sheet.getRow(2).height = 35;
            sheet.getRow(3).height = 25;
            sheet.getRow(4).height = 20;

            if (logoId !== null) {
                sheet.addImage(logoId, { tl: { col: 3.3, row: 1.1 }, ext: { width: 85, height: 85 } });
            }

            sheet.mergeCells('A2:C2');
            const titleCell = sheet.getCell('A2');
            titleCell.value = 'مدارس القيم الأهلية';
            titleCell.font = { name: 'Segoe UI', size: 24, bold: true, color: { argb: 'FF6B9B37' } }; 
            titleCell.alignment = { horizontal: 'right', vertical: 'middle' };

            sheet.mergeCells('A3:C3');
            const enTitleCell = sheet.getCell('A3');
            enTitleCell.value = 'AL QIYAM CIVEL SCHOOLS';
            enTitleCell.font = { name: 'Segoe UI', size: 18, bold: true, color: { argb: 'FF6B9B37' } }; 
            enTitleCell.alignment = { horizontal: 'right', vertical: 'middle' };

            sheet.mergeCells('A4:C4');
            const subTitleCell = sheet.getCell('A4');
            subTitleCell.value = 'النظام الإداري - دليل الموظفين';
            subTitleCell.font = { name: 'Segoe UI', size: 12, bold: true, color: { argb: 'FFE32636' } }; 
            subTitleCell.alignment = { horizontal: 'right', vertical: 'middle' };

            sheet.mergeCells('E2:G2');
            const meta1Cell = sheet.getCell('E2');
            meta1Cell.value = 'نوع التقرير: كشف الموظفين';
            meta1Cell.font = { size: 10, color: { argb: 'FF64748B' }, name: 'Segoe UI' };
            meta1Cell.alignment = { vertical: 'middle', horizontal: 'left', wrapText: true };

            const exportDate = new Date().toLocaleString('ar-EG');
            sheet.mergeCells('E3:G3');
            const meta2Cell = sheet.getCell('E3');
            meta2Cell.value = `تاريخ التصدير: ${exportDate}`;
            meta2Cell.font = { size: 10, color: { argb: 'FF64748B' }, name: 'Segoe UI' };
            meta2Cell.alignment = { vertical: 'middle', horizontal: 'left', wrapText: true };

            sheet.mergeCells('E4:G4');
            const meta3Cell = sheet.getCell('E4');
            meta3Cell.value = 'حالة التقرير: معتمد ✔';
            meta3Cell.font = { size: 11, bold: true, color: { argb: 'FF6B9B37' }, name: 'Segoe UI' };
            meta3Cell.alignment = { vertical: 'middle', horizontal: 'left', wrapText: true };

            sheet.getRow(5).height = 15;

            sheet.getRow(7).height = 30;
            sheet.mergeCells('A7:G7');
            const statsCell = sheet.getCell('A7');
            statsCell.value = `📊 إجمالي الموظفين: ${stats?.total || 0}   |   ✅ النشطون: ${stats?.active || 0}   |   ⚠️ المعطلون: ${stats?.inactive || 0}`;
            statsCell.font = { size: 11, bold: true, color: { argb: 'FF437020' }, name: 'Segoe UI' };
            statsCell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            statsCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF0F7EB' } };
            statsCell.border = { top: { style: 'medium', color: { argb: 'FF96CF75' } }, bottom: { style: 'medium', color: { argb: 'FF96CF75' } }, left: { style: 'medium', color: { argb: 'FF96CF75' } }, right: { style: 'medium', color: { argb: 'FF96CF75' } } };

            sheet.getRow(8).height = 10;

            const headerRow = sheet.addRow(["الرقم الوظيفي", "اسم الموظف", "البريد الإلكتروني", "القسم", "الدرجة الوظيفية", "تاريخ التعيين", "الحالة"]);
            headerRow.height = 30;
            headerRow.eachCell((cell) => {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF6B9B37' } };
                cell.font = { name: 'Segoe UI', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
                cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                cell.border = { top: { style: 'thin', color: { argb: 'FFFFFFFF' } }, left: { style: 'thin', color: { argb: 'FFFFFFFF' } }, bottom: { style: 'thin', color: { argb: 'FFFFFFFF' } }, right: { style: 'thin', color: { argb: 'FFFFFFFF' } } };
            });

            rowsToExport.forEach((emp, index) => {
                const row = sheet.addRow([
                    emp.id || index + 1,
                    emp.name,
                    `${emp.username}@school.com`,
                    emp.department || '-',
                    emp.jobGrade || '-',
                    emp.hire_date || '-',
                    emp.is_active ? 'نشط' : 'معطل'
                ]);

                row.height = 35;
                row.eachCell((cell, colNumber) => {
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                    cell.font = { name: 'Segoe UI', size: 10, color: { argb: 'FF212529' } };
                    cell.border = { bottom: { style: 'thin', color: { argb: 'FFDEE2E6' } }, left: { style: 'thin', color: { argb: 'FFDEE2E6' } }, right: { style: 'thin', color: { argb: 'FFDEE2E6' } } };
                    
                    if (colNumber === 1 && typeof cell.value === 'number') {
                        cell.numFmt = '0000';
                        cell.font = { name: 'Segoe UI', size: 11, bold: true, color: { argb: 'FF475569' } };
                    }
                });

                if (index % 2 === 0) {
                    row.eachCell(cell => cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF9FCF7' } });
                }

                const statusCell = row.getCell(7);
                if (emp.is_active) {
                    statusCell.font = { color: { argb: 'FF558A2A' }, bold: true, name: 'Segoe UI', size: 10 };
                    statusCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDCEFD1' } };
                } else {
                    statusCell.font = { color: { argb: 'FFCC2B2B' }, bold: true, name: 'Segoe UI', size: 10 };
                    statusCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF2F2' } };
                }
            });

            sheet.autoFilter = `A9:G${9 + rowsToExport.length}`;
            await sheet.protect('', { selectLockedCells: true, selectUnlockedCells: true, autoFilter: true, sort: true, formatCells: true, formatColumns: true, formatRows: true });

            const buffer = await workbook.xlsx.writeBuffer();
            const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
            const url = window.URL.createObjectURL(blob);
            const link = document.createElement("a");
            link.setAttribute("href", url);
            link.setAttribute("download", `employees_report_${new Date().toISOString().slice(0, 10)}.xlsx`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.URL.revokeObjectURL(url);
        } catch (error) {
            console.error("Export failed:", error);
            alert("حدث خطأ أثناء التصدير.");
        } finally {
            setIsExporting(false);
        }
    };

    const handlePrint = () => {
        window.print();
    };

    const handleDownloadCredentialsPdf = () => {
        const params = new URLSearchParams({
            search: searchValue || '',
            department_id: deptFilter || '',
            job_grade_id: gradeFilter || '',
            status: statusValue || 'all',
            hire_date_start: hireDateStart || '',
            hire_date_end: hireDateEnd || '',
            sort_by: sortBy || 'hire_date',
            sort_dir: sortDir || 'desc',
        });

        window.location.href = route('hr.employees.credentials-pdf') + '?' + params.toString();
    };

    const handleBulkResetAllPasswords = () => {
        setShowBulkResetAllModal(true);
    };

    const empData = employees?.data ?? [];
    const pageEmployeeIds = empData.map((e) => e.id);
    const selectedEmployees = empData.filter((e) => selectedIds.includes(e.id));
    const allPageSelected = empData.length > 0 && pageEmployeeIds.every((id) => selectedIds.includes(id));
    const somePageSelected = pageEmployeeIds.some((id) => selectedIds.includes(id));

    useEffect(() => {
        if (headerCheckboxRef.current) {
            headerCheckboxRef.current.indeterminate = somePageSelected && !allPageSelected;
        }
    }, [somePageSelected, allPageSelected]);

    // Drop IDs that are no longer on the current page when pagination/filters change
    useEffect(() => {
        setSelectedIds((prev) => prev.filter((id) => pageEmployeeIds.includes(id)));
    }, [employees?.current_page, employees?.total, empData.length]);

    // Escape key clears selection when no modal is open
    useEffect(() => {
        const onKeyDown = (e) => {
            if (
                e.key === 'Escape' &&
                selectedIds.length > 0 &&
                !showImportModal &&
                !resetPasswordEmployee &&
                !printCredentialsData &&
                !showBulkAssignModal &&
                !showBulkResetModal &&
                !showBulkResetAllModal &&
                !showBulkWhatsAppModal &&
                !bulkPrintCredentials
            ) {
                setSelectedIds([]);
                setLastSelectedId(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [selectedIds.length, showImportModal, resetPasswordEmployee, printCredentialsData, showBulkAssignModal, showBulkResetModal, showBulkResetAllModal, showBulkWhatsAppModal, bulkPrintCredentials]);

    const toggleSelectOne = (empId, event) => {
        if (event?.shiftKey && lastSelectedId !== null && lastSelectedId !== empId) {
            const startIdx = pageEmployeeIds.indexOf(lastSelectedId);
            const endIdx = pageEmployeeIds.indexOf(empId);
            if (startIdx !== -1 && endIdx !== -1) {
                const [from, to] = startIdx < endIdx ? [startIdx, endIdx] : [endIdx, startIdx];
                const rangeIds = pageEmployeeIds.slice(from, to + 1);
                setSelectedIds((prev) => [...new Set([...prev, ...rangeIds])]);
                setLastSelectedId(empId);
                return;
            }
        }

        setSelectedIds((prev) =>
            prev.includes(empId) ? prev.filter((id) => id !== empId) : [...prev, empId]
        );
        setLastSelectedId(empId);
    };

    const toggleSelectAllPage = () => {
        if (allPageSelected) {
            setSelectedIds([]);
            setLastSelectedId(null);
        } else {
            setSelectedIds(pageEmployeeIds);
        }
    };

    const clearSelection = () => {
        setSelectedIds([]);
        setLastSelectedId(null);
    };

    const handleBulkStatus = (isActive) => {
        if (selectedIds.length === 0 || bulkProcessing) return;
        router.post(
            route('hr.employees.bulk-status'),
            { employee_ids: selectedIds, is_active: isActive },
            {
                preserveScroll: true,
                onStart: () => setBulkProcessing(true),
                onSuccess: () => clearSelection(),
                onFinish: () => setBulkProcessing(false),
            }
        );
    };

    const handleBulkDelete = async () => {
        if (selectedIds.length === 0 || bulkProcessing) return;
        const result = await Swal.fire({
            icon: 'warning',
            title: 'تأكيد الحذف الجماعي',
            html: `هل أنت متأكد من حذف <b>${selectedIds.length}</b> موظف محدد؟ لا يمكن التراجع عن هذا الإجراء.`,
            showCancelButton: true,
            confirmButtonText: 'نعم، حذف المحددين',
            cancelButtonText: 'إلغاء',
            confirmButtonColor: '#e11d48',
        });
        if (!result.isConfirmed) return;

        router.post(
            route('hr.employees.bulk-destroy'),
            { employee_ids: selectedIds },
            {
                preserveScroll: true,
                onStart: () => setBulkProcessing(true),
                onSuccess: () => clearSelection(),
                onFinish: () => setBulkProcessing(false),
            }
        );
    };

    const openBulkPrintCredentials = () => {
        if (selectedEmployees.length === 0) return;
        const items = selectedEmployees.map((emp) => ({
            employee_id: emp.id,
            name: emp.name,
            username: emp.username,
            password: emp.login_password || null,
            phone: emp.phone || '',
            branch: emp.branch || '—',
            department: emp.department || 'غير محدد',
            jobGrade: emp.jobGrade || 'غير محدد',
            job_title: emp.job_title || '',
            role: emp.role || '—',
            must_change_password: Boolean(emp.must_change_password),
        }));
        setBulkPrintCredentials(items);
    };

    const statCards = stats ? [
        {
            title: 'إجمالي الموظفين',
            value: stats.total ?? 0,
            icon: Users,
            color: 'primary',
            iconBg: 'bg-primary-50 text-primary-600 dark:bg-primary-950/20 dark:text-primary-400',
            progressWidth: '100%',
            progressColor: 'bg-gradient-to-r from-primary-400 to-primary-600',
            glowBg: 'bg-primary-500/5',
            hoverBorder: 'hover:border-primary-200 dark:hover:border-primary-800/30',
            topLineHover: 'group-hover:bg-primary-500/20',
            ringColor: 'border-primary-500/20',
            badgeClass: 'bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-400 border-primary-100/30 dark:border-primary-500/20',
            badgeIcon: <ArrowUpRight size={10} strokeWidth={3} />,
            badgeText: '100%',
            subText: 'من إجمالي موظفي المدرسة'
        },
        {
            title: 'الموظفون النشطون',
            value: stats.active ?? 0,
            icon: CheckCircle2,
            color: 'emerald',
            iconBg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/20 dark:text-emerald-400',
            progressWidth: stats.total > 0 ? `${((stats.active / stats.total) * 100).toFixed(1)}%` : '0%',
            progressColor: 'bg-gradient-to-r from-emerald-400 to-emerald-600',
            glowBg: 'bg-emerald-500/5',
            hoverBorder: 'hover:border-emerald-200 dark:hover:border-emerald-800/30',
            topLineHover: 'group-hover:bg-emerald-500/20',
            ringColor: 'border-emerald-500/20',
            badgeClass: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-100/30 dark:border-emerald-500/20',
            badgeIcon: <ArrowUpRight size={10} strokeWidth={3} />,
            badgeText: stats.total > 0 ? `${((stats.active / stats.total) * 100).toFixed(0)}%` : '0%',
            subText: 'نسبة الموظفين النشطين'
        },
        {
            title: 'الموظفون المعطلون',
            value: stats.inactive ?? 0,
            icon: XCircle,
            color: 'accent',
            iconBg: 'bg-accent-50 text-accent-600 dark:bg-accent-950/20 dark:text-accent-400',
            progressWidth: stats.total > 0 ? `${((stats.inactive / stats.total) * 100).toFixed(1)}%` : '0%',
            progressColor: 'bg-gradient-to-r from-accent-400 to-accent-600',
            glowBg: 'bg-accent-500/5',
            hoverBorder: 'hover:border-accent-200 dark:hover:border-accent-800/30',
            topLineHover: 'group-hover:bg-accent-500/20',
            ringColor: 'border-accent-500/20',
            badgeClass: 'bg-accent-50 dark:bg-accent-500/10 text-accent-700 dark:text-accent-400 border-accent-100/20 dark:border-accent-500/20',
            badgeIcon: <ArrowDownRight size={10} strokeWidth={3} />,
            badgeText: stats.total > 0 ? `${((stats.inactive / stats.total) * 100).toFixed(0)}%` : '0%',
            subText: 'نسبة الموظفين المعطلين'
        },
        {
            title: 'المعينون هذا الشهر',
            value: stats.new_hires ?? 0,
            icon: Calendar,
            color: 'dark',
            iconBg: 'bg-dark-100 text-dark-700 dark:bg-dark-900/40 dark:text-dark-300',
            progressWidth: stats.total > 0 ? `${((stats.new_hires / stats.total) * 100).toFixed(1)}%` : '0%',
            progressColor: 'bg-gradient-to-r from-dark-500 to-dark-700 dark:from-dark-400 dark:to-dark-600',
            glowBg: 'bg-dark-500/5',
            hoverBorder: 'hover:border-dark-300 dark:hover:border-dark-800/30',
            topLineHover: 'group-hover:bg-dark-500/20',
            ringColor: 'border-dark-500/20',
            badgeClass: 'bg-dark-100 dark:bg-dark-500/10 text-dark-800 dark:text-dark-300 border-dark-200/30 dark:border-dark-500/20',
            badgeIcon: <ArrowUpRight size={10} strokeWidth={3} />,
            badgeText: stats.total > 0 ? `${((stats.new_hires / stats.total) * 100).toFixed(0)}%` : '0%',
            subText: 'نسبة التعيينات الجديدة'
        }
    ] : [];

    const hasActiveFilters = 
        searchValue !== '' ||
        deptFilter !== '' ||
        gradeFilter !== '' ||
        statusValue !== 'all' ||
        hireDateStart !== '' ||
        hireDateEnd !== '' ||
        sortBy !== 'hire_date' ||
        sortDir !== 'desc';

    return (
        <AdminLayout activeMenu="دليل الموظفين">
            <Head title="دليل الموظفين | النظام الإداري" />

            <div className="screen-only-content space-y-8 animate-fade-in">
                {flash?.success && (
                    <div className="flex items-center gap-3 bg-emerald-50/80 dark:bg-emerald-500/10 backdrop-blur border border-emerald-250 dark:border-emerald-500/20 text-emerald-700 dark:text-emerald-400 px-5 py-3.5 rounded-2xl text-sm font-semibold animate-slide-down shadow-sm">
                        <Check size={16} /> {flash.success}
                    </div>
                )}

                {/* Header Section */}
                <div className="relative overflow-hidden bg-gradient-to-br from-primary-50/70 via-white to-white dark:from-primary-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-primary-100 dark:border-primary-500/10 rounded-3xl p-4 sm:p-6 md:p-8 mb-6 md:mb-8 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700" />
                    
                    {/* Visual geometric lines */}
                    <div className="absolute inset-0 opacity-10 pointer-events-none overflow-hidden">
                        <svg className="w-full h-full" viewBox="0 0 800 200" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M-50 120 C 150 20, 250 280, 450 120 C 650 -40, 750 220, 950 120" stroke="currentColor" strokeWidth="2.5" className="text-primary-600" />
                            <circle cx="250" cy="90" r="4" className="fill-primary-500" />
                            <circle cx="500" cy="160" r="6" className="fill-primary-400" />
                        </svg>
                    </div>
                    
                    <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4 lg:gap-6">
                        <div>
                            <h1 className="text-xl sm:text-2xl md:text-3xl font-black text-slate-800 dark:text-white tracking-tight">دليل الموظفين الإداريين</h1>
                            <p className="text-primary-700/80 dark:text-primary-300/80 mt-1.5 sm:mt-2 text-xs sm:text-sm font-semibold">إدارة ومتابعة الهيكل التنظيمي لجميع موظفي المدرسة</p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 sm:gap-3 w-full lg:w-auto justify-start lg:justify-end">
                            <Link
                                href={route('hr.supervision-scopes')}
                                className="flex items-center gap-2 px-3 sm:px-4 py-2.5 sm:py-3 bg-primary-50 dark:bg-primary-500/10 border border-primary-200/80 dark:border-primary-500/20 text-primary-700 dark:text-primary-300 rounded-2xl hover:bg-primary-100 dark:hover:bg-primary-500/20 transition-colors shadow-sm font-black text-xs sm:text-sm"
                                title="توزيع الوكلاء والموجهين والمشرفين الإداريين"
                            >
                                <ShieldCheck size={17} />
                                <span>مركز الإشراف والنطاقات</span>
                            </Link>
                            <button onClick={() => exportToExcel()} disabled={isExporting}
                                className="flex items-center justify-center p-2.5 sm:p-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 rounded-2xl hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-primary-600 transition-colors shadow-sm disabled:opacity-50"
                                title="تصدير إكسيل">
                                {isExporting ? <RotateCcw size={18} className="animate-spin" /> : <Download size={18} />}
                            </button>
                            <button onClick={handlePrint}
                                className="flex items-center justify-center p-2.5 sm:p-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 rounded-2xl hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-primary-600 transition-colors shadow-sm"
                                title="طباعة الكشف">
                                <Printer size={18} />
                            </button>
                            {canManageCredentials && (
                                <>
                                    <button
                                        onClick={handleBulkResetAllPasswords}
                                        className="flex items-center gap-2 px-3 sm:px-4 py-2.5 sm:py-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200/80 dark:border-amber-500/20 text-amber-700 dark:text-amber-300 rounded-2xl hover:bg-amber-100 dark:hover:bg-amber-500/20 transition-colors shadow-sm font-bold text-xs sm:text-sm"
                                        title="إعادة تعيين كلمات المرور لجميع الموظفين في الفلتر الحالي"
                                    >
                                        <KeyRound size={17} />
                                        <span className="hidden md:inline">إعادة تعيين كلمات المرور</span>
                                    </button>
                                    <button
                                        onClick={handleDownloadCredentialsPdf}
                                        className="flex items-center gap-2 px-3 sm:px-4 py-2.5 sm:py-3 bg-indigo-50 dark:bg-indigo-500/10 border border-indigo-200/80 dark:border-indigo-500/20 text-indigo-700 dark:text-indigo-300 rounded-2xl hover:bg-indigo-100 dark:hover:bg-indigo-500/20 transition-colors shadow-sm font-bold text-xs sm:text-sm"
                                        title="طباعة اسم المستخدم وكلمة المرور لجميع الموظفين (PDF)"
                                    >
                                        <Printer size={17} />
                                        <span className="hidden md:inline">بيانات الدخول PDF</span>
                                    </button>
                                </>
                            )}
                            <button onClick={() => setShowImportModal(true)}
                                className="flex items-center gap-2 px-3.5 sm:px-5 py-2.5 sm:py-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 rounded-2xl hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-[#5b8a2d] transition-colors shadow-sm font-bold text-xs sm:text-sm">
                                <Upload size={18} />
                                <span className="hidden sm:inline">استيراد</span>
                            </button>
                            <Link href={route('hr.employees.create')} className="flex items-center gap-2 px-4 sm:px-5 py-2.5 sm:py-3 bg-gradient-to-r from-primary-500 to-primary-600 hover:from-primary-600 hover:to-primary-700 text-white rounded-2xl hover:shadow-lg hover:shadow-primary-500/10 text-xs sm:text-sm font-bold transition-all active:scale-95">
                                <Plus size={18} />
                                <span>إضافة موظف جديد</span>
                            </Link>
                        </div>
                    </div>
                </div>

                <ImportModal 
                    show={showImportModal} 
                    onClose={() => setShowImportModal(false)} 
                    onSuccess={() => {
                        setShowImportModal(false);
                        router.reload({ only: ['employees', 'stats'] });
                    }} 
                />

                <ResetPasswordModal
                    isOpen={!!resetPasswordEmployee}
                    employee={resetPasswordEmployee}
                    onClose={() => setResetPasswordEmployee(null)}
                />

                <CredentialsPrintModal
                    isOpen={!!printCredentialsData}
                    credentials={printCredentialsData}
                    logoUrl={logo_url}
                    reportDesign={reportDesign}
                    isQuickResetting={isQuickResetting}
                    onClose={() => setPrintCredentialsData(null)}
                    onOpenResetPassword={handleOpenResetFromPrint}
                    onQuickResetPassword={handleQuickResetFromPrint}
                />

                <BulkAssignModal
                    isOpen={showBulkAssignModal}
                    selectedIds={selectedIds}
                    departments={departments}
                    jobGrades={jobGrades}
                    managerCandidates={managerCandidates}
                    onClose={() => setShowBulkAssignModal(false)}
                    onSuccess={clearSelection}
                />

                <BulkResetPasswordModal
                    isOpen={showBulkResetModal}
                    selectedIds={selectedIds}
                    onClose={() => setShowBulkResetModal(false)}
                    onSuccess={clearSelection}
                />

                <BulkResetAllPasswordsModal
                    isOpen={showBulkResetAllModal}
                    onClose={() => setShowBulkResetAllModal(false)}
                    totalFiltered={employees?.total || 0}
                    selectedIds={selectedIds}
                    filters={{
                        search: searchValue,
                        department_id: deptFilter,
                        job_grade_id: gradeFilter,
                        status: statusValue,
                        hire_date_start: hireDateStart,
                        hire_date_end: hireDateEnd,
                    }}
                />

                <BulkCredentialsPrintModal
                    isOpen={!!bulkPrintCredentials}
                    credentialsList={bulkPrintCredentials || []}
                    logoUrl={logo_url}
                    reportDesign={reportDesign}
                    onClose={() => setBulkPrintCredentials(null)}
                />

                <BulkWhatsAppModal
                    isOpen={showBulkWhatsAppModal}
                    selectedEmployees={selectedEmployees}
                    onClose={() => setShowBulkWhatsAppModal(false)}
                    onSuccess={clearSelection}
                />

                {/* Stats Dashboard */}
                {stats && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                        {statCards.map((stat, index) => (
                            <div key={index} className={`bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 p-4 sm:p-5 rounded-3xl shadow-[0_8px_30px_rgb(0,0,0,0.015)] dark:shadow-none hover:shadow-[0_8px_30px_rgb(0,0,0,0.04)] dark:hover:shadow-none hover:-translate-y-1.5 transition-all duration-300 flex flex-col justify-between gap-4 relative overflow-hidden group cursor-default bg-[radial-gradient(#f1f5f9_1.2px,transparent_1.2px)] dark:bg-[radial-gradient(#1e293b_1.2px,transparent_1.2px)] [background-size:16px_16px] ${stat.hoverBorder}`}>
                                {/* Glowing ambient light */}
                                <div className={`absolute -left-6 -top-6 w-24 h-24 ${stat.glowBg} rounded-full blur-xl group-hover:scale-150 transition-all duration-500 pointer-events-none`} />
                                <div className={`absolute top-0 right-0 left-0 h-1 bg-transparent ${stat.topLineHover} transition-colors`} />

                                <div className="relative z-10 flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">{stat.title}</p>
                                        <h3 className="text-2xl font-black text-slate-900 dark:text-white mt-1 leading-none font-mono tracking-tight">{stat.value}</h3>
                                    </div>
                                    <div className={`relative h-11 w-11 rounded-2xl ${stat.iconBg} flex items-center justify-center shrink-0 border border-transparent dark:border-white/5 transition-all duration-350 group-hover:scale-110 group-hover:-rotate-3`}>
                                        {/* Double ring hover overlay */}
                                        <span className={`absolute inset-0 rounded-2xl border ${stat.ringColor} scale-100 group-hover:scale-125 opacity-0 group-hover:opacity-100 transition-all duration-300`} />
                                        <stat.icon size={20} strokeWidth={2.5} />
                                    </div>
                                </div>
                                
                                {/* Progress bar and trend badge */}
                                <div className="relative z-10 space-y-2.5 mt-1">
                                    <div className="w-full bg-slate-100/80 dark:bg-slate-950 h-1.5 rounded-full overflow-hidden">
                                        <div className={`h-full rounded-full transition-all duration-1000 ease-out ${stat.progressColor}`} style={{ width: stat.progressWidth }} />
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-1.5 text-[10px] font-bold">
                                        <div className={`inline-flex items-center gap-0.5 px-2.5 py-1 rounded-full border ${stat.badgeClass}`}>
                                            {stat.badgeIcon}
                                            <span>{stat.badgeText}</span>
                                        </div>
                                        <span className="text-slate-400 dark:text-slate-500">{stat.subText}</span>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {/* Search & Filter Panel */}
                <div className="bg-white/70 dark:bg-slate-900/70 backdrop-blur-xl border border-slate-100 dark:border-slate-800 rounded-3xl p-4 sm:p-5 shadow-sm relative z-10">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div className="relative flex-1 max-w-md group">
                            <Search size={18} className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-primary-500 transition-colors" />
                            <input 
                                ref={searchInputRef}
                                type="text" 
                                placeholder="ابحث باسم الموظف... (اضغط / للتركيز)"
                                className="w-full bg-slate-50/50 dark:bg-slate-950/50 border border-slate-200 dark:border-slate-800 rounded-2xl pr-11 pl-12 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all dark:text-white font-semibold"
                                value={searchValue} 
                                onChange={e => setSearch(e.target.value)} 
                            />
                            {searchValue && (
                                <button 
                                    onClick={() => { setSearch(''); applyFilters({ search: '' }); }}
                                    className="absolute left-4 top-1/2 -translate-y-1/2 p-0.5 hover:bg-slate-100 dark:hover:bg-slate-805 rounded-lg text-slate-450 hover:text-slate-650 transition-all">
                                    <X size={14} />
                                </button>
                            )}
                            {!searchValue && (
                                <div className="absolute left-4 top-1/2 -translate-y-1/2 px-1.5 py-0.5 bg-slate-205 dark:bg-slate-800 text-[10px] text-slate-500 dark:text-slate-400 rounded border border-slate-300 dark:border-slate-700 font-bold font-mono group-focus-within:opacity-0 transition-opacity">/</div>
                            )}
                        </div>

                        <div className="flex items-center gap-2 sm:gap-3 flex-wrap">
                            {/* Grid / Table Toggle (desktop only; mobile always uses cards) */}
                            <div className="hidden md:flex bg-slate-50 dark:bg-slate-950 p-1 border border-slate-200 dark:border-slate-800 rounded-2xl">
                                <button onClick={() => setViewMode('table')}
                                    className={`p-2 rounded-xl transition-all ${
                                        viewMode === 'table'
                                            ? 'bg-white dark:bg-slate-900 text-primary-500 dark:text-primary-400 shadow-sm'
                                            : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-300'
                                    }`}
                                    title="عرض الجدول">
                                    <List size={18} />
                                </button>
                                <button onClick={() => setViewMode('grid')}
                                    className={`p-2 rounded-xl transition-all ${
                                        viewMode === 'grid'
                                            ? 'bg-white dark:bg-slate-900 text-primary-500 dark:text-primary-400 shadow-sm'
                                            : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-300'
                                    }`}
                                    title="عرض البطاقات">
                                    <LayoutGrid size={18} />
                                </button>
                            </div>

                            <div className="relative hidden md:block" ref={columnToggleRef}>
                                <button onClick={() => setShowColumnToggle(!showColumnToggle)}
                                    className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-bold shadow-sm transition-all border ${
                                        showColumnToggle
                                            ? 'bg-primary-50 dark:bg-primary-500/10 border-primary-300 dark:border-primary-500/30 text-primary-700 dark:text-primary-400'
                                            : 'bg-white dark:bg-[#121820] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-100 hover:bg-slate-50 dark:hover:bg-slate-900/50'
                                    }`}>
                                    <Users size={16} className={showColumnToggle ? 'text-primary-500' : 'text-slate-500'} />
                                    <span>الأعمدة</span>
                                </button>
                                {showColumnToggle && (
                                    <div className="absolute left-0 mt-2 w-48 bg-white dark:bg-[#121820] border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl z-30 p-3 flex flex-col gap-2">
                                        <span className="text-[10px] font-bold text-slate-400 mb-1">تحديد الأعمدة الظاهرة:</span>
                                        {Object.keys(visibleColumns).map((col) => (
                                            <label key={col} className="flex items-center gap-2.5 px-2 py-1 text-xs font-bold text-slate-650 dark:text-slate-350 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-900/40 rounded-lg">
                                                <input type="checkbox" checked={visibleColumns[col]}
                                                    onChange={() => setVisibleColumns({...visibleColumns, [col]: !visibleColumns[col]})}
                                                    className="rounded text-primary-500 focus:ring-primary-500/10" />
                                                <span>{
                                                    col === 'employee' ? 'الموظف' :
                                                    col === 'email' ? 'بريد المستخدم' :
                                                    col === 'details' ? 'القسم / الدرجة' :
                                                    col === 'hire_date' ? 'تاريخ التعيين' :
                                                    col === 'status' ? 'الحالة' : 'إجراء'
                                                }</span>
                                            </label>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <button onClick={() => setShowFilters(!showFilters)}
                                className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-bold transition-all border ${
                                    showFilters || hasActiveFilters
                                        ? 'bg-primary-500 text-white border-primary-500 shadow-sm'
                                        : 'bg-white dark:bg-slate-950 border-slate-250 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-900'
                                }`}>
                                <Filter size={16} />
                                <span>تصفية متقدمة</span>
                                <ChevronDown size={14} className={`transform transition-transform ${showFilters ? 'rotate-180' : ''}`} />
                            </button>

                            {hasActiveFilters && (
                                <button onClick={resetAllFilters}
                                    className="flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-bold text-accent-600 dark:text-accent-400 bg-accent-50 dark:bg-accent-500/10 hover:bg-accent-100 dark:hover:bg-accent-500/20 transition-all border border-accent-100 dark:border-accent-550/10">
                                    <RotateCcw size={16} />
                                    <span>إعادة تعيين</span>
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Expandable Advanced Filters Drawer */}
                    {showFilters && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-4 mt-5 pt-5 border-t border-slate-100 dark:border-slate-800 animate-slide-down">
                            {/* Status Filter */}
                            <div>
                                <label className="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">الحالة التشغيلية</label>
                                <SelectInput 
                                    value={statusValue} 
                                    onChange={val => handleStatusChange(val)}
                                    options={[
                                        { value: 'all', label: 'الكل' },
                                        { value: 'active', label: 'نشط' },
                                        { value: 'inactive', label: 'معطل' }
                                    ]}
                                />
                            </div>

                            {/* Department Filter */}
                            <div>
                                <label className="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">القسم الإداري</label>
                                <SelectInput 
                                    value={deptFilter} 
                                    onChange={val => handleDeptChange(val)}
                                    options={[
                                        { value: '', label: 'جميع الأقسام' },
                                        ...(departments || []).map(d => ({ value: d.id, label: d.name }))
                                    ]}
                                />
                            </div>

                            {/* Job Grade Filter */}
                            <div>
                                <label className="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">الدرجة الوظيفية</label>
                                <SelectInput 
                                    value={gradeFilter} 
                                    onChange={val => handleGradeChange(val)}
                                    options={[
                                        { value: '', label: 'جميع الدرجات' },
                                        ...(jobGrades || []).map(g => ({ value: g.id, label: g.name }))
                                    ]}
                                />
                            </div>

                            {/* Hire Date Start */}
                            <div>
                                <label className="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">التعيين من تاريخ</label>
                                <FlatpickrInput 
                                    type="date"
                                    value={hireDateStart}
                                    onChange={date => setHireDateStart(date)}
                                />
                            </div>

                            {/* Hire Date End */}
                            <div>
                                <label className="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">التعيين إلى تاريخ</label>
                                <FlatpickrInput 
                                    type="date"
                                    value={hireDateEnd}
                                    onChange={date => setHireDateEnd(date)}
                                />
                            </div>
                        </div>
                    )}

                    {/* Active Filter Badges */}
                    {hasActiveFilters && (
                        <div className="flex flex-wrap gap-2 mt-4 pt-4 border-t border-slate-100 dark:border-slate-800">
                            {searchValue && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>البحث: "{searchValue}"</span>
                                    <button onClick={() => { setSearch(''); applyFilters({ search: '' }); }} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                            {statusValue !== 'all' && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>الحالة: {statusValue === 'active' ? 'نشط' : 'معطل'}</span>
                                    <button onClick={() => handleStatusChange('all')} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                            {deptFilter && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>القسم: {departments?.find(d => String(d.id) === String(deptFilter))?.name}</span>
                                    <button onClick={() => handleDeptChange('')} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                            {gradeFilter && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>الدرجة: {jobGrades?.find(g => String(g.id) === String(gradeFilter))?.name}</span>
                                    <button onClick={() => handleGradeChange('')} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                            {(hireDateStart || hireDateEnd) && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>
                                        التعيين: {hireDateStart ? `من ${hireDateStart}` : ''} {hireDateEnd ? `إلى ${hireDateEnd}` : ''}
                                    </span>
                                    <button onClick={() => { setHireDateStart(''); setHireDateEnd(''); applyFilters({ hire_date_start: '', hire_date_end: '' }); }} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                            {(sortBy !== 'hire_date' || sortDir !== 'desc') && (
                                <span className="flex items-center gap-1.5 px-3 py-1.5 bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold rounded-xl border border-primary-100 dark:border-primary-500/20">
                                    <span>
                                        الترتيب: {
                                            sortBy === 'name' ? 'الاسم' :
                                            sortBy === 'username' ? 'اسم المستخدم' :
                                            sortBy === 'hire_date' ? 'تاريخ التعيين' :
                                            sortBy === 'department_id' ? 'القسم' :
                                            sortBy === 'job_grade_id' ? 'الدرجة' : 'الحالة'
                                        } ({sortDir === 'asc' ? 'تصاعدي' : 'تنازلي'})
                                    </span>
                                    <button onClick={() => { setSortBy('hire_date'); setSortDir('desc'); applyFilters({ sort_by: 'hire_date', sort_dir: 'desc' }); }} className="hover:text-accent-500 transition-colors">
                                        <X size={12} />
                                    </button>
                                </span>
                            )}
                        </div>
                    )}
                </div>

                {/* Employees List View */}
                {empData.length === 0 ? (
                    <div className="text-center py-16 text-slate-400 bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800 rounded-3xl shadow-sm">
                        <Users size={40} className="mx-auto mb-3 opacity-30 text-primary-600 dark:text-primary-400" />
                        <p className="font-bold">لا يوجد موظفون مطابقون للبحث والتصفية الحالية</p>
                        <p className="text-xs text-slate-400 mt-1">جرّب تغيير فلاتر التصفية في اللوحة المتقدمة</p>
                    </div>
                ) : (
                    <>
                    {/* ── Table View (desktop) ── */}
                    {viewMode === 'table' && (
                    <div className="hidden md:block bg-white/75 dark:bg-slate-900/75 backdrop-blur-xl border border-slate-100 dark:border-slate-800 rounded-3xl shadow-sm overflow-hidden animate-fade-in">
                        <div className="overflow-x-auto">
                            <table className="w-full text-right border-collapse">
                                <thead>
                                    <tr className="bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-100 dark:border-slate-800">
                                        <th className="px-4 py-4 w-12 text-center print:hidden">
                                            <input
                                                ref={headerCheckboxRef}
                                                type="checkbox"
                                                checked={allPageSelected}
                                                onChange={toggleSelectAllPage}
                                                title="تحديد كل موظفي الصفحة"
                                                className="h-4 w-4 rounded border-slate-300 dark:border-slate-700 text-primary-600 focus:ring-primary-500 cursor-pointer"
                                            />
                                        </th>
                                        {/* Sortable headers */}
                                        {visibleColumns.employee && (
                                        <th onClick={() => handleSort('name')} className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider cursor-pointer hover:bg-slate-100/40 dark:hover:bg-slate-850/50 transition-colors">
                                            <div className="flex items-center gap-1.5">
                                                <span>الموظف</span>
                                                <ArrowUpDown size={12} className="opacity-60" />
                                            </div>
                                        </th>
                                        )}
                                        {visibleColumns.email && (
                                        <th onClick={() => handleSort('username')} className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider cursor-pointer hover:bg-slate-100/40 dark:hover:bg-slate-850/50 transition-colors">
                                            <div className="flex items-center gap-1.5">
                                                <span>بريد المستخدم</span>
                                                <ArrowUpDown size={12} className="opacity-60" />
                                            </div>
                                        </th>
                                        )}
                                        {visibleColumns.details && (
                                        <th onClick={() => handleSort('department_id')} className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider cursor-pointer hover:bg-slate-100/40 dark:hover:bg-slate-850/50 transition-colors">
                                            <div className="flex items-center gap-1.5">
                                                <span>القسم / الدرجة</span>
                                                <ArrowUpDown size={12} className="opacity-60" />
                                            </div>
                                        </th>
                                        )}
                                        {visibleColumns.hire_date && (
                                        <th onClick={() => handleSort('hire_date')} className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider cursor-pointer hover:bg-slate-100/40 dark:hover:bg-slate-850/50 transition-colors">
                                            <div className="flex items-center gap-1.5">
                                                <span>تاريخ التعيين</span>
                                                <ArrowUpDown size={12} className="opacity-60" />
                                            </div>
                                        </th>
                                        )}
                                        {visibleColumns.status && (
                                        <th onClick={() => handleSort('is_active')} className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider cursor-pointer hover:bg-slate-100/40 dark:hover:bg-slate-850/50 transition-colors">
                                            <div className="flex items-center gap-1.5">
                                                <span>الحالة</span>
                                                <ArrowUpDown size={12} className="opacity-60" />
                                            </div>
                                        </th>
                                        )}
                                        {visibleColumns.actions && (
                                        <th className="px-6 py-4 text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider w-16 text-center">إجراء</th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100/70 dark:divide-slate-800/60">
                                     {empData.map((emp) => {
                                         const isSelected = selectedIds.includes(emp.id);
                                         return (
                                         <tr
                                             key={emp.id}
                                             className={`group border-r-4 transition-all duration-200 ${
                                                 isSelected
                                                     ? 'border-r-primary-600 bg-primary-50/50 dark:bg-primary-500/10'
                                                     : 'border-r-transparent hover:border-r-primary-500 dark:hover:bg-primary-500/5 hover:bg-slate-50/40'
                                             }`}
                                         >
                                             <td className="px-4 py-4 text-center print:hidden">
                                                 <input
                                                     type="checkbox"
                                                     checked={isSelected}
                                                     onChange={() => {}}
                                                     onClick={(e) => {
                                                         e.stopPropagation();
                                                         toggleSelectOne(emp.id, e);
                                                     }}
                                                     className="h-4 w-4 rounded border-slate-300 dark:border-slate-700 text-primary-600 focus:ring-primary-500 cursor-pointer"
                                                 />
                                             </td>
                                            {visibleColumns.employee && (
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                <div className="flex items-center gap-3">
                                                    {/* Glowing Double Ring Avatar */}
                                                    <div className="relative p-1 rounded-full shrink-0">
                                                        <div className={`absolute inset-0 rounded-full blur-sm opacity-50 dark:opacity-40 animate-pulse ${
                                                            emp.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                                        }`} />
                                                        <div className={`relative p-0.5 rounded-full border-2 ${
                                                            emp.is_active 
                                                                ? 'border-emerald-500 bg-emerald-50/50 dark:bg-emerald-950/20' 
                                                                : 'border-rose-500 bg-rose-50/50 dark:bg-rose-950/20'
                                                        }`}>
                                                            <img className="h-10 w-10 rounded-full object-cover transition-transform group-hover:scale-105"
                                                                src={emp.avatar} alt={emp.name} />
                                                        </div>
                                                        <div className={`absolute bottom-0.5 right-0.5 h-3 w-3 rounded-full border-2 border-white dark:border-slate-900 ${
                                                            emp.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                                        }`} />
                                                    </div>
                                                    <div>
                                                        <div className="font-bold text-slate-800 dark:text-white text-sm group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors">{emp.name}</div>
                                                        <div className="text-xs text-slate-400 dark:text-slate-500 mt-0.5 font-mono">@{emp.username}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            )}
                                            {visibleColumns.email && (
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                <div className="flex items-center gap-2 text-sm text-slate-550 dark:text-slate-400 font-mono">
                                                    <Mail size={13} className="text-slate-350 dark:text-slate-600" />
                                                    <span className="text-xs">{emp.username}@school.com</span>
                                                </div>
                                            </td>
                                            )}
                                            {visibleColumns.details && (
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                <div className="flex flex-col gap-1.5">
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-xs font-bold border border-primary-100 dark:border-primary-500/10 w-fit">
                                                        <Building size={11} /> {emp.department}
                                                    </span>
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-slate-50 dark:bg-slate-850 text-slate-655 dark:text-slate-300 text-xs font-semibold border border-slate-200/60 dark:border-slate-800 w-fit">
                                                        <ShieldCheck size={11} /> {emp.jobGrade}
                                                    </span>
                                                    {Array.isArray(emp.managers) && emp.managers.length > 0 && (
                                                        <div className="flex flex-wrap items-center gap-1">
                                                            {emp.managers.slice(0, 2).map((mgr) => (
                                                                <span
                                                                    key={mgr.id}
                                                                    title={mgr.is_primary ? 'المدير المباشر الأساسي' : 'مدير مباشر'}
                                                                    className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 text-[11px] font-bold border border-teal-200/60 dark:border-teal-800/60"
                                                                >
                                                                    <UserCheck size={10} /> {mgr.name}
                                                                </span>
                                                            ))}
                                                            {emp.managers.length > 2 && (
                                                                <span className="px-1.5 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 text-[10px] font-bold">
                                                                    +{emp.managers.length - 2}
                                                                </span>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            </td>
                                            )}
                                            {visibleColumns.hire_date && (
                                            <td className="px-6 py-4 whitespace-nowrap text-xs text-slate-500 dark:text-slate-400 font-bold font-sans">
                                                {emp.hire_date ?? '—'}
                                            </td>
                                            )}
                                            {visibleColumns.status && (
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                {/* Premium Neon Switch Toggle */}
                                                <button 
                                                    onClick={(e) => { e.stopPropagation(); toggleStatus(emp); }}
                                                    className={`relative inline-flex items-center h-6 w-11 rounded-full p-0.5 transition-all duration-300 ${
                                                        emp.is_active 
                                                            ? 'bg-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.45)]' 
                                                            : 'bg-slate-205 dark:bg-slate-800'
                                                    }`}
                                                    title={emp.is_active ? 'تعطيل الحساب' : 'تفعيل الحساب'}>
                                                    <span 
                                                        className={`h-5 w-5 rounded-full bg-white shadow transition-all duration-305 transform ${
                                                            emp.is_active ? '-translate-x-5' : 'translate-x-0'
                                                        }`} 
                                                    />
                                                </button>
                                            </td>
                                            )}
                                            {visibleColumns.actions && (
                                            <td className="px-6 py-4 whitespace-nowrap text-center">
                                                <ActionMenu
                                                    emp={emp}
                                                    onOpenPrint={openPrintForEmployee}
                                                    onOpenResetPassword={setResetPasswordEmployee}
                                                />
                                            </td>
                                            )}
                                        </tr>
                                         );
                                     })}
                                </tbody>
                            </table>
                        </div>
                        <Pagination data={employees} />
                    </div>
                    )}
                    {/* ── Grid View (desktop when grid selected, always on mobile) ── */}
                    <div className={`${viewMode === 'grid' ? 'block' : 'block md:hidden'} space-y-6 animate-fade-in`}>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 sm:gap-6">
                            {empData.map((emp) => {
                                const isSelected = selectedIds.includes(emp.id);
                                return (
                                <div
                                    key={emp.id}
                                    className={`relative backdrop-blur-xl rounded-3xl p-6 shadow-sm hover:shadow-md hover:-translate-y-1.5 transition-all duration-300 group bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:16px_16px] ${
                                        isSelected
                                            ? 'bg-primary-50/60 dark:bg-primary-950/30 border-2 border-primary-500 ring-2 ring-primary-500/20'
                                            : 'bg-white/70 dark:bg-slate-900/70 border border-slate-100 dark:border-slate-800'
                                    }`}
                                >
                                    <div className="absolute top-4 right-4 z-20 print:hidden">
                                        <input
                                            type="checkbox"
                                            checked={isSelected}
                                            onChange={() => {}}
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                toggleSelectOne(emp.id, e);
                                            }}
                                            className="h-4 w-4 rounded border-slate-300 dark:border-slate-700 text-primary-600 focus:ring-primary-500 cursor-pointer shadow-sm"
                                        />
                                    </div>
                                    <div className="absolute inset-0 overflow-hidden rounded-3xl pointer-events-none">
                                        {/* Accent top border */}
                                        <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500/20 via-primary-500 to-primary-700/20 transform scale-x-0 group-hover:scale-x-100 transition-transform duration-350" />
                                        <div className="absolute top-0 left-0 w-24 h-24 bg-gradient-to-br from-primary-500/5 to-transparent rounded-br-[100px]" />
                                    </div>
                                    
                                    <div className="relative z-10 flex justify-between items-start mb-5">
                                        {/* Glowing Double Ring Avatar */}
                                        <div className="relative p-1 rounded-full shrink-0">
                                            <div className={`absolute inset-0 rounded-full blur-sm opacity-50 dark:opacity-40 animate-pulse ${
                                                emp.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                            }`} />
                                            <div className={`relative p-0.5 rounded-full border-2 ${
                                                emp.is_active 
                                                    ? 'border-emerald-500 bg-emerald-50/50 dark:bg-emerald-950/20' 
                                                    : 'border-rose-500 bg-rose-50/50 dark:bg-rose-950/20'
                                            }`}>
                                                <img className="h-16 w-16 rounded-2xl object-cover transition-transform group-hover:scale-105 duration-300"
                                                    src={emp.avatar} alt={emp.name} />
                                            </div>
                                            <div className={`absolute bottom-0.5 right-0.5 h-3.5 w-3.5 rounded-full border-2 border-white dark:border-slate-900 ${
                                                emp.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                            }`} />
                                        </div>
                                        <ActionMenu
                                            emp={emp}
                                            onOpenPrint={openPrintForEmployee}
                                            onOpenResetPassword={setResetPasswordEmployee}
                                        />
                                    </div>
                                    
                                    <div className="relative z-10 mb-5">
                                        <h3 className="font-black text-slate-805 dark:text-white group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors truncate">{emp.name}</h3>
                                        <p className="text-xs text-slate-400 dark:text-slate-500 font-mono mt-0.5">@{emp.username}</p>
                                    </div>

                                    <div className="relative z-10 space-y-2 mb-5">
                                        <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                            <Building size={14} className="text-slate-350 dark:text-slate-600" />
                                            <span className="font-semibold truncate">{emp.department}</span>
                                        </div>
                                        <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                            <ShieldCheck size={14} className="text-slate-355 dark:text-slate-655" />
                                            <span className="font-semibold truncate">{emp.jobGrade}</span>
                                        </div>
                                        {Array.isArray(emp.managers) && emp.managers.length > 0 && (
                                            <div className="flex items-center gap-2 text-xs text-teal-600 dark:text-teal-400">
                                                <UserCheck size={14} className="shrink-0" />
                                                <span className="font-bold truncate">
                                                    {emp.managers.map((m) => m.name).join('، ')}
                                                </span>
                                            </div>
                                        )}
                                        <div className="flex items-center gap-2 text-xs text-slate-450 dark:text-slate-500 font-sans font-bold">
                                            <Calendar size={14} className="text-slate-350 dark:text-slate-655" />
                                            <span>باشر في: {emp.hire_date ?? '—'}</span>
                                        </div>
                                    </div>

                                    <div className="relative z-10 flex items-center justify-between pt-4 border-t border-slate-100 dark:border-slate-800">
                                        {/* Premium Switch Toggle */}
                                        <button 
                                            onClick={(e) => { e.stopPropagation(); toggleStatus(emp); }}
                                            className={`relative inline-flex items-center h-6 w-11 rounded-full p-0.5 transition-all duration-300 ${
                                                emp.is_active 
                                                    ? 'bg-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.45)]' 
                                                    : 'bg-slate-205 dark:bg-slate-800'
                                            }`}
                                            title={emp.is_active ? 'تعطيل الحساب' : 'تفعيل الحساب'}>
                                            <span 
                                                className={`h-5 w-5 rounded-full bg-white shadow transition-all duration-300 transform ${
                                                    emp.is_active ? '-translate-x-5' : 'translate-x-0'
                                                }`} 
                                            />
                                        </button>
                                        <span className="text-[10px] text-slate-400 dark:text-slate-500 font-bold">{emp.role}</span>
                                    </div>
                                </div>
                                );
                            })}
                        </div>
                        <div className="bg-white/70 dark:bg-slate-900/70 border border-slate-100 dark:border-slate-800 rounded-3xl overflow-hidden shadow-sm">
                            <Pagination data={employees} />
                        </div>
                    </div>
                    </>
                )}
            </div>

            {/* Floating Bulk Action Bar */}
            {selectedIds.length > 0 && (
                <div className="fixed bottom-20 md:bottom-5 left-1/2 -translate-x-1/2 z-40 w-[95%] max-w-5xl print:hidden animate-slide-up">
                    <div className="bg-slate-900/95 dark:bg-slate-800/95 backdrop-blur-xl text-white rounded-3xl shadow-2xl border border-slate-700/80 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5">
                            <span className="px-3 py-1 rounded-xl bg-primary-500 text-white text-xs font-black">
                                تم تحديد {selectedIds.length} موظف
                            </span>
                            <button
                                type="button"
                                onClick={toggleSelectAllPage}
                                className="text-xs font-bold text-slate-300 hover:text-white px-2 py-1 rounded-lg hover:bg-slate-800 dark:hover:bg-slate-700 transition-colors"
                            >
                                {allPageSelected ? 'إلغاء تحديد الصفحة' : 'تحديد كل الصفحة'}
                            </button>
                            <button
                                type="button"
                                onClick={clearSelection}
                                className="text-xs font-bold text-slate-400 hover:text-rose-400 px-2 py-1 rounded-lg hover:bg-slate-800 dark:hover:bg-slate-700 transition-colors"
                            >
                                إلغاء
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={() => handleBulkStatus(true)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600/90 hover:bg-emerald-500 text-white disabled:opacity-50 transition-colors"
                            >
                                <UserCheck size={14} /> تفعيل
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={() => handleBulkStatus(false)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-600/90 hover:bg-amber-500 text-white disabled:opacity-50 transition-colors"
                            >
                                <UserX size={14} /> تعطيل
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={() => setShowBulkAssignModal(true)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-700 hover:bg-slate-600 text-white disabled:opacity-50 transition-colors"
                            >
                                <Building size={14} /> القسم / الدرجة / المشرف
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={openBulkPrintCredentials}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-600/90 hover:bg-indigo-500 text-white disabled:opacity-50 transition-colors"
                            >
                                <Printer size={14} /> بطاقات الدخول
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={() => setShowBulkResetModal(true)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-teal-600/90 hover:bg-teal-500 text-white disabled:opacity-50 transition-colors"
                            >
                                <KeyRound size={14} /> كلمات المرور
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={() => setShowBulkWhatsAppModal(true)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-500 hover:bg-emerald-400 text-white disabled:opacity-50 transition-colors"
                            >
                                <MessageCircle size={14} /> واتساب
                            </button>
                            <button
                                type="button"
                                disabled={isExporting || bulkProcessing}
                                onClick={() => exportToExcel(selectedEmployees)}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-700 hover:bg-slate-600 text-white disabled:opacity-50 transition-colors"
                            >
                                <Download size={14} /> Excel
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={handlePrint}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-700 hover:bg-slate-600 text-white disabled:opacity-50 transition-colors"
                            >
                                <Printer size={14} /> طباعة الكشف
                            </button>
                            <button
                                type="button"
                                disabled={bulkProcessing}
                                onClick={handleBulkDelete}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white disabled:opacity-50 transition-colors"
                            >
                                <Trash2 size={14} /> حذف
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Print Official Template (hidden on screen, visible on Ctrl+P) */}
            <div className="hidden print:block text-right p-8 font-sans" dir="rtl">
                <div className="flex justify-between items-center border-b-2 border-primary-600 pb-4 mb-6">
                    <div>
                        <h1 className="text-2xl font-black text-primary-700">مدارس القيم الأهلية</h1>
                        <p className="text-xs text-slate-500 font-bold mt-1">تقرير كشف الموظفين الإداريين الرسمي</p>
                    </div>
                    <div className="text-left">
                        <p className="text-xs text-slate-500 font-bold">التاريخ: {new Date().toLocaleDateString('ar-EG')}</p>
                        <p className="text-xs text-slate-500 font-bold">الجهة المصدرة: إدارة الموارد البشرية</p>
                    </div>
                </div>
                
                <table className="w-full text-right border-collapse border border-slate-300 text-xs">
                    <thead>
                        <tr className="bg-slate-100">
                            <th className="border border-slate-300 p-2 font-bold">الموظف</th>
                            <th className="border border-slate-300 p-2 font-bold">اسم المستخدم</th>
                            <th className="border border-slate-300 p-2 font-bold">القسم</th>
                            <th className="border border-slate-300 p-2 font-bold">الدرجة الوظيفية</th>
                            <th className="border border-slate-300 p-2 font-bold">تاريخ التعيين</th>
                            <th className="border border-slate-300 p-2 font-bold">الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        {(selectedEmployees.length > 0 ? selectedEmployees : empData).map(emp => (
                            <tr key={emp.id}>
                                <td className="border border-slate-300 p-2 font-bold">{emp.name}</td>
                                <td className="border border-slate-300 p-2 font-mono">{emp.username}</td>
                                <td className="border border-slate-300 p-2">{emp.department}</td>
                                <td className="border border-slate-300 p-2">{emp.jobGrade}</td>
                                <td className="border border-slate-300 p-2 font-sans">{emp.hire_date ?? '—'}</td>
                                <td className="border border-slate-300 p-2 font-bold">{emp.is_active ? 'نشط' : 'معطل'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </AdminLayout>
    );
}
