import React, { useState, useEffect, useMemo, useCallback } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Shield, Plus, Trash2, Check, AlertTriangle, Users, Pencil,
    ChevronDown, ChevronUp, Lock, Smartphone, Search, FolderSymlink,
    X, RotateCcw, ChevronsDownUp, ChevronsUpDown,
} from 'lucide-react';

// ── Access Type Labels ────────────────────────────────────────────────────────
const ACCESS_TYPE_LABELS = {
    dashboard: 'لوحة تحكم',
    app: 'تطبيق',
    both: 'الكل',
};

const accessTypeLabel = (type) => ACCESS_TYPE_LABELS[type] ?? type;

// ── Scope Dimension Options ───────────────────────────────────────────────────
const SCOPE_DIMENSIONS = [
    { key: 'sections', label: 'المراحل' },
    { key: 'grades', label: 'الصفوف' },
    { key: 'divisions', label: 'الشعب' },
    { key: 'subjects', label: 'المواد' },
    { key: 'teachers', label: 'المعلمون المباشرون' },
];

// ── Modal (Fixed Header + Scrollable Body) ────────────────────────────────────
function Modal({ isOpen, onClose, title, children, maxWidth = 'max-w-md' }) {
    useEffect(() => {
        if (!isOpen) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        const onKey = (e) => {
            if (e.key === 'Escape') onClose();
        };
        window.addEventListener('keydown', onKey);
        return () => {
            document.body.style.overflow = prev;
            window.removeEventListener('keydown', onKey);
        };
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div
                className="absolute inset-0 bg-slate-900/50 dark:bg-black/65 backdrop-blur-[2px]"
                onClick={onClose}
            />
            <div
                role="dialog"
                aria-modal="true"
                className={`relative bg-white dark:bg-slate-900 rounded-[10px] shadow-lg w-full ${maxWidth} max-h-[90vh] flex flex-col z-10 overflow-hidden border border-slate-200 dark:border-slate-700/80`}
            >
                <div className="flex items-center justify-between px-5 py-3.5 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 shrink-0">
                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">{title}</h3>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="إغلاق"
                        className="p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors duration-150"
                    >
                        <X size={16} />
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

// ── Permission Toggle (RTL-Safe LTR Physics) ──────────────────────────────────
function PermissionToggle({ enabled, onChange, label }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={enabled}
            aria-label={label}
            dir="ltr"
            onClick={() => onChange(!enabled)}
            className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full p-0.5 transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-primary-500/30 ${
                enabled
                    ? 'bg-primary-600 dark:bg-primary-500'
                    : 'bg-slate-300 dark:bg-slate-600'
            }`}
        >
            <span
                className={`pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm transition-transform duration-150 ${
                    enabled ? 'translate-x-4' : 'translate-x-0'
                }`}
            />
        </button>
    );
}

// ── Mobile App Permission Sub-Groups ──────────────────────────────────────────
const MOBILE_PERMISSION_GROUPS = [
    {
        key: 'attendance',
        title: 'الحضور والانصراف',
        dotClass: 'bg-primary-500',
        permissions: [
            'إضافة حضور وانصراف',
            'تسجيل حضور',
            'عرض الحضور والانصراف',
            'مراجعة الحضور والانصراف',
            'إدارة الحضور والانصراف',
        ],
    },
    {
        key: 'classroom_visits',
        title: 'الزيارات الصفية',
        dotClass: 'bg-emerald-500',
        permissions: [
            'عرض الزيارات الصفية',
            'إدارة الزيارات الصفية',
            'إضافة زيارة صفية',
            'تعديل زيارة صفية',
            'حذف زيارة صفية',
            'اعتماد زيارة صفية',
            'عرض زياراتي الصفية',
        ],
    },
    {
        key: 'teaching',
        title: 'الجداول والتحضير والخطط والمتابعة',
        dotClass: 'bg-sky-500',
        permissions: [
            'عرض الجداول الدراسية',
            'إدارة تحضيري للدروس',
            'إدارة دفاتر التحضير',
            'عرض دفاتر التحضير',
            'عرض الخطط الدراسية',
            'إدارة الخطط الدراسية',
            'عرض دفاتر المتابعة',
            'إدارة دفاتر المتابعة',
        ],
    },
    {
        key: 'academic_tracking',
        title: 'الدرجات والغياب والتقييم',
        dotClass: 'bg-indigo-500',
        permissions: [
            'إدخال الدرجات',
            'إدخال درجات الطلاب',
            'إدارة الدرجات',
            'إدارة غياب الطلاب',
            'عرض الطلاب',
            'إدخال تقييم الطلاب',
            'عرض التقييمات',
        ],
    },
    {
        key: 'parent_interactions',
        title: 'استدعاءات وزيارات أولياء الأمور والانضباط',
        dotClass: 'bg-rose-500',
        permissions: [
            'عرض الاستدعاءات',
            'إضافة استدعاء',
            'إدارة انضباط الطلاب',
            'عرض زيارات أولياء الأمور',
            'إضافة زيارة ولي أمر',
            'تعديل زيارة ولي أمر',
            'حذف زيارة ولي أمر',
            'إدارة زيارات أولياء الأمور',
            'تحويل الزيارة لإنجاز',
            'إضافة إنجاز لطالب',
            'تحويل الزيارة لمخالفة',
            'إضافة مخالفة سلوكية',
        ],
    },
    {
        key: 'library',
        title: 'المكتبة الرقمية',
        dotClass: 'bg-teal-500',
        permissions: [
            'إضافة للمكتبة الرقمية',
            'إدارة المكتبة الرقمية',
        ],
    },
    {
        key: 'appraisals_meetings',
        title: 'التقييمات الإدارية والاجتماعات',
        dotClass: 'bg-violet-500',
        permissions: [
            'عرض التقييمات الإدارية',
            'إدارة التقييمات الإدارية',
            'تحضير الاجتماع',
            'إدارة الاجتماعات',
        ],
    },
    {
        key: 'finance',
        title: 'النظام المالي للطلاب',
        dotClass: 'bg-emerald-600',
        permissions: [
            'عرض فواتير الطلاب',
            'مراجعة واعتماد التحويلات البنكية',
        ],
    },
    {
        key: 'transport',
        title: 'النقل والمواصلات',
        dotClass: 'bg-sky-600',
        permissions: [
            'إدارة الرحلات والتحضير',
            'عرض بيانات النقل',
        ],
    },
    {
        key: 'hr_self_reports',
        title: 'الطلبات والإجازات والسجل الذاتي والتقارير',
        dotClass: 'bg-amber-500',
        permissions: [
            'إدارة الطلبات الإدارية',
            'عرض الطلبات الإدارية',
            'إضافة طلب إداري',
            'عرض أرصدة الإجازات',
            'عرض الإجازات والعطلات',
            'إدارة الإجازات والعطلات',
            'عرض مخالفاتي',
            'عرض إنجازاتي',
            'عرض التقارير',
            'إضافة تقرير',
        ],
    },
];

// ── Finance Permission Sub-Groups (53 granular permissions across 9 groups) ──
const FINANCE_PERMISSION_GROUPS = [
    {
        key: 'overview',
        title: 'لوحة القيادة والإشراف العام',
        dotClass: 'bg-slate-600',
        permissions: [
            'عرض لوحة المالية',
            'الإشراف المالي لجميع الفروع',
            'عرض مقارنة الفروع التنفيذية',
        ],
    },
    {
        key: 'settings',
        title: 'الإعدادات والرسوم والخطط والموازنات',
        dotClass: 'bg-teal-600',
        permissions: [
            'عرض إعدادات النظام المالي',
            'إدارة إعدادات الرسوم والخطط',
            'تعديل الإعدادات العامة والبنوك',
            'إدارة بنود الرسوم ومصفوفة التسعير',
            'إدارة خطط الرسوم والأقساط',
            'إدارة قواعد وخطط الخصومات',
            'نسخ إعدادات وخطط السنة الدراسية',
            'إدارة الموازنات التقديرية للإيرادات',
        ],
    },
    {
        key: 'invoices',
        title: 'الفواتير وإنزال الرسوم والزيادة والخفض',
        dotClass: 'bg-indigo-600',
        permissions: [
            'عرض فواتير الطلاب',
            'إصدار وتعديل الفواتير',
            'إلغاء فواتير الطلاب',
            'طباعة وتصدير الفواتير وكشف حساب الطالب',
            'إنزال الرسوم الدراسية الجماعي',
            'عكس دفعات إنزال الرسوم',
            'إرسال إشعارات دفعات الفوترة',
            'رفع وخفض الرسوم الدراسية',
            'عكس دفعات رفع وخفض الرسوم',
        ],
    },
    {
        key: 'payments',
        title: 'التحصيل وسندات القبض وإقفال الصندوق',
        dotClass: 'bg-emerald-600',
        permissions: [
            'تحصيل وتسجيل سندات القبض',
            'تعديل وحذف مسودات السندات',
            'التحصيل الجماعي لولي الأمر',
            'ترحيل السندات وإقفال الصندوق',
            'إقفال الصندوق اليومي',
            'إلغاء واسترداد السندات',
            'إلغاء سندات القبض',
            'إصدار سندات الاسترداد',
        ],
    },
    {
        key: 'transfers_audit',
        title: 'سندات التحويل ومراقبة التواريخ والمراجعة والتشخيص',
        dotClass: 'bg-sky-600',
        permissions: [
            'إصدار سندات تحويل الرسوم المتبقية',
            'إصدار سندات تحويل المبالغ المدفوعة',
            'عكس سندات التحويل',
            'مراقبة وتعديل تواريخ السندات',
            'تعديل تواريخ السندات',
            'فحص ومراجعة السندات',
            'تحرير مراجعة السندات',
            'فحص أخطاء وتشخيص السندات',
        ],
    },
    {
        key: 'approvals_discounts',
        title: 'الاعتمادات والخصومات',
        dotClass: 'bg-violet-600',
        permissions: [
            'مراجعة واعتماد التحويلات البنكية',
            'طلب خصم لطالب',
            'إدارة واعتماد الخصومات والمنح',
            'عكس خصم معتمد',
        ],
    },
    {
        key: 'sponsors',
        title: 'الجهات المانحة والمنح الدراسية',
        dotClass: 'bg-amber-600',
        permissions: [
            'عرض الجهات المانحة وكشوفاتها',
            'إدارة الجهات المانحة والمنح الدراسية',
            'ربط الطلاب بالمنح وتعليقها وإلغاؤها',
            'تحصيل وإلغاء دفعات الجهات المانحة',
        ],
    },
    {
        key: 'holds_reminders',
        title: 'الحجب المالي والتذكيرات',
        dotClass: 'bg-rose-600',
        permissions: [
            'إدارة الحجب المالي للنتائج',
            'إرسال تذكيرات السداد للمتأخرين وغير المسددين',
        ],
    },
    {
        key: 'reports',
        title: 'التقارير المالية حسب الفئة',
        dotClass: 'bg-emerald-700',
        permissions: [
            'عرض التقارير المالية',
            'عرض التقارير العامة والموازنات',
            'عرض تقارير التخفيضات',
            'عرض الكشوفات المالية التفصيلية',
            'عرض كشوفات الحساب',
            'عرض تقارير الرقابة والإشراف',
            'تصدير التقارير المالية',
        ],
    },
];

// ── Transport Permission Sub-Groups (10 permissions across 4 groups) ──────────
const TRANSPORT_PERMISSION_GROUPS = [
    {
        key: 'overview_setup',
        title: 'لوحة القيادة والإعدادات الأساسية',
        dotClass: 'bg-sky-600',
        permissions: [
            'عرض لوحة النقل',
            'إدارة مناطق النقل',
            'إدارة الحافلات',
            'إدارة السائقين والمشرفين',
        ],
    },
    {
        key: 'routes_subscriptions',
        title: 'المسارات والاشتراكات',
        dotClass: 'bg-indigo-600',
        permissions: [
            'إدارة المسارات والمحطات',
            'إدارة اشتراكات النقل',
        ],
    },
    {
        key: 'trips_attendance',
        title: 'الرحلات والتحضير',
        dotClass: 'bg-amber-600',
        permissions: [
            'إدارة الرحلات والتحضير',
        ],
    },
    {
        key: 'reports_portal',
        title: 'التقارير وبوابة المستفيد',
        dotClass: 'bg-emerald-600',
        permissions: [
            'عرض تقارير النقل',
            'تصدير تقارير النقل',
            'عرض بيانات النقل',
        ],
    },
];

// ── Report Center Permission Sub-Groups (12 new granular permissions) ─────────
const REPORT_CENTER_PERMISSION_GROUPS = [
    {
        key: 'core_tools',
        title: 'الأدوات المركزية والدخول',
        dotClass: 'bg-primary-600',
        permissions: [
            'عرض مركز التقارير',
            'عرض مؤشرات الأداء في مركز التقارير',
            'استخدام منشئ التقارير المخصصة',
            'إدارة تصميم التقارير الرسمية',
        ],
    },
    {
        key: 'specialty_categories',
        title: 'مجموعات التقارير حسب الاختصاص',
        dotClass: 'bg-emerald-600',
        permissions: [
            'تقارير شؤون الموظفين والـ HR',
            'تقارير الإشراف الأكاديمي',
            'تقارير الطلاب والحضور',
            'تقارير العيادة المدرسية',
            'تقارير التوجيه والإرشاد',
            'تقارير الاختبارات والنتائج',
            'تقارير الجداول والاحتياط',
            'تقارير الاجتماعات والمجالس',
        ],
    },
];

const SUB_GROUP_CONFIG = {
    mobile_app: {
        groups: MOBILE_PERMISSION_GROUPS,
        fallbackKey: 'other_mobile',
        fallbackTitle: 'صلاحيات تطبيق أخرى',
        emptyText: 'لا توجد صلاحيات تطبيق مطابقة للفلتر الحالي',
    },
    finance: {
        groups: FINANCE_PERMISSION_GROUPS,
        fallbackKey: 'other_finance',
        fallbackTitle: 'صلاحيات مالية أخرى',
        emptyText: 'لا توجد صلاحيات مالية مطابقة للفلتر الحالي',
    },
    transport: {
        groups: TRANSPORT_PERMISSION_GROUPS,
        fallbackKey: 'other_transport',
        fallbackTitle: 'صلاحيات نقل أخرى',
        emptyText: 'لا توجد صلاحيات نقل ومواصلات مطابقة للفلتر الحالي',
    },
    report_center: {
        groups: REPORT_CENTER_PERMISSION_GROUPS,
        fallbackKey: 'other_report_center',
        fallbackTitle: 'صلاحيات مركز تقارير أخرى',
        emptyText: 'لا توجد صلاحيات مركز تقارير مطابقة للفلتر الحالي',
    },
};

const FALLBACK_MODULE_LABELS = {
    mobile_app: 'صلاحيات تطبيق الجوال',
    admin: 'الإدارة العامة',
    hr: 'الموارد البشرية',
    academic: 'الشؤون الأكاديمية',
    students: 'شؤون الطلاب',
    supervision: 'التوجيه والمتابعة',
    reports: 'التقارير والاجتماعات',
    report_center: 'مركز التقارير',
    communications: 'الأخبار والتواصل',
    notifications: 'الإشعارات والاعتمادات',
    finance: 'النظام المالي للطلاب',
    transport: 'النقل والمواصلات',
    clinic: 'العيادة المدرسية',
    student_portal: 'بوابة الطالب',
    parent_portal: 'بوابة ولي الأمر',
    general: 'صلاحيات عامة',
};

// ── Reusable Sub-Grouped Permissions Block ────────────────────────────────────
function SubGroupedPermissions({
    groups,
    items,
    rolePerms,
    toggleSubGroupPerms,
    renderPermissionRow,
    fallbackKey,
    fallbackTitle,
    emptyText,
}) {
    const sections = useMemo(() => {
        const itemByName = new Map(items.map((i) => [i.name, i]));
        const assigned = new Set();
        const built = groups
            .map((sg) => {
                const sgItems = sg.permissions.map((name) => itemByName.get(name)).filter(Boolean);
                sgItems.forEach((i) => assigned.add(i.name));
                return { ...sg, items: sgItems };
            })
            .filter((sg) => sg.items.length > 0);

        const uncategorized = items.filter((i) => !assigned.has(i.name));
        if (uncategorized.length > 0) {
            built.push({
                key: fallbackKey,
                title: fallbackTitle,
                dotClass: 'bg-slate-400',
                items: uncategorized,
            });
        }
        return built;
    }, [groups, items, fallbackKey, fallbackTitle]);

    if (sections.length === 0) {
        return (
            <div className="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                {emptyText}
            </div>
        );
    }

    return (
        <div className="p-3.5 space-y-3 bg-slate-50/70 dark:bg-slate-900/40">
            {sections.map((sg) => {
                const sgNames = sg.items.map((i) => i.name);
                const sgEnabled = sgNames.filter((n) => rolePerms.has(n)).length;
                const sgAllSelected = sgNames.length > 0 && sgEnabled === sgNames.length;

                return (
                    <div
                        key={sg.key}
                        className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden"
                    >
                        <div className="flex items-center justify-between gap-2 px-3.5 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80">
                            <div className="flex items-center gap-2 min-w-0">
                                <span className={`w-2 h-2 rounded-full shrink-0 ${sg.dotClass}`} />
                                <span className="text-xs font-bold text-slate-800 dark:text-slate-100">
                                    {sg.title}
                                </span>
                                <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums shrink-0">
                                    ({sgEnabled}/{sg.items.length})
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={() => toggleSubGroupPerms(sgNames)}
                                className={`text-[11px] font-bold px-2.5 py-0.5 rounded border transition-colors duration-150 shrink-0 ${
                                    sgAllSelected
                                        ? 'bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border-primary-200 dark:border-primary-800/70'
                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400 dark:hover:border-slate-500'
                                }`}
                            >
                                {sgAllSelected ? 'إلغاء المجموعة' : 'تحديد المجموعة'}
                            </button>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2">
                            {sg.items.map(renderPermissionRow)}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

// ── Shared Form Classes ───────────────────────────────────────────────────────
const inputClass =
    'w-full bg-white dark:bg-slate-900/70 text-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-md px-3.5 py-2 text-sm focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 outline-none transition-colors duration-150 disabled:opacity-60 disabled:bg-slate-50 dark:disabled:bg-slate-800';

const btnSecondaryClass =
    'px-4 py-2 text-sm font-bold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors duration-150';

const btnPrimaryClass =
    'px-5 py-2 text-sm font-bold text-white bg-primary-600 hover:bg-primary-700 rounded-md transition-colors duration-150 disabled:opacity-50 disabled:cursor-not-allowed';

// ── Main ──────────────────────────────────────────────────────────────────────
export default function PermissionsIndex({ roles = [], permissions = [], modules: modulesProp = [] }) {
    const { flash } = usePage().props;

    const [selectedRole, setSelectedRole] = useState(roles[0] ?? null);
    const [rolePerms, setRolePerms] = useState(() => new Set(roles[0]?.permissions ?? []));
    const [saving, setSaving] = useState(false);

    // Role modals
    const [showAdd, setShowAdd] = useState(false);
    const [showDel, setShowDel] = useState(null);
    const [newRoleName, setNewRoleName] = useState('');
    const [newRoleAccessType, setNewRoleAccessType] = useState('dashboard');
    const [newRoleSupMode, setNewRoleSupMode] = useState('none');
    const [newRoleScopeCategory, setNewRoleScopeCategory] = useState('custom');
    const [newRoleScopeDims, setNewRoleScopeDims] = useState(['sections', 'grades', 'teachers']);
    const [newRoleEmptyPolicy, setNewRoleEmptyPolicy] = useState('strict_empty');
    const [showEditRole, setShowEditRole] = useState(false);
    const [editRoleData, setEditRoleData] = useState(null);

    // Filters & UI state
    const [expandedModules, setExpandedModules] = useState({});
    const [searchQuery, setSearchQuery] = useState('');
    const [roleSearch, setRoleSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all'); // 'all' | 'enabled' | 'disabled'
    const [pendingRoleSwitch, setPendingRoleSwitch] = useState(null);

    // Edit-module modal state
    const [editingPerm, setEditingPerm] = useState(null);
    const [editTargetModule, setEditTargetModule] = useState('');
    const [editSaving, setEditSaving] = useState(false);

    // Module management state
    const [showAddModule, setShowAddModule] = useState(false);
    const [showDelModule, setShowDelModule] = useState(null);
    const [newModuleKey, setNewModuleKey] = useState('');
    const [newModuleLabel, setNewModuleLabel] = useState('');
    const [moduleSaving, setModuleSaving] = useState(false);
    const [activeTab, setActiveTab] = useState('permissions'); // 'permissions' | 'modules'

    // Keep selectedRole and rolePerms synced with fresh server props after save/CRUD
    useEffect(() => {
        if (roles.length === 0) {
            setSelectedRole(null);
            setRolePerms(new Set());
            return;
        }
        const matched = selectedRole ? roles.find((r) => r.id === selectedRole.id) : null;
        const nextRole = matched ?? roles[0];
        setSelectedRole(nextRole);
        setRolePerms(new Set(nextRole.permissions ?? []));
    }, [roles]);

    const allModules = useMemo(() => modulesProp.map((m) => m.key), [modulesProp]);

    const appPermissionSet = useMemo(
        () => new Set(MOBILE_PERMISSION_GROUPS.flatMap((group) => group.permissions)),
        []
    );

    const moduleLabels = useMemo(() => {
        const map = { ...FALLBACK_MODULE_LABELS };
        modulesProp.forEach((m) => {
            map[m.key] = m.label;
        });
        return map;
    }, [modulesProp]);

    const moduleLabel = useCallback((m) => moduleLabels[m] ?? m, [moduleLabels]);

    // Group mobile permissions into a dedicated top section
    const groupedPermissions = useMemo(() => {
        const result = [];
        const mobileItems = [];

        permissions.forEach((group) => {
            const moduleItems = [];
            group.items.forEach((perm) => {
                const enriched = { ...perm, originalModule: group.module };
                if (appPermissionSet.has(perm.name)) {
                    mobileItems.push(enriched);
                } else {
                    moduleItems.push(enriched);
                }
            });
            result.push({ module: group.module, items: moduleItems });
        });

        if (mobileItems.length > 0) {
            result.unshift({ module: 'mobile_app', items: mobileItems });
        }

        return result;
    }, [permissions, appPermissionSet]);

    const totalPermissionsCount = useMemo(
        () => permissions.reduce((acc, group) => acc + (group.items?.length || 0), 0),
        [permissions]
    );

    // Filter roles sidebar
    const filteredRoles = useMemo(() => {
        const q = roleSearch.trim().toLowerCase();
        if (!q) return roles;
        return roles.filter(
            (r) =>
                r.name.toLowerCase().includes(q) ||
                accessTypeLabel(r.access_type).toLowerCase().includes(q) ||
                String(r.access_type || '').toLowerCase().includes(q)
        );
    }, [roles, roleSearch]);

    // Unsaved changes summary relative to selectedRole.permissions
    const diffSummary = useMemo(() => {
        const baseline = new Set(selectedRole?.permissions ?? []);
        let added = 0;
        let removed = 0;
        rolePerms.forEach((p) => {
            if (!baseline.has(p)) added += 1;
        });
        baseline.forEach((p) => {
            if (!rolePerms.has(p)) removed += 1;
        });
        return { added, removed, hasChanges: added > 0 || removed > 0 };
    }, [rolePerms, selectedRole]);

    // Search + status filter across all modules & all 4 sub-group definitions
    const isFiltering = searchQuery.trim() !== '' || statusFilter !== 'all';

    const filteredGroupedPermissions = useMemo(() => {
        const query = searchQuery.trim().toLowerCase();

        return groupedPermissions
            .map((group) => {
                let items = group.items;

                if (query) {
                    const label = moduleLabel(group.module).toLowerCase();
                    const matchesModule =
                        label.includes(query) || group.module.toLowerCase().includes(query);

                    if (!matchesModule) {
                        const subConfig = SUB_GROUP_CONFIG[group.module];
                        const matchedSubGroupPerms = subConfig
                            ? new Set(
                                  subConfig.groups
                                      .filter((sg) => sg.title.toLowerCase().includes(query))
                                      .flatMap((sg) => sg.permissions)
                              )
                            : new Set();

                        items = items.filter(
                            (item) =>
                                item.name.toLowerCase().includes(query) ||
                                matchedSubGroupPerms.has(item.name)
                        );
                    }
                }

                if (statusFilter === 'enabled') {
                    items = items.filter((item) => rolePerms.has(item.name));
                } else if (statusFilter === 'disabled') {
                    items = items.filter((item) => !rolePerms.has(item.name));
                }

                return { ...group, items };
            })
            .filter((group) => {
                if (!isFiltering) return true;
                return group.items.length > 0;
            });
    }, [groupedPermissions, searchQuery, statusFilter, rolePerms, moduleLabel, isFiltering]);

    const applyRoleSelection = (role) => {
        setSelectedRole(role);
        setRolePerms(new Set(role.permissions ?? []));
        setPendingRoleSwitch(null);
    };

    const requestSelectRole = (role) => {
        if (!role || role.id === selectedRole?.id) return;
        if (diffSummary.hasChanges) {
            setPendingRoleSwitch(role);
            return;
        }
        applyRoleSelection(role);
    };

    const discardChanges = () => {
        if (!selectedRole) return;
        setRolePerms(new Set(selectedRole.permissions ?? []));
    };

    const togglePerm = (permName) => {
        setRolePerms((prev) => {
            const next = new Set(prev);
            next.has(permName) ? next.delete(permName) : next.add(permName);
            return next;
        });
    };

    const savePermissions = () => {
        if (!selectedRole) return;
        setSaving(true);
        router.post(
            route('admin.roles.permissions', selectedRole.id),
            { permissions: [...rolePerms] },
            { onFinish: () => setSaving(false) }
        );
    };

    const addRole = (e) => {
        e.preventDefault();
        router.post(
            route('admin.roles.store'),
            {
                name: newRoleName,
                access_type: newRoleAccessType,
                supervision_mode: newRoleSupMode,
                scope_category: newRoleSupMode === 'scoped' ? newRoleScopeCategory : null,
                scope_dimensions: newRoleSupMode === 'scoped' ? newRoleScopeDims : [],
                empty_scope_policy: newRoleEmptyPolicy,
            },
            {
                onFinish: () => {
                    setShowAdd(false);
                    setNewRoleName('');
                    setNewRoleAccessType('dashboard');
                    setNewRoleSupMode('none');
                    setNewRoleScopeCategory('custom');
                    setNewRoleScopeDims(['sections', 'grades', 'teachers']);
                    setNewRoleEmptyPolicy('strict_empty');
                },
            }
        );
    };

    const updateRole = (e) => {
        e.preventDefault();
        if (!editRoleData) return;
        router.patch(
            route('admin.roles.update', editRoleData.id),
            {
                name: editRoleData.name,
                access_type: editRoleData.access_type,
                supervision_mode: editRoleData.supervision_mode || 'none',
                scope_category:
                    editRoleData.supervision_mode === 'scoped'
                        ? editRoleData.scope_category || 'custom'
                        : null,
                scope_dimensions:
                    editRoleData.supervision_mode === 'scoped'
                        ? editRoleData.scope_dimensions || ['sections', 'grades', 'teachers']
                        : [],
                empty_scope_policy: editRoleData.empty_scope_policy || 'strict_empty',
            },
            {
                onSuccess: () => {
                    setShowEditRole(false);
                    setEditRoleData(null);
                },
            }
        );
    };

    const deleteRole = () => {
        if (!showDel) return;
        router.delete(route('admin.roles.destroy', showDel.id), {
            onFinish: () => setShowDel(null),
        });
    };

    const toggleModule = (module) => {
        setExpandedModules((p) => ({ ...p, [module]: p[module] === false ? true : false }));
    };

    const expandAllModules = () => {
        const next = {};
        groupedPermissions.forEach((g) => {
            next[g.module] = true;
        });
        setExpandedModules(next);
    };

    const collapseAllModules = () => {
        const next = {};
        groupedPermissions.forEach((g) => {
            next[g.module] = false;
        });
        setExpandedModules(next);
    };

    const jumpToModule = (module) => {
        setExpandedModules((p) => ({ ...p, [module]: true }));
        requestAnimationFrame(() => {
            const el = document.getElementById(`perm-module-${module}`);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    };

    // Edit-module handlers
    const openEditModule = (perm, currentModule) => {
        setEditingPerm({ ...perm, module: currentModule });
        setEditTargetModule(currentModule);
    };

    const saveEditModule = () => {
        if (!editingPerm || editTargetModule === editingPerm.module) {
            setEditingPerm(null);
            return;
        }
        setEditSaving(true);
        router.patch(
            route('admin.permissions.update-module', editingPerm.id),
            { module: editTargetModule },
            {
                onSuccess: () => setEditingPerm(null),
                onFinish: () => setEditSaving(false),
            }
        );
    };

    // Module management handlers
    const createModule = (e) => {
        e.preventDefault();
        setModuleSaving(true);
        router.post(
            route('admin.permission-modules.store'),
            { key: newModuleKey, label: newModuleLabel },
            {
                onSuccess: () => {
                    setShowAddModule(false);
                    setNewModuleKey('');
                    setNewModuleLabel('');
                },
                onFinish: () => setModuleSaving(false),
            }
        );
    };

    const deleteModule = () => {
        if (!showDelModule) return;
        router.delete(route('admin.permission-modules.destroy', showDelModule.key), {
            onFinish: () => setShowDelModule(null),
        });
    };

    const allPermsInModule = (module) =>
        groupedPermissions.find((p) => p.module === module)?.items.map((i) => i.name) ?? [];

    const allModuleSelected = (module) => {
        const names = allPermsInModule(module);
        return names.length > 0 && names.every((n) => rolePerms.has(n));
    };

    const toggleModulePerms = (module) => {
        const names = allPermsInModule(module);
        setRolePerms((prev) => {
            const next = new Set(prev);
            if (names.every((n) => next.has(n))) {
                names.forEach((n) => next.delete(n));
            } else {
                names.forEach((n) => next.add(n));
            }
            return next;
        });
    };

    const toggleSubGroupPerms = (names) => {
        setRolePerms((prev) => {
            const next = new Set(prev);
            if (names.every((n) => next.has(n))) {
                names.forEach((n) => next.delete(n));
            } else {
                names.forEach((n) => next.add(n));
            }
            return next;
        });
    };

    const activePercentage =
        totalPermissionsCount > 0 ? Math.round((rolePerms.size / totalPermissionsCount) * 100) : 0;

    return (
        <AdminLayout activeMenu="الصلاحيات">
            <Head title="إدارة الأدوار والصلاحيات | النظام الإداري" />

            {flash?.success && (
                <div className="mb-4 flex items-center gap-2.5 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200 px-4 py-3 rounded-lg text-sm font-semibold">
                    <Check size={16} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                    <span>{flash.success}</span>
                </div>
            )}

            {flash?.error && (
                <div className="mb-4 flex items-center gap-2.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200 px-4 py-3 rounded-lg text-sm font-semibold">
                    <AlertTriangle size={16} className="text-rose-600 dark:text-rose-400 shrink-0" />
                    <span>{flash.error}</span>
                </div>
            )}

            {/* ── Flat Enterprise Header ── */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg px-5 py-4 mb-5">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Shield size={20} className="text-primary-600 dark:text-primary-400" />
                            <span>إدارة الأدوار والصلاحيات</span>
                        </h1>
                        <p className="text-slate-500 dark:text-slate-400 mt-1 text-xs font-medium tabular-nums">
                            {roles.length} دوراً مسجلاً • {totalPermissionsCount} صلاحية عبر {modulesProp.length} قسماً — تحكم دقيق في صلاحيات كل دور
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setShowAddModule(true)}
                            className={`flex items-center gap-1.5 ${btnSecondaryClass}`}
                        >
                            <FolderSymlink size={15} />
                            <span>قسم جديد</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowAdd(true)}
                            className={`flex items-center gap-1.5 ${btnPrimaryClass}`}
                        >
                            <Plus size={16} />
                            <span>دور جديد</span>
                        </button>
                    </div>
                </div>
            </div>

            {/* ── Tabs ── */}
            <div className="inline-flex items-center gap-1 mb-5 bg-slate-100 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700/80 p-1 rounded-md">
                <button
                    type="button"
                    onClick={() => setActiveTab('permissions')}
                    className={`px-4 py-1.5 text-xs font-bold rounded transition-colors duration-150 ${
                        activeTab === 'permissions'
                            ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 border border-slate-200/80 dark:border-slate-700 shadow-xs'
                            : 'text-slate-600 dark:text-slate-400 border border-transparent hover:text-slate-900 dark:hover:text-slate-200'
                    }`}
                >
                    الأدوار والصلاحيات
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('modules')}
                    className={`flex items-center gap-1.5 px-4 py-1.5 text-xs font-bold rounded transition-colors duration-150 ${
                        activeTab === 'modules'
                            ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 border border-slate-200/80 dark:border-slate-700 shadow-xs'
                            : 'text-slate-600 dark:text-slate-400 border border-transparent hover:text-slate-900 dark:hover:text-slate-200'
                    }`}
                >
                    <FolderSymlink size={13} />
                    <span>إدارة الأقسام</span>
                    <span className="text-[11px] bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 px-1.5 py-0.5 rounded font-bold tabular-nums">
                        {modulesProp.length}
                    </span>
                </button>
            </div>

            {activeTab === 'permissions' ? (
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    {/* ── Right Sidebar: Sticky Roles List ── */}
                    <div className="lg:col-span-3 lg:sticky lg:top-4">
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="px-3.5 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 space-y-2.5">
                                <div className="flex items-center justify-between">
                                    <h2 className="text-xs font-bold text-slate-800 dark:text-slate-100">
                                        الأدوار المتاحة
                                    </h2>
                                    <span className="text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-1.5 py-0.5 rounded tabular-nums">
                                        {filteredRoles.length}/{roles.length}
                                    </span>
                                </div>
                                <div className="relative">
                                    <Search
                                        size={14}
                                        className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                                    />
                                    <input
                                        type="text"
                                        placeholder="بحث في الأدوار..."
                                        value={roleSearch}
                                        onChange={(e) => setRoleSearch(e.target.value)}
                                        className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md pr-8 pl-7 py-1.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 outline-none transition-colors duration-150"
                                    />
                                    {roleSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setRoleSearch('')}
                                            className="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                                            aria-label="مسح بحث الأدوار"
                                        >
                                            <X size={12} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <ul className="max-h-[calc(100vh-240px)] overflow-y-auto divide-y divide-slate-200/80 dark:divide-slate-800">
                                {filteredRoles.map((role) => {
                                    const isSelected = selectedRole?.id === role.id;
                                    const permsCount = role.permissions?.length ?? 0;

                                    return (
                                        <li
                                            key={role.id}
                                            onClick={() => requestSelectRole(role)}
                                            className={`flex items-center justify-between gap-2 px-3.5 py-2.5 cursor-pointer transition-colors duration-150 ${
                                                isSelected
                                                    ? 'bg-primary-50/70 dark:bg-primary-950/35 border-r-3 border-r-primary-600'
                                                    : 'hover:bg-slate-50 dark:hover:bg-slate-800/50 border-r-3 border-r-transparent'
                                            }`}
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p
                                                    className={`text-[13px] font-bold flex items-center gap-1.5 ${
                                                        isSelected
                                                            ? 'text-primary-800 dark:text-primary-300'
                                                            : 'text-slate-800 dark:text-slate-200'
                                                    }`}
                                                >
                                                    <span className="truncate">{role.name}</span>
                                                    {role.is_system_role && (
                                                        <Shield
                                                            size={12}
                                                            className="text-primary-500 shrink-0"
                                                            title="دور أساسي بالنظام"
                                                        />
                                                    )}
                                                </p>
                                                <div className="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                                    <span className="inline-flex items-center gap-0.5" title="عدد المستخدمين">
                                                        <Users size={11} />
                                                        {role.users_count}
                                                    </span>
                                                    <span className="text-slate-300 dark:text-slate-600">•</span>
                                                    <span title="الصلاحيات المفعّلة">{permsCount} صلاحية</span>
                                                    <span className="text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 px-1.5 py-0.5 rounded">
                                                        {accessTypeLabel(role.access_type)}
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-0.5 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        setEditRoleData(role);
                                                        setShowEditRole(true);
                                                    }}
                                                    className="p-1.5 rounded text-slate-400 hover:text-primary-600 dark:hover:text-primary-400 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors duration-150"
                                                    title="تعديل الدور"
                                                >
                                                    <Pencil size={13} />
                                                </button>
                                                {!role.is_system_role && (
                                                    <button
                                                        type="button"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setShowDel(role);
                                                        }}
                                                        className="p-1.5 rounded text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors duration-150"
                                                        title="حذف الدور"
                                                    >
                                                        <Trash2 size={13} />
                                                    </button>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                                {filteredRoles.length === 0 && (
                                    <li className="px-4 py-8 text-center text-slate-500 dark:text-slate-400 text-xs">
                                        {roleSearch ? 'لا توجد أدوار مطابقة للبحث' : 'لا توجد أدوار بعد'}
                                    </li>
                                )}
                            </ul>
                        </div>
                    </div>

                    {/* ── Left Main Panel: Permissions Workspace ── */}
                    <div className="lg:col-span-9">
                        {selectedRole ? (
                            <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                {/* Sticky Toolbar */}
                                <div className="sticky top-0 z-20 bg-white/95 dark:bg-slate-900/95 backdrop-blur-sm border-b border-slate-200 dark:border-slate-700/80 rounded-t-lg px-4 py-3 space-y-3">
                                    {/* Row 1: Role Title + Unsaved Indicator + Actions */}
                                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="text-sm font-bold text-slate-900 dark:text-white">
                                                    صلاحيات دور:{' '}
                                                    <span className="text-primary-700 dark:text-primary-400">
                                                        {selectedRole.name}
                                                    </span>
                                                </h2>
                                                <span className="text-[11px] font-bold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 px-2 py-0.5 rounded tabular-nums">
                                                    {rolePerms.size} / {totalPermissionsCount} ({activePercentage}%)
                                                </span>
                                                {diffSummary.hasChanges && (
                                                    <span className="inline-flex items-center gap-1.5 text-[11px] font-bold bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800/70 text-amber-800 dark:text-amber-300 px-2 py-0.5 rounded tabular-nums">
                                                        <span>تغييرات غير محفوظة:</span>
                                                        {diffSummary.added > 0 && (
                                                            <span className="text-emerald-700 dark:text-emerald-400">
                                                                +{diffSummary.added}
                                                            </span>
                                                        )}
                                                        {diffSummary.removed > 0 && (
                                                            <span className="text-rose-700 dark:text-rose-400">
                                                                -{diffSummary.removed}
                                                            </span>
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-2 shrink-0">
                                            {diffSummary.hasChanges && (
                                                <button
                                                    type="button"
                                                    onClick={discardChanges}
                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors duration-150"
                                                >
                                                    <RotateCcw size={13} />
                                                    <span>تراجع</span>
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={savePermissions}
                                                disabled={saving}
                                                className={`inline-flex items-center justify-center gap-1.5 px-4 py-1.5 text-xs font-bold text-white rounded-md transition-colors duration-150 disabled:opacity-60 ${
                                                    diffSummary.hasChanges
                                                        ? 'bg-emerald-600 hover:bg-emerald-700'
                                                        : 'bg-primary-600 hover:bg-primary-700'
                                                }`}
                                            >
                                                <Check size={14} />
                                                <span>{saving ? 'جاري الحفظ...' : 'حفظ التغييرات'}</span>
                                            </button>
                                        </div>
                                    </div>

                                    {/* Row 2: Search + Status Filter + Expand/Collapse */}
                                    <div className="flex flex-col md:flex-row md:items-center gap-2.5">
                                        <div className="relative flex-1 min-w-0">
                                            <Search
                                                size={15}
                                                className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                                            />
                                            <input
                                                type="text"
                                                placeholder="بحث في اسم الصلاحية أو القسم أو المجموعة الفرعية..."
                                                value={searchQuery}
                                                onChange={(e) => setSearchQuery(e.target.value)}
                                                className="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-md pr-9 pl-8 py-1.5 text-xs text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 outline-none transition-colors duration-150"
                                            />
                                            {searchQuery && (
                                                <button
                                                    type="button"
                                                    onClick={() => setSearchQuery('')}
                                                    className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200"
                                                    aria-label="مسح البحث"
                                                >
                                                    <X size={14} />
                                                </button>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                                            {/* Status Filter */}
                                            <div className="inline-flex items-center bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md p-0.5">
                                                {[
                                                    { key: 'all', label: 'الكل' },
                                                    { key: 'enabled', label: 'المفعّلة' },
                                                    { key: 'disabled', label: 'غير المفعّلة' },
                                                ].map((f) => (
                                                    <button
                                                        key={f.key}
                                                        type="button"
                                                        onClick={() => setStatusFilter(f.key)}
                                                        className={`px-2.5 py-1 text-[11px] font-bold rounded transition-colors duration-150 ${
                                                            statusFilter === f.key
                                                                ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 border border-slate-200/80 dark:border-slate-700'
                                                                : 'text-slate-600 dark:text-slate-400 border border-transparent hover:text-slate-900 dark:hover:text-slate-200'
                                                        }`}
                                                    >
                                                        {f.label}
                                                    </button>
                                                ))}
                                            </div>

                                            {/* Expand / Collapse All */}
                                            <div className="inline-flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    onClick={expandAllModules}
                                                    title="فتح جميع الأقسام"
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors duration-150"
                                                >
                                                    <ChevronsUpDown size={13} />
                                                    <span>فتح الكل</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={collapseAllModules}
                                                    title="طي جميع الأقسام"
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors duration-150"
                                                >
                                                    <ChevronsDownUp size={13} />
                                                    <span>طي الكل</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Row 3: Quick-Jump Module Chips */}
                                    {groupedPermissions.length > 0 && (
                                        <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                                            {groupedPermissions.map(({ module, items }) => {
                                                if (items.length === 0) return null;
                                                const en = items.filter((i) => rolePerms.has(i.name)).length;
                                                const full = en === items.length;
                                                return (
                                                    <button
                                                        key={module}
                                                        type="button"
                                                        onClick={() => jumpToModule(module)}
                                                        className={`inline-flex items-center gap-1.5 px-2 py-1 text-[11px] font-semibold rounded border whitespace-nowrap shrink-0 transition-colors duration-150 ${
                                                            full
                                                                ? 'bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border-primary-200 dark:border-primary-800/70'
                                                                : en > 0
                                                                  ? 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:border-primary-400'
                                                                  : 'bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                        }`}
                                                    >
                                                        <span>{moduleLabel(module)}</span>
                                                        <span className="text-[10px] font-bold opacity-80 tabular-nums">
                                                            {en}/{items.length}
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {/* Modules List */}
                                <div className="p-4 space-y-3.5">
                                    {filteredGroupedPermissions.length === 0 && (
                                        <div className="text-center py-12 text-slate-500 dark:text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50/50 dark:bg-slate-800/20">
                                            <Lock size={28} className="mx-auto mb-2 opacity-40" />
                                            <p className="text-sm font-medium">
                                                {isFiltering
                                                    ? 'لا توجد صلاحيات مطابقة للبحث أو الفلتر المحدد'
                                                    : 'لا توجد صلاحيات معرَّفة في النظام بعد'}
                                            </p>
                                            {isFiltering && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setSearchQuery('');
                                                        setStatusFilter('all');
                                                    }}
                                                    className="mt-3 text-xs font-bold text-primary-600 dark:text-primary-400 hover:underline"
                                                >
                                                    إعادة ضبط البحث والفلتر
                                                </button>
                                            )}
                                        </div>
                                    )}

                                    {filteredGroupedPermissions.map(({ module, items }) => {
                                        const fullItems =
                                            groupedPermissions.find((g) => g.module === module)?.items ?? items;
                                        const enabledInModule = fullItems.filter((i) =>
                                            rolePerms.has(i.name)
                                        ).length;
                                        const allSelected =
                                            fullItems.length > 0 && allModuleSelected(module);
                                        const isExpanded =
                                            isFiltering || expandedModules[module] !== false;
                                        const isMobileModule = module === 'mobile_app';
                                        const subConfig = SUB_GROUP_CONFIG[module];

                                        const renderPermissionRow = (perm) => {
                                            const enabled = rolePerms.has(perm.name);
                                            return (
                                                <div
                                                    key={perm.name}
                                                    className={`flex items-center justify-between gap-3 px-3.5 py-2.5 border-b border-slate-100 dark:border-slate-800/80 md:odd:border-l md:odd:border-slate-100 dark:md:odd:border-slate-800/80 transition-colors duration-150 group/perm ${
                                                        enabled
                                                            ? 'bg-primary-50/35 dark:bg-primary-950/20'
                                                            : 'hover:bg-slate-50 dark:hover:bg-slate-800/40'
                                                    }`}
                                                >
                                                    <div className="flex items-start gap-2 min-w-0 flex-1">
                                                        <p
                                                            className={`text-[13px] leading-snug break-words ${
                                                                enabled
                                                                    ? 'font-semibold text-slate-900 dark:text-white'
                                                                    : 'font-medium text-slate-600 dark:text-slate-400'
                                                            }`}
                                                        >
                                                            {perm.name}
                                                        </p>
                                                        {!isMobileModule &&
                                                            appPermissionSet.has(perm.name) && (
                                                                <span
                                                                    className="inline-flex items-center gap-1 text-[10px] bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800/70 px-1.5 py-0.5 rounded font-bold shrink-0"
                                                                    title="متاحة في تطبيق الجوال"
                                                                >
                                                                    <Smartphone size={10} />
                                                                    <span>تطبيق</span>
                                                                </span>
                                                            )}
                                                    </div>
                                                    <div className="flex items-center gap-2 shrink-0">
                                                        <button
                                                            type="button"
                                                            title="نقل الصلاحية لقسم آخر"
                                                            onClick={() =>
                                                                openEditModule(
                                                                    perm,
                                                                    perm.originalModule ?? module
                                                                )
                                                            }
                                                            className="p-1 rounded text-slate-400 opacity-50 group-hover/perm:opacity-100 hover:text-primary-600 dark:hover:text-primary-400 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors duration-150"
                                                        >
                                                            <FolderSymlink size={13} />
                                                        </button>
                                                        <PermissionToggle
                                                            enabled={enabled}
                                                            label={perm.name}
                                                            onChange={() => togglePerm(perm.name)}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        };

                                        return (
                                            <div
                                                key={module}
                                                id={`perm-module-${module}`}
                                                className={`scroll-mt-44 rounded-lg overflow-hidden border bg-white dark:bg-slate-900 ${
                                                    isMobileModule
                                                        ? 'border-primary-300 dark:border-primary-700/70 border-r-4 border-r-primary-600'
                                                        : 'border-slate-200 dark:border-slate-700/80'
                                                }`}
                                            >
                                                <div
                                                    onClick={() => toggleModule(module)}
                                                    className={`flex items-center justify-between gap-3 px-4 py-2.5 cursor-pointer select-none border-b border-slate-200 dark:border-slate-700/80 ${
                                                        isExpanded ? '' : 'border-b-0'
                                                    } ${
                                                        isMobileModule
                                                            ? 'bg-primary-50/40 dark:bg-primary-950/25'
                                                            : 'bg-slate-50 dark:bg-slate-800/60'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-2 flex-wrap min-w-0">
                                                        {isMobileModule ? (
                                                            <span className="w-6 h-6 rounded-md bg-primary-100 dark:bg-primary-900/50 text-primary-700 dark:text-primary-300 flex items-center justify-center shrink-0">
                                                                <Smartphone size={14} />
                                                            </span>
                                                        ) : (
                                                            <Shield
                                                                size={14}
                                                                className="text-primary-600 dark:text-primary-400 shrink-0"
                                                            />
                                                        )}
                                                        <span className="text-[13px] font-bold text-slate-900 dark:text-white">
                                                            {moduleLabel(module)}
                                                        </span>
                                                        <span className="text-[11px] px-1.5 py-0.5 rounded font-bold tabular-nums bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                                                            {enabledInModule} / {fullItems.length} مفعّلة
                                                        </span>
                                                        {isFiltering && items.length !== fullItems.length && (
                                                            <span className="text-[10px] px-1.5 py-0.5 rounded font-bold tabular-nums bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 text-amber-700 dark:text-amber-300">
                                                                مطابق: {items.length}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="flex items-center gap-2 shrink-0">
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                toggleModulePerms(module);
                                                            }}
                                                            className={`text-[11px] font-bold px-2.5 py-1 rounded-md border transition-colors duration-150 ${
                                                                allSelected
                                                                    ? 'bg-primary-600 text-white border-primary-600'
                                                                    : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-primary-400'
                                                            }`}
                                                        >
                                                            {allSelected ? 'إلغاء الكل' : 'تحديد الكل'}
                                                        </button>
                                                        {isExpanded ? (
                                                            <ChevronUp
                                                                size={16}
                                                                className="text-slate-400 dark:text-slate-500"
                                                            />
                                                        ) : (
                                                            <ChevronDown
                                                                size={16}
                                                                className="text-slate-400 dark:text-slate-500"
                                                            />
                                                        )}
                                                    </div>
                                                </div>

                                                {isExpanded &&
                                                    (subConfig ? (
                                                        <SubGroupedPermissions
                                                            groups={subConfig.groups}
                                                            items={items}
                                                            rolePerms={rolePerms}
                                                            toggleSubGroupPerms={toggleSubGroupPerms}
                                                            renderPermissionRow={renderPermissionRow}
                                                            fallbackKey={subConfig.fallbackKey}
                                                            fallbackTitle={subConfig.fallbackTitle}
                                                            emptyText={subConfig.emptyText}
                                                        />
                                                    ) : (
                                                        <div className="grid grid-cols-1 md:grid-cols-2">
                                                            {items.length === 0 ? (
                                                                <div className="col-span-full py-6 text-center text-sm text-slate-500 dark:text-slate-400 bg-slate-50/40 dark:bg-slate-800/20">
                                                                    لا توجد صلاحيات في هذا القسم بعد
                                                                </div>
                                                            ) : (
                                                                items.map(renderPermissionRow)
                                                            )}
                                                        </div>
                                                    ))}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 flex items-center justify-center min-h-[300px]">
                                <div className="text-center text-slate-500 dark:text-slate-400">
                                    <Shield size={36} className="mx-auto mb-2.5 opacity-30" />
                                    <p className="text-sm font-medium">
                                        اختر دوراً من القائمة لعرض صلاحياته
                                    </p>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            ) : (
                /* ── Modules Management Tab ── */
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    {modulesProp.map((mod) => {
                        const isEmpty = mod.permissions_count === 0;
                        return (
                            <div
                                key={mod.key}
                                className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex flex-col justify-between transition-colors duration-150 hover:border-slate-300 dark:hover:border-slate-600"
                            >
                                <div>
                                    <div className="flex items-center justify-between mb-3">
                                        <div className="w-9 h-9 rounded-md bg-primary-50 dark:bg-primary-950/40 border border-primary-200/70 dark:border-primary-800/60 flex items-center justify-center text-primary-600 dark:text-primary-400">
                                            <FolderSymlink size={18} />
                                        </div>
                                        {mod.is_system && (
                                            <span
                                                className="text-[10px] bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 px-2 py-0.5 rounded font-bold"
                                                title="قسم أساسي بالنظام"
                                            >
                                                أساسي
                                            </span>
                                        )}
                                    </div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm mb-1">
                                        {mod.label}
                                    </h3>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400 font-mono bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 px-1.5 py-0.5 rounded inline-block">
                                        {mod.key}
                                    </p>
                                </div>
                                <div className="mt-4 flex items-center justify-between pt-3 border-t border-slate-200/80 dark:border-slate-800">
                                    <span className="text-xs font-semibold text-slate-600 dark:text-slate-400 tabular-nums">
                                        {mod.permissions_count} صلاحية
                                    </span>
                                    {isEmpty && !mod.is_system ? (
                                        <button
                                            type="button"
                                            onClick={() => setShowDelModule(mod)}
                                            className="text-xs text-rose-600 dark:text-rose-400 font-bold bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 hover:bg-rose-100 dark:hover:bg-rose-900/40 px-2.5 py-1 rounded-md transition-colors duration-150"
                                        >
                                            حذف
                                        </button>
                                    ) : (
                                        <span
                                            className="text-[11px] text-slate-400 dark:text-slate-500 font-medium"
                                            title="لا يمكن حذفه لأنه يحتوي على صلاحيات أو أنه أساسي"
                                        >
                                            لا يمكن الحذف
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                    {modulesProp.length === 0 && (
                        <div className="col-span-full py-12 text-center text-slate-500 dark:text-slate-400 text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg">
                            لا توجد أقسام مسجلة
                        </div>
                    )}
                </div>
            )}

            {/* ── Unsaved Changes Confirm Modal ── */}
            <Modal
                isOpen={!!pendingRoleSwitch}
                onClose={() => setPendingRoleSwitch(null)}
                title="تغييرات غير محفوظة"
            >
                <div className="space-y-4">
                    <div className="flex items-start gap-3 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 rounded-lg p-3.5">
                        <AlertTriangle
                            size={18}
                            className="text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"
                        />
                        <div className="text-xs text-amber-900 dark:text-amber-200 leading-relaxed">
                            لديك تعديلات غير محفوظة على دور{' '}
                            <strong>{selectedRole?.name}</strong>
                            <span className="font-bold tabular-nums">
                                {' '}
                                ({diffSummary.added > 0 ? `+${diffSummary.added}` : ''}
                                {diffSummary.added > 0 && diffSummary.removed > 0 ? ' / ' : ''}
                                {diffSummary.removed > 0 ? `-${diffSummary.removed}` : ''})
                            </span>
                            . هل تريد تجاهلها والانتقال إلى دور{' '}
                            <strong>{pendingRoleSwitch?.name}</strong>؟
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setPendingRoleSwitch(null)}
                            className={btnSecondaryClass}
                        >
                            البقاء للحفظ
                        </button>
                        <button
                            type="button"
                            onClick={() => applyRoleSelection(pendingRoleSwitch)}
                            className="px-4 py-2 text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-md transition-colors duration-150"
                        >
                            تجاهل والانتقال
                        </button>
                    </div>
                </div>
            </Modal>

            {/* ── Add Role Modal ── */}
            <Modal isOpen={showAdd} onClose={() => setShowAdd(false)} title="إضافة دور جديد">
                <form onSubmit={addRole} className="space-y-4">
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            اسم الدور <span className="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            required
                            placeholder="مثال: وكيل مدرسة، أمين المختبر..."
                            className={inputClass}
                            value={newRoleName}
                            onChange={(e) => setNewRoleName(e.target.value)}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            نوع واجهة الوصول
                        </label>
                        <select
                            className={inputClass}
                            value={newRoleAccessType}
                            onChange={(e) => setNewRoleAccessType(e.target.value)}
                        >
                            <option value="dashboard">لوحة التحكم</option>
                            <option value="app">التطبيق</option>
                            <option value="both">الكل (لوحة التحكم والتطبيق)</option>
                        </select>
                    </div>
                    <div className="p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-3">
                        <label className="block text-xs font-bold text-slate-900 dark:text-white">
                            طبيعة النطاق الإشرافي للدور
                        </label>
                        <select
                            className={`${inputClass} text-xs font-semibold`}
                            value={newRoleSupMode}
                            onChange={(e) => setNewRoleSupMode(e.target.value)}
                        >
                            <option value="none">دور غير إشرافي (عادي)</option>
                            <option value="branch_wide">إشراف شامل على مستوى الفرع بالكامل</option>
                            <option value="scoped">إشراف مقيد بنطاق ديناميكي (يظهر في مركز النطاقات)</option>
                        </select>
                        {newRoleSupMode === 'scoped' && (
                            <>
                                <select
                                    className={`${inputClass} text-xs font-semibold`}
                                    value={newRoleScopeCategory}
                                    onChange={(e) => setNewRoleScopeCategory(e.target.value)}
                                >
                                    <option value="academic_leadership">قيادة مرحلة / وكالة</option>
                                    <option value="academic_guidance">توجيه أكاديمي / مواد</option>
                                    <option value="admin_supervision">إشراف إداري</option>
                                    <option value="custom">دور إشرافي مخصص</option>
                                </select>
                                <div className="flex flex-wrap gap-1.5">
                                    {SCOPE_DIMENSIONS.map((d) => {
                                        const active = newRoleScopeDims.includes(d.key);
                                        return (
                                            <button
                                                key={d.key}
                                                type="button"
                                                onClick={() =>
                                                    setNewRoleScopeDims((prev) =>
                                                        active
                                                            ? prev.filter((x) => x !== d.key)
                                                            : [...prev, d.key]
                                                    )
                                                }
                                                className={`px-2.5 py-1 rounded text-[11px] font-bold border transition-colors duration-150 ${
                                                    active
                                                        ? 'bg-primary-600 text-white border-primary-600'
                                                        : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                }`}
                                            >
                                                {d.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <select
                                    className={`${inputClass} text-xs font-semibold`}
                                    value={newRoleEmptyPolicy}
                                    onChange={(e) => setNewRoleEmptyPolicy(e.target.value)}
                                >
                                    <option value="strict_empty">عند فراغ النطاق: لا يرى شيئاً (آمن)</option>
                                    <option value="branch_fallback">عند فراغ النطاق: يرى الفرع بالكامل (عام)</option>
                                </select>
                            </>
                        )}
                    </div>
                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => setShowAdd(false)}
                            className={btnSecondaryClass}
                        >
                            إلغاء
                        </button>
                        <button type="submit" disabled={!newRoleName} className={btnPrimaryClass}>
                            إضافة الدور
                        </button>
                    </div>
                </form>
            </Modal>

            {/* ── Edit Role Modal ── */}
            <Modal
                isOpen={showEditRole}
                onClose={() => {
                    setShowEditRole(false);
                    setEditRoleData(null);
                }}
                title="تعديل بيانات الدور"
            >
                <form onSubmit={updateRole} className="space-y-4">
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            اسم الدور <span className="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            required
                            className={inputClass}
                            value={editRoleData?.name || ''}
                            onChange={(e) =>
                                setEditRoleData({ ...editRoleData, name: e.target.value })
                            }
                            disabled={editRoleData?.is_system_role}
                            title={
                                editRoleData?.is_system_role
                                    ? 'لا يمكن تعديل اسم الدور الأساسي'
                                    : ''
                            }
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            نوع واجهة الوصول
                        </label>
                        <select
                            className={inputClass}
                            value={editRoleData?.access_type || 'dashboard'}
                            onChange={(e) =>
                                setEditRoleData({ ...editRoleData, access_type: e.target.value })
                            }
                        >
                            <option value="dashboard">لوحة التحكم</option>
                            <option value="app">التطبيق</option>
                            <option value="both">الكل (لوحة التحكم والتطبيق)</option>
                        </select>
                    </div>
                    <div className="p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-3">
                        <label className="block text-xs font-bold text-slate-900 dark:text-white">
                            طبيعة النطاق الإشرافي للدور
                        </label>
                        <select
                            className={`${inputClass} text-xs font-semibold`}
                            value={editRoleData?.supervision_mode || 'none'}
                            onChange={(e) =>
                                setEditRoleData({
                                    ...editRoleData,
                                    supervision_mode: e.target.value,
                                })
                            }
                        >
                            <option value="none">دور غير إشرافي (عادي)</option>
                            <option value="branch_wide">إشراف شامل على مستوى الفرع بالكامل</option>
                            <option value="scoped">إشراف مقيد بنطاق ديناميكي (يظهر في مركز النطاقات)</option>
                        </select>
                        {editRoleData?.supervision_mode === 'scoped' && (
                            <>
                                <select
                                    className={`${inputClass} text-xs font-semibold`}
                                    value={editRoleData?.scope_category || 'custom'}
                                    onChange={(e) =>
                                        setEditRoleData({
                                            ...editRoleData,
                                            scope_category: e.target.value,
                                        })
                                    }
                                >
                                    <option value="academic_leadership">قيادة مرحلة / وكالة</option>
                                    <option value="academic_guidance">توجيه أكاديمي / مواد</option>
                                    <option value="admin_supervision">إشراف إداري</option>
                                    <option value="custom">دور إشرافي مخصص</option>
                                </select>
                                <div className="flex flex-wrap gap-1.5">
                                    {SCOPE_DIMENSIONS.map((d) => {
                                        const dims = editRoleData?.scope_dimensions || [];
                                        const active = dims.includes(d.key);
                                        return (
                                            <button
                                                key={d.key}
                                                type="button"
                                                onClick={() =>
                                                    setEditRoleData({
                                                        ...editRoleData,
                                                        scope_dimensions: active
                                                            ? dims.filter((x) => x !== d.key)
                                                            : [...dims, d.key],
                                                    })
                                                }
                                                className={`px-2.5 py-1 rounded text-[11px] font-bold border transition-colors duration-150 ${
                                                    active
                                                        ? 'bg-primary-600 text-white border-primary-600'
                                                        : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                }`}
                                            >
                                                {d.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <select
                                    className={`${inputClass} text-xs font-semibold`}
                                    value={editRoleData?.empty_scope_policy || 'strict_empty'}
                                    onChange={(e) =>
                                        setEditRoleData({
                                            ...editRoleData,
                                            empty_scope_policy: e.target.value,
                                        })
                                    }
                                >
                                    <option value="strict_empty">عند فراغ النطاق: لا يرى شيئاً (آمن)</option>
                                    <option value="branch_fallback">عند فراغ النطاق: يرى الفرع بالكامل (عام)</option>
                                </select>
                            </>
                        )}
                    </div>
                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => {
                                setShowEditRole(false);
                                setEditRoleData(null);
                            }}
                            className={btnSecondaryClass}
                        >
                            إلغاء
                        </button>
                        <button
                            type="submit"
                            disabled={!editRoleData?.name}
                            className={btnPrimaryClass}
                        >
                            حفظ التعديلات
                        </button>
                    </div>
                </form>
            </Modal>

            {/* ── Delete Role Modal ── */}
            <Modal isOpen={!!showDel} onClose={() => setShowDel(null)} title="حذف الدور">
                <div className="flex flex-col items-center text-center gap-4">
                    <div className="w-12 h-12 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 flex items-center justify-center">
                        <AlertTriangle size={24} className="text-rose-600 dark:text-rose-400" />
                    </div>
                    <div>
                        <p className="font-bold text-slate-900 dark:text-white text-sm mb-1">
                            تأكيد حذف الدور
                        </p>
                        <p className="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                            هل أنت متأكد من حذف دور &quot;{showDel?.name}&quot;؟ سيفقد جميع مستخدمي
                            هذا الدور صلاحياتهم المرتبطة به.
                        </p>
                    </div>
                    <div className="flex gap-2 w-full pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => setShowDel(null)}
                            className={`flex-1 ${btnSecondaryClass}`}
                        >
                            إلغاء
                        </button>
                        <button
                            type="button"
                            onClick={deleteRole}
                            className="flex-1 py-2 text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-md transition-colors duration-150"
                        >
                            حذف الدور
                        </button>
                    </div>
                </div>
            </Modal>

            {/* ── Edit Permission Module Modal ── */}
            <Modal
                isOpen={!!editingPerm}
                onClose={() => setEditingPerm(null)}
                title="نقل الصلاحية لقسم آخر"
            >
                {editingPerm && (
                    <div className="space-y-4">
                        <div className="bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-lg p-3.5 space-y-1.5">
                            <p className="text-[11px] text-slate-500 dark:text-slate-400 font-bold">
                                الصلاحية
                            </p>
                            <p className="font-bold text-slate-900 dark:text-white text-sm">
                                {editingPerm.name}
                            </p>
                            <div className="flex items-center gap-2 pt-1">
                                <span className="text-xs text-slate-500 dark:text-slate-400">
                                    القسم الحالي:
                                </span>
                                <span className="text-[11px] font-bold bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800/70 px-2 py-0.5 rounded">
                                    {moduleLabel(editingPerm.module)}
                                </span>
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                                <FolderSymlink
                                    size={13}
                                    className="inline ml-1 text-primary-600 dark:text-primary-400"
                                />
                                نقل إلى قسم:
                            </label>
                            <select
                                value={editTargetModule}
                                onChange={(e) => setEditTargetModule(e.target.value)}
                                className={inputClass}
                            >
                                {allModules.map((m) => (
                                    <option key={m} value={m}>
                                        {moduleLabel(m)} ({m})
                                    </option>
                                ))}
                            </select>
                        </div>

                        {editTargetModule !== editingPerm.module && (
                            <div className="flex items-start gap-2 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 rounded-md px-3 py-2.5">
                                <AlertTriangle
                                    size={14}
                                    className="text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"
                                />
                                <p className="text-xs text-amber-800 dark:text-amber-300 font-medium">
                                    سيتم نقل هذه الصلاحية بشكل دائم من{' '}
                                    <strong>{moduleLabel(editingPerm.module)}</strong> إلى{' '}
                                    <strong>{moduleLabel(editTargetModule)}</strong>.
                                </p>
                            </div>
                        )}

                        <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setEditingPerm(null)}
                                className={btnSecondaryClass}
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                onClick={saveEditModule}
                                disabled={editSaving || editTargetModule === editingPerm.module}
                                className={btnPrimaryClass}
                            >
                                {editSaving ? 'جاري النقل...' : 'تأكيد النقل'}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {/* ── Add Module Modal ── */}
            <Modal
                isOpen={showAddModule}
                onClose={() => setShowAddModule(false)}
                title="إضافة قسم جديد للصلاحيات"
            >
                <form onSubmit={createModule} className="space-y-4">
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            اسم القسم بالعربية <span className="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            required
                            placeholder="مثال: الإدارة المالية"
                            className={inputClass}
                            value={newModuleLabel}
                            onChange={(e) => setNewModuleLabel(e.target.value)}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                            المعرف البرمجي (Key) <span className="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            required
                            placeholder="مثال: finance_management"
                            className={`${inputClass} font-mono`}
                            value={newModuleKey}
                            onChange={(e) =>
                                setNewModuleKey(
                                    e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, '')
                                )
                            }
                        />
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            يجب أن يكون بالإنجليزية وبدون مسافات (استخدم _).
                        </p>
                    </div>
                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => setShowAddModule(false)}
                            className={btnSecondaryClass}
                        >
                            إلغاء
                        </button>
                        <button
                            type="submit"
                            disabled={!newModuleKey || !newModuleLabel || moduleSaving}
                            className={btnPrimaryClass}
                        >
                            {moduleSaving ? 'جاري الإضافة...' : 'إضافة القسم'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* ── Delete Module Modal ── */}
            <Modal
                isOpen={!!showDelModule}
                onClose={() => setShowDelModule(null)}
                title="حذف قسم الصلاحيات"
            >
                <div className="flex flex-col items-center text-center gap-4">
                    <div className="w-12 h-12 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 flex items-center justify-center">
                        <AlertTriangle size={24} className="text-rose-600 dark:text-rose-400" />
                    </div>
                    <div>
                        <p className="font-bold text-slate-900 dark:text-white text-sm mb-1">
                            تأكيد حذف القسم
                        </p>
                        <p className="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                            هل أنت متأكد من حذف قسم &quot;{showDelModule?.label}&quot; بشكل نهائي؟
                        </p>
                    </div>
                    <div className="flex gap-2 w-full pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => setShowDelModule(null)}
                            className={`flex-1 ${btnSecondaryClass}`}
                        >
                            إلغاء
                        </button>
                        <button
                            type="button"
                            onClick={deleteModule}
                            className="flex-1 py-2 text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-md transition-colors duration-150"
                        >
                            حذف القسم
                        </button>
                    </div>
                </div>
            </Modal>
        </AdminLayout>
    );
}
