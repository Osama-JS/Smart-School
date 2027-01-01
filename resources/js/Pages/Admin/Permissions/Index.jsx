import React, { useState, useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Shield, Plus, Trash2, Check, AlertTriangle, Users, Pencil,
    ChevronDown, ChevronUp, Lock, Smartphone, Search, FolderSymlink,
} from 'lucide-react';

// ── Modal ─────────────────────────────────────────────────────────────────────
function Modal({ isOpen, onClose, title, children }) {
    useEffect(() => {
        document.body.style.overflow = isOpen ? 'hidden' : '';
        return () => { document.body.style.overflow = ''; };
    }, [isOpen]);
    if (!isOpen) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div className="absolute inset-0 bg-dark-900/60 dark:bg-black/70 backdrop-blur-sm" onClick={onClose} />
            <div className="relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-md z-10 overflow-hidden border border-slate-100 dark:border-slate-800 animate-scale-in">
                <div className="flex items-center justify-between p-6 border-b border-slate-50 dark:border-slate-800">
                    <div className="text-lg font-bold text-dark-900 dark:text-white">{title}</div>
                    <button onClick={onClose} className="p-1.5 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-400 transition-colors">✕</button>
                </div>
                <div className="p-6">{children}</div>
            </div>
        </div>
    );
}

// ── Permission Toggle ─────────────────────────────────────────────────────────
function PermissionToggle({ enabled, onChange }) {
    return (
        <button
            type="button"
            onClick={() => onChange(!enabled)}
            className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full transition-colors duration-200 ease-in-out focus:outline-none ${
                enabled ? 'bg-primary-500' : 'bg-slate-200 dark:bg-slate-700'
            }`}
        >
            <span className={`pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${
                enabled ? '-translate-x-5' : 'translate-x-0'
            }`} />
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

// ── Transport Permission Sub-Groups (10 permissions across 4 groups) ──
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

// ── Report Center Permission Sub-Groups (12 new granular permissions) ──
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

// ── Main ─────────────────────────────────────────────────────────────────────
export default function PermissionsIndex({ roles = [], permissions = [], modules: modulesProp = [] }) {
    const { flash } = usePage().props;
    const [selectedRole, setSelectedRole] = useState(roles[0] ?? null);
    const [rolePerms, setRolePerms]       = useState(() => {
        const r = roles[0];
        return r ? new Set(r.permissions) : new Set();
    });
    const [saving, setSaving]     = useState(false);
    const [showAdd, setShowAdd]   = useState(false);
    const [showDel, setShowDel]   = useState(null);
    const [newRoleName, setNewRoleName] = useState('');
    const [newRoleAccessType, setNewRoleAccessType] = useState('dashboard');
    const [newRoleSupMode, setNewRoleSupMode] = useState('none');
    const [newRoleScopeCategory, setNewRoleScopeCategory] = useState('custom');
    const [newRoleScopeDims, setNewRoleScopeDims] = useState(['sections', 'grades', 'teachers']);
    const [newRoleEmptyPolicy, setNewRoleEmptyPolicy] = useState('strict_empty');
    const [showEditRole, setShowEditRole] = useState(false);
    const [editRoleData, setEditRoleData] = useState(null);
    const [expandedModules, setExpandedModules] = useState({});
    const [searchQuery, setSearchQuery] = useState('');

    // Edit-module modal state
    const [editingPerm, setEditingPerm]           = useState(null);
    const [editTargetModule, setEditTargetModule] = useState('');
    const [editSaving, setEditSaving]             = useState(false);

    // Module management state
    const [showAddModule, setShowAddModule] = useState(false);
    const [showDelModule, setShowDelModule] = useState(null); // module object
    const [newModuleKey, setNewModuleKey]   = useState('');
    const [newModuleLabel, setNewModuleLabel] = useState('');
    const [moduleSaving, setModuleSaving]   = useState(false);
    const [activeTab, setActiveTab]         = useState('permissions'); // 'permissions' | 'modules'

    // All modules from the backend (includes empty ones)
    const allModules = React.useMemo(() => modulesProp.map(m => m.key), [modulesProp]);

    // قائمة الصلاحيات المرتبطة بتطبيق الجوال (مشتقة من المجموعات المصنّفة)
    const appPermissions = React.useMemo(
        () => MOBILE_PERMISSION_GROUPS.flatMap(group => group.permissions),
        []
    );
    const appPermissionSet = React.useMemo(() => new Set(appPermissions), [appPermissions]);

    // تجميع صلاحيات التطبيق في قسم منفصل
    const groupedPermissions = React.useMemo(() => {
        const result = [];
        const mobileItems = [];

        permissions.forEach(group => {
            const moduleItems = [];
            group.items.forEach(perm => {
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

    const moduleLabels = React.useMemo(() => {
        const map = { ...FALLBACK_MODULE_LABELS };
        modulesProp.forEach(m => { map[m.key] = m.label; });
        return map;
    }, [modulesProp]);
    const moduleLabel = (m) => moduleLabels[m] ?? m;

    const filteredGroupedPermissions = React.useMemo(() => {
        if (!searchQuery) return groupedPermissions;

        const query = searchQuery.toLowerCase();
        return groupedPermissions.map(group => {
            const label = moduleLabel(group.module).toLowerCase();
            const matchesModule = label.includes(query) || group.module.toLowerCase().includes(query);

            if (matchesModule) {
                return { ...group }; // If the section matches the search, show it with all its permissions
            }

            if (group.module === 'mobile_app') {
                const matchedSubGroupPerms = new Set(
                    MOBILE_PERMISSION_GROUPS
                        .filter(sg => sg.title.toLowerCase().includes(query))
                        .flatMap(sg => sg.permissions)
                );
                return {
                    ...group,
                    items: group.items.filter(
                        item => item.name.toLowerCase().includes(query) || matchedSubGroupPerms.has(item.name)
                    ),
                };
            }

            return {
                ...group,
                items: group.items.filter(item => item.name.toLowerCase().includes(query)),
            };
        }).filter(group => group.items.length > 0 || moduleLabel(group.module).toLowerCase().includes(query) || group.module.toLowerCase().includes(query));
    }, [groupedPermissions, searchQuery, moduleLabels]);

    const totalPermissionsCount = React.useMemo(() => {
        return permissions.reduce((acc, group) => acc + (group.items?.length || 0), 0);
    }, [permissions]);

    const selectRole = (role) => {
        setSelectedRole(role);
        setRolePerms(new Set(role.permissions));
    };

    const togglePerm = (permName) => {
        const next = new Set(rolePerms);
        next.has(permName) ? next.delete(permName) : next.add(permName);
        setRolePerms(next);
    };

    const savePermissions = () => {
        if (!selectedRole) return;
        setSaving(true);
        router.post(route('admin.roles.permissions', selectedRole.id), {
            permissions: [...rolePerms]
        }, { onFinish: () => setSaving(false) });
    };

    const addRole = (e) => {
        e.preventDefault();
        router.post(route('admin.roles.store'), {
            name: newRoleName,
            access_type: newRoleAccessType,
            supervision_mode: newRoleSupMode,
            scope_category: newRoleSupMode === 'scoped' ? newRoleScopeCategory : null,
            scope_dimensions: newRoleSupMode === 'scoped' ? newRoleScopeDims : [],
            empty_scope_policy: newRoleEmptyPolicy,
        }, {
            onFinish: () => {
                setShowAdd(false);
                setNewRoleName('');
                setNewRoleAccessType('dashboard');
                setNewRoleSupMode('none');
                setNewRoleScopeCategory('custom');
                setNewRoleScopeDims(['sections', 'grades', 'teachers']);
                setNewRoleEmptyPolicy('strict_empty');
            }
        });
    };

    const updateRole = (e) => {
        e.preventDefault();
        if (!editRoleData) return;
        router.patch(route('admin.roles.update', editRoleData.id), { 
            name: editRoleData.name, 
            access_type: editRoleData.access_type,
            supervision_mode: editRoleData.supervision_mode || 'none',
            scope_category: editRoleData.supervision_mode === 'scoped' ? (editRoleData.scope_category || 'custom') : null,
            scope_dimensions: editRoleData.supervision_mode === 'scoped' ? (editRoleData.scope_dimensions || ['sections', 'grades', 'teachers']) : [],
            empty_scope_policy: editRoleData.empty_scope_policy || 'strict_empty',
        }, {
            onSuccess: () => { setShowEditRole(false); setEditRoleData(null); }
        });
    };

    const deleteRole = () => {
        router.delete(route('admin.roles.destroy', showDel.id), {
            onFinish: () => setShowDel(null)
        });
    };

    const toggleModule = (module) => {
        setExpandedModules(p => ({ ...p, [module]: p[module] === false ? true : false }));
    };

    // Edit-module handlers
    const openEditModule = (perm, currentModule) => {
        setEditingPerm({ ...perm, module: currentModule });
        setEditTargetModule(currentModule);
    };

    const saveEditModule = () => {
        if (!editingPerm || editTargetModule === editingPerm.module) { setEditingPerm(null); return; }
        setEditSaving(true);
        router.patch(
            route('admin.permissions.update-module', editingPerm.id),
            { module: editTargetModule },
            { onSuccess: () => setEditingPerm(null), onFinish: () => setEditSaving(false) }
        );
    };

    // Edit-module handlers
    const createModule = (e) => {
        e.preventDefault();
        setModuleSaving(true);
        router.post(route('admin.permission-modules.store'), {
            key: newModuleKey, label: newModuleLabel
        }, {
            onSuccess: () => { setShowAddModule(false); setNewModuleKey(''); setNewModuleLabel(''); },
            onFinish: () => setModuleSaving(false),
        });
    };

    const deleteModule = () => {
        if (!showDelModule) return;
        router.delete(route('admin.permission-modules.destroy', showDelModule.key), {
            onFinish: () => setShowDelModule(null),
        });
    };


    const allPermsInModule = (module) =>
        groupedPermissions.find(p => p.module === module)?.items.map(i => i.name) ?? [];

    const allModuleSelected = (module) =>
        allPermsInModule(module).every(n => rolePerms.has(n));

    const toggleModule_perms = (module) => {
        const names = allPermsInModule(module);
        const next = new Set(rolePerms);
        if (names.every(n => next.has(n))) {
            names.forEach(n => next.delete(n));
        } else {
            names.forEach(n => next.add(n));
        }
        setRolePerms(next);
    };

    const toggleSubGroupPerms = (names) => {
        const next = new Set(rolePerms);
        if (names.every(n => next.has(n))) {
            names.forEach(n => next.delete(n));
        } else {
            names.forEach(n => next.add(n));
        }
        setRolePerms(next);
    };

    return (
        <AdminLayout activeMenu="الصلاحيات">
            <Head title="إدارة الأدوار والصلاحيات | النظام الإداري" />

            {flash?.success && (
                <div className="mb-6 flex items-center gap-3 bg-primary-50 border border-primary-200 text-primary-700 px-5 py-3.5 rounded-2xl text-sm font-semibold animate-slide-down">
                    <Check size={18} className="text-primary-600" /> {flash.success}
                </div>
            )}

            {/* Header Section with Brand Colors and Geometric Accent */}
            <div className="erp-page-header">
                {/* Brand Line Accent */}
                <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700" />
                
                <div className="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div>
                        <h1 className="text-2xl md:text-3xl font-black text-dark-900 dark:text-white tracking-tight">إدارة الأدوار والصلاحيات</h1>
                        <p className="text-primary-700/80 dark:text-primary-300/80 mt-2 text-sm font-semibold">تحديد ما يستطيع كل دور رؤيته وفعله داخل النظام</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 sm:gap-3">
                        <button onClick={() => setShowAddModule(true)}
                            className="flex items-center gap-2 px-4 py-2.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-2xl hover:bg-slate-50 dark:hover:bg-slate-700 text-sm font-bold transition-all active:scale-95">
                            <FolderSymlink size={16} />
                            <span>قسم جديد</span>
                        </button>
                        <button onClick={() => setShowAdd(true)}
                            className="flex items-center gap-2 px-5 py-3 bg-gradient-to-r from-primary-500 to-primary-600 text-white rounded-2xl hover:from-primary-600 hover:to-primary-700 hover:shadow-lg hover:shadow-primary-500/10 text-sm font-bold transition-all active:scale-95">
                            <Plus size={18} />
                            <span>دور جديد</span>
                        </button>
                    </div>
                </div>
            </div>

            {/* ── Tabs ── */}
            <div className="flex items-center gap-1 mb-6 bg-slate-100 dark:bg-slate-800/60 p-1 rounded-2xl w-fit">
                <button onClick={() => setActiveTab('permissions')}
                    className={`px-5 py-2 text-sm font-bold rounded-xl transition-all ${
                        activeTab === 'permissions'
                            ? 'bg-white dark:bg-slate-900 text-primary-600 dark:text-primary-400 shadow-sm'
                            : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'
                    }`}>
                    الأدوار والصلاحيات
                </button>
                <button onClick={() => setActiveTab('modules')}
                    className={`flex items-center gap-2 px-5 py-2 text-sm font-bold rounded-xl transition-all ${
                        activeTab === 'modules'
                            ? 'bg-white dark:bg-slate-900 text-primary-600 dark:text-primary-400 shadow-sm'
                            : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'
                    }`}>
                    <FolderSymlink size={14} />
                    إدارة الأقسام
                    <span className="text-xs bg-primary-100 dark:bg-primary-500/20 text-primary-700 dark:text-primary-400 px-1.5 py-0.5 rounded-md font-bold">{modulesProp.length}</span>
                </button>
            </div>
            {activeTab === 'permissions' ? (
                <div className="grid grid-cols-1 lg:grid-cols-4 gap-6 animate-fade-in">
                {/* ── Roles List ── */}
                <div className="lg:col-span-1">
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-50 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30">
                            <h2 className="text-sm font-bold text-dark-900 dark:text-white">الأدوار المتاحة</h2>
                        </div>
                        <ul className="divide-y divide-slate-100 dark:divide-slate-800/50">
                            {roles.map(role => (
                                <li key={role.id}
                                    className={`flex items-center justify-between px-5 py-4 cursor-pointer transition-colors group ${
                                        selectedRole?.id === role.id
                                            ? 'bg-primary-50/40 dark:bg-primary-500/10 border-r-4 border-r-primary-500'
                                            : 'hover:bg-slate-50/60 dark:hover:bg-slate-800/50'
                                    }`}
                                    onClick={() => selectRole(role)}
                                >
                                    <div>
                                        <p className={`text-sm font-bold flex items-center gap-2 ${selectedRole?.id === role.id ? 'text-primary-700 dark:text-primary-400' : 'text-slate-750 dark:text-slate-300'}`}>
                                            {role.name}
                                            {role.is_system_role && <Shield size={12} className="text-primary-400" title="دور أساسي بالنظام" />}
                                        </p>
                                        <p className="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold flex items-center gap-1.5">
                                            <span className="flex items-center gap-1"><Users size={10} /> {role.users_count}</span>
                                            <span className="text-[10px] bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 rounded-md">{role.access_type}</span>
                                        </p>
                                    </div>
                                    <div className="opacity-0 group-hover:opacity-100 flex items-center gap-1 transition-all">
                                        <button
                                            onClick={(e) => { e.stopPropagation(); setEditRoleData(role); setShowEditRole(true); }}
                                            className="text-slate-350 dark:text-slate-500 hover:text-blue-500 dark:hover:text-blue-400 p-1.5 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-all"
                                            title="تعديل الدور"
                                        >
                                            <Pencil size={14} />
                                        </button>
                                        {!role.is_system_role && (
                                            <button
                                                onClick={(e) => { e.stopPropagation(); setShowDel(role); }}
                                                className="text-slate-350 dark:text-slate-500 hover:text-accent-500 dark:hover:text-accent-400 p-1.5 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-all"
                                                title="حذف الدور"
                                            >
                                                <Trash2 size={14} />
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                            {roles.length === 0 && (
                                <li className="px-5 py-8 text-center text-slate-400 dark:text-slate-500 text-sm">لا توجد أدوار بعد</li>
                            )}
                        </ul>
                    </div>
                </div>

                {/* ── Permissions Panel ── */}
                <div className="lg:col-span-3">
                    {selectedRole ? (
                        <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                            <div className="px-6 py-5 border-b border-slate-50 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-gradient-to-b from-white to-slate-50/20 dark:from-slate-900 dark:to-slate-800/20">
                                <div>
                                    <h2 className="text-base font-bold text-dark-900 dark:text-white">
                                        صلاحيات دور: <span className="text-primary-600 dark:text-primary-400">{selectedRole.name}</span>
                                    </h2>
                                    <p className="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold">{rolePerms.size} صلاحية مفعّلة من أصل {totalPermissionsCount} صلاحية</p>
                                </div>
                                <div className="flex items-center gap-3 w-full md:w-auto">
                                    <div className="relative flex-1 md:w-64">
                                        <Search className="w-4 h-4 absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                        <input 
                                            type="text" 
                                            placeholder="بحث عن صلاحية..." 
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            className="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl pr-10 pl-4 py-2 text-sm focus:ring-2 focus:ring-primary-500/20 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all dark:text-white"
                                        />
                                    </div>
                                    <button onClick={savePermissions} disabled={saving}
                                        className="flex items-center justify-center gap-2 px-6 py-2.5 text-sm font-bold text-white bg-primary-500 hover:bg-primary-600 rounded-2xl shadow-md shadow-primary-500/10 transition-all disabled:opacity-60 shrink-0">
                                        <Check size={16} />
                                        <span className="hidden sm:inline">{saving ? 'جاري الحفظ...' : 'حفظ'}</span>
                                    </button>
                                </div>
                            </div>

                            <div className="p-5 space-y-4">
                                {filteredGroupedPermissions.length === 0 && (
                                    <div className="text-center py-12 text-slate-400 dark:text-slate-600">
                                        <Lock size={32} className="mx-auto mb-2 opacity-30" />
                                        <p className="text-sm">{searchQuery ? 'لا توجد صلاحيات مطابقة للبحث' : 'لا توجد صلاحيات معرَّفة في النظام بعد'}</p>
                                    </div>
                                )}
                                {filteredGroupedPermissions.map(({ module, items }) => {
                                    const isExpanded = expandedModules[module] !== false; // default open
                                    const allSelected = items.length > 0 && allModuleSelected(module);
                                    const enabledInModule = items.filter(i => rolePerms.has(i.name)).length;
                                    const isMobileModule = module === 'mobile_app';
                                    const isFinanceModule = module === 'finance';
                                    const isTransportModule = module === 'transport';
                                    const isReportCenterModule = module === 'report_center';

                                    const renderPermissionRow = (perm) => (
                                        <div key={perm.name}
                                            className="flex items-center justify-between px-4 py-3 hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors group/perm">
                                            <div className="flex items-center gap-2 min-w-0">
                                                <p className="text-sm font-semibold text-slate-700 dark:text-slate-300 truncate" title={perm.name}>{perm.name}</p>
                                                {!isMobileModule && appPermissionSet.has(perm.name) && (
                                                    <span className="flex items-center gap-1 text-[10px] bg-primary-100 dark:bg-primary-500/20 text-primary-700 dark:text-primary-400 px-1.5 py-0.5 rounded-md font-bold shrink-0" title="متاحة في تطبيق الجوال">
                                                        <Smartphone size={10} /> تطبيق
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2 shrink-0">
                                                <button type="button"
                                                    title="نقل الصلاحية لقسم آخر"
                                                    onClick={() => openEditModule(perm, perm.originalModule ?? module)}
                                                    className="opacity-0 group-hover/perm:opacity-100 p-1 rounded-lg text-slate-400 hover:text-primary-500 hover:bg-primary-50 dark:hover:bg-primary-500/10 dark:hover:text-primary-400 transition-all">
                                                    <FolderSymlink size={13} />
                                                </button>
                                                <PermissionToggle
                                                    enabled={rolePerms.has(perm.name)}
                                                    onChange={() => togglePerm(perm.name)}
                                                />
                                            </div>
                                        </div>
                                    );

                                    const mobileSubSections = isMobileModule
                                        ? (() => {
                                            const itemByName = new Map(items.map(i => [i.name, i]));
                                            const assigned = new Set();
                                            const sections = MOBILE_PERMISSION_GROUPS.map(sg => {
                                                const sgItems = sg.permissions
                                                    .map(name => itemByName.get(name))
                                                    .filter(Boolean);
                                                sgItems.forEach(i => assigned.add(i.name));
                                                return { ...sg, items: sgItems };
                                            }).filter(sg => sg.items.length > 0);

                                            const uncategorized = items.filter(i => !assigned.has(i.name));
                                            if (uncategorized.length > 0) {
                                                sections.push({
                                                    key: 'other',
                                                    title: 'صلاحيات تطبيق أخرى',
                                                    dotClass: 'bg-slate-400',
                                                    items: uncategorized,
                                                });
                                            }
                                            return sections;
                                        })()
                                        : [];

                                    const financeSubSections = isFinanceModule
                                        ? (() => {
                                            const itemByName = new Map(items.map(i => [i.name, i]));
                                            const assigned = new Set();
                                            const sections = FINANCE_PERMISSION_GROUPS.map(sg => {
                                                const sgItems = sg.permissions
                                                    .map(name => itemByName.get(name))
                                                    .filter(Boolean);
                                                sgItems.forEach(i => assigned.add(i.name));
                                                return { ...sg, items: sgItems };
                                            }).filter(sg => sg.items.length > 0);

                                            const uncategorized = items.filter(i => !assigned.has(i.name));
                                            if (uncategorized.length > 0) {
                                                sections.push({
                                                    key: 'other_finance',
                                                    title: 'صلاحيات مالية أخرى',
                                                    dotClass: 'bg-slate-400',
                                                    items: uncategorized,
                                                });
                                            }
                                            return sections;
                                        })()
                                        : [];

                                    const transportSubSections = isTransportModule
                                        ? (() => {
                                            const itemByName = new Map(items.map(i => [i.name, i]));
                                            const assigned = new Set();
                                            const sections = TRANSPORT_PERMISSION_GROUPS.map(sg => {
                                                const sgItems = sg.permissions
                                                    .map(name => itemByName.get(name))
                                                    .filter(Boolean);
                                                sgItems.forEach(i => assigned.add(i.name));
                                                return { ...sg, items: sgItems };
                                            }).filter(sg => sg.items.length > 0);

                                            const uncategorized = items.filter(i => !assigned.has(i.name));
                                            if (uncategorized.length > 0) {
                                                sections.push({
                                                    key: 'other_transport',
                                                    title: 'صلاحيات نقل أخرى',
                                                    dotClass: 'bg-slate-400',
                                                    items: uncategorized,
                                                });
                                            }
                                            return sections;
                                        })()
                                        : [];

                                    const reportCenterSubSections = isReportCenterModule
                                        ? (() => {
                                            const itemByName = new Map(items.map(i => [i.name, i]));
                                            const assigned = new Set();
                                            const sections = REPORT_CENTER_PERMISSION_GROUPS.map(sg => {
                                                const sgItems = sg.permissions
                                                    .map(name => itemByName.get(name))
                                                    .filter(Boolean);
                                                sgItems.forEach(i => assigned.add(i.name));
                                                return { ...sg, items: sgItems };
                                            }).filter(sg => sg.items.length > 0);

                                            const uncategorized = items.filter(i => !assigned.has(i.name));
                                            if (uncategorized.length > 0) {
                                                sections.push({
                                                    key: 'other_report_center',
                                                    title: 'صلاحيات مركز تقارير أخرى',
                                                    dotClass: 'bg-slate-400',
                                                    items: uncategorized,
                                                });
                                            }
                                            return sections;
                                        })()
                                        : [];

                                    return (
                                        <div
                                            key={module}
                                            className={`rounded-2xl overflow-hidden mb-4 border ${
                                                isMobileModule
                                                    ? 'border-primary-200 dark:border-primary-500/30 shadow-xs'
                                                    : 'border-slate-100 dark:border-slate-800'
                                            }`}
                                        >
                                            {isMobileModule && (
                                                <div className="h-1 w-full bg-gradient-to-l from-primary-700 via-primary-500 to-emerald-400" />
                                            )}
                                            <div
                                                className={`flex items-center justify-between px-4 py-3 cursor-pointer select-none ${
                                                    isMobileModule
                                                        ? 'bg-gradient-to-l from-primary-50/90 via-primary-50/40 to-white dark:from-primary-500/15 dark:via-slate-900 dark:to-slate-900'
                                                        : 'bg-slate-50/60 dark:bg-slate-800/40'
                                                }`}
                                                onClick={() => toggleModule(module)}
                                            >
                                                <div className="flex items-center gap-2.5 flex-wrap">
                                                    {isMobileModule ? (
                                                        <div className="w-7 h-7 rounded-xl bg-primary-100 dark:bg-primary-500/20 text-primary-700 dark:text-primary-300 flex items-center justify-center shrink-0">
                                                            <Smartphone size={15} />
                                                        </div>
                                                    ) : (
                                                        <Shield size={15} className="text-primary-500" />
                                                    )}
                                                    <span className={`text-sm font-black ${isMobileModule ? 'text-primary-900 dark:text-white' : 'text-slate-700 dark:text-slate-300'}`}>
                                                        {moduleLabel(module)}
                                                    </span>
                                                    <span className={`text-[11px] px-2 py-0.5 rounded-lg font-bold ${
                                                        isMobileModule
                                                            ? 'bg-primary-100/80 dark:bg-primary-500/20 text-primary-700 dark:text-primary-300'
                                                            : 'text-slate-450 dark:text-slate-500'
                                                    }`}>
                                                        {enabledInModule} / {items.length} مفعّلة
                                                    </span>
                                                </div>
                                                <div className="flex items-center gap-3">
                                                    <button
                                                        type="button"
                                                        onClick={(e) => { e.stopPropagation(); toggleModule_perms(module); }}
                                                        className={`text-xs font-bold px-2.5 py-1 rounded-xl transition-all ${
                                                            allSelected
                                                                ? 'bg-primary-600 text-white shadow-xs'
                                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-700'
                                                        }`}
                                                    >
                                                        {allSelected ? 'إلغاء الكل' : 'تحديد الكل'}
                                                    </button>
                                                    {isExpanded ? <ChevronUp size={16} className="text-slate-400 dark:text-slate-500" /> : <ChevronDown size={16} className="text-slate-400 dark:text-slate-500" />}
                                                </div>
                                            </div>

                                            {isExpanded && (
                                                isMobileModule ? (
                                                    <div className="p-4 space-y-3.5 bg-slate-50/40 dark:bg-slate-900/40">
                                                        {mobileSubSections.length === 0 ? (
                                                            <div className="py-6 text-center text-sm text-slate-400 dark:text-slate-500">
                                                                لا توجد صلاحيات تطبيق مطابقة للبحث
                                                            </div>
                                                        ) : (
                                                            mobileSubSections.map(sg => {
                                                                const sgNames = sg.items.map(i => i.name);
                                                                const sgEnabled = sgNames.filter(n => rolePerms.has(n)).length;
                                                                const sgAllSelected = sgNames.length > 0 && sgEnabled === sgNames.length;
                                                                return (
                                                                    <div
                                                                        key={sg.key}
                                                                        className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 overflow-hidden"
                                                                    >
                                                                        <div className="flex items-center justify-between px-4 py-2.5 bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-100 dark:border-slate-800">
                                                                            <div className="flex items-center gap-2">
                                                                                <span className={`w-2.5 h-2.5 rounded-full shrink-0 ${sg.dotClass}`} />
                                                                                <span className="text-xs font-black text-slate-700 dark:text-slate-200">
                                                                                    {sg.title}
                                                                                </span>
                                                                                <span className="text-[11px] font-bold text-slate-400 dark:text-slate-500">
                                                                                    ({sgEnabled}/{sg.items.length})
                                                                                </span>
                                                                            </div>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => toggleSubGroupPerms(sgNames)}
                                                                                className={`text-[11px] font-bold px-2.5 py-0.5 rounded-lg transition-colors ${
                                                                                    sgAllSelected
                                                                                        ? 'bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 border border-primary-200/70 dark:border-primary-500/30'
                                                                                        : 'bg-white dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700 hover:border-primary-400'
                                                                                }`}
                                                                            >
                                                                                {sgAllSelected ? 'إلغاء المجموعة' : 'تحديد المجموعة'}
                                                                            </button>
                                                                        </div>
                                                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 divide-y sm:divide-y-0 divide-slate-100/60 dark:divide-slate-800/60">
                                                                            {sg.items.map(renderPermissionRow)}
                                                                        </div>
                                                                    </div>
                                                                );
                                                            })
                                                        )}
                                                    </div>
                                                ) : isFinanceModule ? (
                                                    <div className="p-3.5 space-y-3 bg-slate-50/50 dark:bg-slate-900/40">
                                                        {financeSubSections.length === 0 ? (
                                                            <div className="py-6 text-center text-sm text-slate-400 dark:text-slate-500">
                                                                لا توجد صلاحيات مالية مطابقة للبحث
                                                            </div>
                                                        ) : (
                                                            financeSubSections.map(sg => {
                                                                const sgNames = sg.items.map(i => i.name);
                                                                const sgEnabled = sgNames.filter(n => rolePerms.has(n)).length;
                                                                const sgAllSelected = sgNames.length > 0 && sgEnabled === sgNames.length;
                                                                return (
                                                                    <div
                                                                        key={sg.key}
                                                                        className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden"
                                                                    >
                                                                        <div className="flex items-center justify-between px-3.5 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80">
                                                                            <div className="flex items-center gap-2">
                                                                                <span className={`w-2 h-2 rounded-full shrink-0 ${sg.dotClass}`} />
                                                                                <span className="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                                                    {sg.title}
                                                                                </span>
                                                                                <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                                                                    ({sgEnabled}/{sg.items.length})
                                                                                </span>
                                                                            </div>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => toggleSubGroupPerms(sgNames)}
                                                                                className={`text-[11px] font-bold px-2.5 py-0.5 rounded transition-colors border ${
                                                                                    sgAllSelected
                                                                                        ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/70'
                                                                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                                                }`}
                                                                            >
                                                                                {sgAllSelected ? 'إلغاء المجموعة' : 'تحديد المجموعة'}
                                                                            </button>
                                                                        </div>
                                                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 divide-y sm:divide-y-0 divide-slate-100 dark:divide-slate-800/60">
                                                                            {sg.items.map(renderPermissionRow)}
                                                                        </div>
                                                                    </div>
                                                                );
                                                            })
                                                        )}
                                                    </div>
                                                ) : isReportCenterModule ? (
                                                    <div className="p-3.5 space-y-3 bg-slate-50/50 dark:bg-slate-900/40">
                                                        {reportCenterSubSections.length === 0 ? (
                                                            <div className="py-6 text-center text-sm text-slate-400 dark:text-slate-500">
                                                                لا توجد صلاحيات مركز تقارير مطابقة للبحث
                                                            </div>
                                                        ) : (
                                                            reportCenterSubSections.map(sg => {
                                                                const sgNames = sg.items.map(i => i.name);
                                                                const sgEnabled = sgNames.filter(n => rolePerms.has(n)).length;
                                                                const sgAllSelected = sgNames.length > 0 && sgEnabled === sgNames.length;
                                                                return (
                                                                    <div
                                                                        key={sg.key}
                                                                        className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden"
                                                                    >
                                                                        <div className="flex items-center justify-between px-3.5 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80">
                                                                            <div className="flex items-center gap-2">
                                                                                <span className={`w-2 h-2 rounded-full shrink-0 ${sg.dotClass}`} />
                                                                                <span className="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                                                    {sg.title}
                                                                                </span>
                                                                                <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                                                                    ({sgEnabled}/{sg.items.length})
                                                                                </span>
                                                                            </div>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => toggleSubGroupPerms(sgNames)}
                                                                                className={`text-[11px] font-bold px-2.5 py-0.5 rounded transition-colors border ${
                                                                                    sgAllSelected
                                                                                        ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/70'
                                                                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                                                }`}
                                                                            >
                                                                                {sgAllSelected ? 'إلغاء المجموعة' : 'تحديد المجموعة'}
                                                                            </button>
                                                                        </div>
                                                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 divide-y sm:divide-y-0 divide-slate-100 dark:divide-slate-800/60">
                                                                            {sg.items.map(renderPermissionRow)}
                                                                        </div>
                                                                    </div>
                                                                );
                                                            })
                                                        )}
                                                    </div>
                                                ) : isTransportModule ? (
                                                    <div className="p-3.5 space-y-3 bg-slate-50/50 dark:bg-slate-900/40">
                                                        {transportSubSections.length === 0 ? (
                                                            <div className="py-6 text-center text-sm text-slate-400 dark:text-slate-500">
                                                                لا توجد صلاحيات نقل ومواصلات مطابقة للبحث
                                                            </div>
                                                        ) : (
                                                            transportSubSections.map(sg => {
                                                                const sgNames = sg.items.map(i => i.name);
                                                                const sgEnabled = sgNames.filter(n => rolePerms.has(n)).length;
                                                                const sgAllSelected = sgNames.length > 0 && sgEnabled === sgNames.length;
                                                                return (
                                                                    <div
                                                                        key={sg.key}
                                                                        className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden"
                                                                    >
                                                                        <div className="flex items-center justify-between px-3.5 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80">
                                                                            <div className="flex items-center gap-2">
                                                                                <span className={`w-2 h-2 rounded-full shrink-0 ${sg.dotClass}`} />
                                                                                <span className="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                                                    {sg.title}
                                                                                </span>
                                                                                <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                                                                    ({sgEnabled}/{sg.items.length})
                                                                                </span>
                                                                            </div>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => toggleSubGroupPerms(sgNames)}
                                                                                className={`text-[11px] font-bold px-2.5 py-0.5 rounded transition-colors border ${
                                                                                    sgAllSelected
                                                                                        ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/70'
                                                                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                                                }`}
                                                                            >
                                                                                {sgAllSelected ? 'إلغاء المجموعة' : 'تحديد المجموعة'}
                                                                            </button>
                                                                        </div>
                                                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 divide-y sm:divide-y-0 divide-slate-100 dark:divide-slate-800/60">
                                                                            {sg.items.map(renderPermissionRow)}
                                                                        </div>
                                                                    </div>
                                                                );
                                                            })
                                                        )}
                                                    </div>
                                                ) : (
                                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-0 divide-y divide-slate-100/50 dark:divide-slate-800/50">
                                                        {items.length === 0 ? (
                                                            <div className="col-span-full py-6 text-center text-sm text-slate-400 dark:text-slate-500 bg-slate-50/30 dark:bg-slate-800/20">
                                                                لا توجد صلاحيات في هذا القسم بعد
                                                            </div>
                                                        ) : (
                                                            items.map(renderPermissionRow)
                                                        )}
                                                    </div>
                                                )
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    ) : (
                        <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm flex items-center justify-center min-h-[300px]">
                            <div className="text-center text-slate-400 dark:text-slate-600">
                                <Shield size={40} className="mx-auto mb-3 opacity-30" />
                                <p className="font-medium">اختر دوراً من القائمة لعرض صلاحياته</p>
                            </div>
                        </div>
                    )}
                </div>
            </div>
            ) : (
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 animate-fade-in">
                    {modulesProp.map(mod => {
                        const isEmpty = mod.permissions_count === 0;
                        return (
                            <div key={mod.key} className="bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800 rounded-3xl p-5 shadow-sm flex flex-col justify-between group">
                                <div>
                                    <div className="flex items-center justify-between mb-3">
                                        <div className="w-10 h-10 rounded-2xl bg-primary-50 dark:bg-primary-500/10 flex items-center justify-center text-primary-500">
                                            <FolderSymlink size={20} />
                                        </div>
                                        {mod.is_system && (
                                            <span className="text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-500 px-2 py-1 rounded-lg font-bold" title="قسم أساسي بالنظام">أساسي</span>
                                        )}
                                    </div>
                                    <h3 className="font-bold text-dark-900 dark:text-white text-base mb-1">{mod.label}</h3>
                                    <p className="text-xs text-slate-400 font-mono bg-slate-50 dark:bg-slate-800/50 px-2 py-0.5 rounded-md inline-block">{mod.key}</p>
                                </div>
                                <div className="mt-5 flex items-center justify-between pt-4 border-t border-slate-50 dark:border-slate-800">
                                    <span className="text-xs font-bold text-slate-500 dark:text-slate-400">{mod.permissions_count} صلاحية</span>
                                    {/* Action buttons replaced with flex container */}
                                    <div className="flex gap-2">
                                        {isEmpty && !mod.is_system ? (
                                            <>
                                                <button onClick={() => setShowDelModule(mod)} className="text-xs text-accent-500 hover:text-accent-600 font-bold bg-accent-50 dark:bg-accent-500/10 hover:bg-accent-100 dark:hover:bg-accent-500/20 px-3 py-1.5 rounded-xl transition-colors">حذف</button>
                                            </>
                                        ) : (
                                            <button disabled className="text-xs text-slate-300 dark:text-slate-600 font-bold px-3 py-1.5 rounded-xl" title="لا يمكن حذفه لأنه يحتوي على صلاحيات أو أنه أساسي">
                                                لا يمكن الحذف
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                    {modulesProp.length === 0 && (
                        <div className="col-span-full py-12 text-center text-slate-400">لا توجد أقسام مسجلة</div>
                    )}
                </div>
            )}

            {/* Add Role Modal */}
            <Modal isOpen={showAdd} onClose={() => setShowAdd(false)} title="إضافة دور جديد">
                <form onSubmit={addRole} className="space-y-5">
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">اسم الدور <span className="text-accent-500">*</span></label>
                        <input type="text" required
                            placeholder="مثال: وكيل مدرسة، أمين المختبر..."
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all"
                            value={newRoleName} onChange={e => setNewRoleName(e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">نوع واجهة الوصول (Access Type)</label>
                        <select 
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all"
                            value={newRoleAccessType} onChange={e => setNewRoleAccessType(e.target.value)}>
                            <option value="dashboard" className="dark:bg-slate-800">لوحة التحكم (Dashboard)</option>
                            <option value="app" className="dark:bg-slate-800">التطبيق (App)</option>
                            <option value="both" className="dark:bg-slate-800">الكل (Both)</option>
                        </select>
                    </div>
                    <div className="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-3">
                        <label className="block text-xs font-black text-dark-900 dark:text-white">طبيعة النطاق الإشرافي للدور</label>
                        <select
                            className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                            value={newRoleSupMode}
                            onChange={e => setNewRoleSupMode(e.target.value)}
                        >
                            <option value="none">دور غير إشرافي (عادي)</option>
                            <option value="branch_wide">إشراف شامل على مستوى الفرع بالكامل</option>
                            <option value="scoped">إشراف مقيد بنطاق ديناميكي (يظهر في مركز النطاقات)</option>
                        </select>
                        {newRoleSupMode === 'scoped' && (
                            <>
                                <select
                                    className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                                    value={newRoleScopeCategory}
                                    onChange={e => setNewRoleScopeCategory(e.target.value)}
                                >
                                    <option value="academic_leadership">قيادة مرحلة / وكالة</option>
                                    <option value="academic_guidance">توجيه أكاديمي / مواد</option>
                                    <option value="admin_supervision">إشراف إداري</option>
                                    <option value="custom">دور إشرافي مخصص</option>
                                </select>
                                <div className="flex flex-wrap gap-1.5">
                                    {[
                                        { key: 'sections', label: 'المراحل' },
                                        { key: 'grades', label: 'الصفوف' },
                                        { key: 'divisions', label: 'الشعب' },
                                        { key: 'subjects', label: 'المواد' },
                                        { key: 'teachers', label: 'المعلمون المباشرون' },
                                    ].map(d => {
                                        const active = newRoleScopeDims.includes(d.key);
                                        return (
                                            <button
                                                key={d.key}
                                                type="button"
                                                onClick={() => setNewRoleScopeDims(prev => active ? prev.filter(x => x !== d.key) : [...prev, d.key])}
                                                className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                            >
                                                {d.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <select
                                    className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                                    value={newRoleEmptyPolicy}
                                    onChange={e => setNewRoleEmptyPolicy(e.target.value)}
                                >
                                    <option value="strict_empty">عند فراغ النطاق: لا يرى شيئاً (آمن)</option>
                                    <option value="branch_fallback">عند فراغ النطاق: يرى الفرع بالكامل (عام)</option>
                                </select>
                            </>
                        )}
                    </div>
                    <div className="flex justify-end gap-3 pt-2">
                        <button type="button" onClick={() => setShowAdd(false)}
                            className="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">إلغاء</button>
                        <button type="submit" disabled={!newRoleName}
                            className="px-6 py-2.5 text-sm font-bold text-white bg-primary-500 hover:bg-primary-600 rounded-2xl shadow-md shadow-primary-500/10 transition-all disabled:opacity-50">إضافة الدور</button>
                    </div>
                </form>
            </Modal>

            {/* Edit Role Modal */}
            <Modal isOpen={showEditRole} onClose={() => { setShowEditRole(false); setEditRoleData(null); }} title="تعديل بيانات الدور">
                <form onSubmit={updateRole} className="space-y-5">
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">اسم الدور <span className="text-accent-500">*</span></label>
                        <input type="text" required
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all disabled:opacity-50"
                            value={editRoleData?.name || ''} onChange={e => setEditRoleData({...editRoleData, name: e.target.value})} 
                            disabled={editRoleData?.is_system_role}
                            title={editRoleData?.is_system_role ? "لا يمكن تعديل اسم الدور الأساسي" : ""}
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">نوع واجهة الوصول (Access Type)</label>
                        <select 
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all"
                            value={editRoleData?.access_type || 'dashboard'} onChange={e => setEditRoleData({...editRoleData, access_type: e.target.value})}>
                            <option value="dashboard" className="dark:bg-slate-800">لوحة التحكم (Dashboard)</option>
                            <option value="app" className="dark:bg-slate-800">التطبيق (App)</option>
                            <option value="both" className="dark:bg-slate-800">الكل (Both)</option>
                        </select>
                    </div>
                    <div className="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-3">
                        <label className="block text-xs font-black text-dark-900 dark:text-white">طبيعة النطاق الإشرافي للدور</label>
                        <select
                            className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                            value={editRoleData?.supervision_mode || 'none'}
                            onChange={e => setEditRoleData({ ...editRoleData, supervision_mode: e.target.value })}
                        >
                            <option value="none">دور غير إشرافي (عادي)</option>
                            <option value="branch_wide">إشراف شامل على مستوى الفرع بالكامل</option>
                            <option value="scoped">إشراف مقيد بنطاق ديناميكي (يظهر في مركز النطاقات)</option>
                        </select>
                        {editRoleData?.supervision_mode === 'scoped' && (
                            <>
                                <select
                                    className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                                    value={editRoleData?.scope_category || 'custom'}
                                    onChange={e => setEditRoleData({ ...editRoleData, scope_category: e.target.value })}
                                >
                                    <option value="academic_leadership">قيادة مرحلة / وكالة</option>
                                    <option value="academic_guidance">توجيه أكاديمي / مواد</option>
                                    <option value="admin_supervision">إشراف إداري</option>
                                    <option value="custom">دور إشرافي مخصص</option>
                                </select>
                                <div className="flex flex-wrap gap-1.5">
                                    {[
                                        { key: 'sections', label: 'المراحل' },
                                        { key: 'grades', label: 'الصفوف' },
                                        { key: 'divisions', label: 'الشعب' },
                                        { key: 'subjects', label: 'المواد' },
                                        { key: 'teachers', label: 'المعلمون المباشرون' },
                                    ].map(d => {
                                        const dims = editRoleData?.scope_dimensions || [];
                                        const active = dims.includes(d.key);
                                        return (
                                            <button
                                                key={d.key}
                                                type="button"
                                                onClick={() => setEditRoleData({
                                                    ...editRoleData,
                                                    scope_dimensions: active ? dims.filter(x => x !== d.key) : [...dims, d.key],
                                                })}
                                                className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                            >
                                                {d.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <select
                                    className="w-full bg-white dark:bg-slate-900 dark:text-white border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold"
                                    value={editRoleData?.empty_scope_policy || 'strict_empty'}
                                    onChange={e => setEditRoleData({ ...editRoleData, empty_scope_policy: e.target.value })}
                                >
                                    <option value="strict_empty">عند فراغ النطاق: لا يرى شيئاً (آمن)</option>
                                    <option value="branch_fallback">عند فراغ النطاق: يرى الفرع بالكامل (عام)</option>
                                </select>
                            </>
                        )}
                    </div>
                    <div className="flex justify-end gap-3 pt-2">
                        <button type="button" onClick={() => { setShowEditRole(false); setEditRoleData(null); }}
                            className="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">إلغاء</button>
                        <button type="submit" disabled={!editRoleData?.name}
                            className="px-6 py-2.5 text-sm font-bold text-white bg-primary-500 hover:bg-primary-600 rounded-2xl shadow-md shadow-primary-500/10 transition-all disabled:opacity-50">حفظ التعديلات</button>
                    </div>
                </form>
            </Modal>

            {/* Delete Role Modal */}
            <Modal isOpen={!!showDel} onClose={() => setShowDel(null)} title="حذف الدور">
                <div className="flex flex-col items-center text-center gap-4">
                    <div className="w-16 h-16 rounded-2xl bg-accent-50 dark:bg-accent-500/10 flex items-center justify-center animate-pulse">
                        <AlertTriangle size={32} className="text-accent-500 dark:text-accent-400" />
                    </div>
                    <div>
                        <p className="font-bold text-dark-900 dark:text-white text-lg mb-1">تأكيد حذف الدور</p>
                        <p className="text-sm text-slate-500 dark:text-slate-400">هل أنت متأكد من حذف دور "{showDel?.name}"؟ سيفقد جميع مستخدمي هذا الدور صلاحياتهم المرتبطة به.</p>
                    </div>
                    <div className="flex gap-3 w-full mt-2">
                        <button onClick={() => setShowDel(null)}
                            className="flex-1 py-3 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">إلغاء</button>
                        <button onClick={deleteRole}
                            className="flex-1 py-3 text-sm font-bold text-white bg-accent-500 hover:bg-accent-600 rounded-2xl shadow-md shadow-accent-500/10 transition-all">حذف الدور</button>
                    </div>
                </div>
            </Modal>

            {/* ── Edit Module Modal ── */}
            <Modal isOpen={!!editingPerm} onClose={() => setEditingPerm(null)} title="نقل الصلاحية لقسم آخر">
                {editingPerm && (
                    <div className="space-y-5">
                        <div className="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-4 space-y-2">
                            <p className="text-xs text-slate-400 dark:text-slate-500 font-bold uppercase tracking-wider">الصلاحية</p>
                            <p className="font-bold text-dark-900 dark:text-white text-sm">{editingPerm.name}</p>
                            <div className="flex items-center gap-2 mt-1">
                                <span className="text-xs text-slate-400 dark:text-slate-500">القسم الحالي:</span>
                                <span className="text-xs font-bold bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-400 px-2 py-0.5 rounded-lg">
                                    {moduleLabel(editingPerm.module)}
                                </span>
                            </div>
                        </div>

                        <div>
                            <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">
                                <FolderSymlink size={14} className="inline ml-1 text-primary-500" />
                                نقل إلى قسم:
                            </label>
                            <select value={editTargetModule} onChange={e => setEditTargetModule(e.target.value)}
                                className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all">
                                {allModules.map(m => (
                                    <option key={m} value={m} className="dark:bg-slate-800">
                                        {moduleLabel(m)} ({m})
                                    </option>
                                ))}
                            </select>
                        </div>

                        {editTargetModule !== editingPerm.module && (
                            <div className="flex items-start gap-2 bg-amber-50 dark:bg-amber-500/10 border border-amber-100 dark:border-amber-500/20 rounded-xl px-3 py-2.5">
                                <AlertTriangle size={14} className="text-amber-500 shrink-0 mt-0.5" />
                                <p className="text-xs text-amber-700 dark:text-amber-400 font-medium">
                                    سيتم نقل هذه الصلاحية بشكل دائم من <strong>{moduleLabel(editingPerm.module)}</strong> إلى <strong>{moduleLabel(editTargetModule)}</strong>.
                                </p>
                            </div>
                        )}

                        <div className="flex justify-end gap-3 pt-1">
                            <button type="button" onClick={() => setEditingPerm(null)}
                                className="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">
                                إلغاء
                            </button>
                            <button type="button" onClick={saveEditModule}
                                disabled={editSaving || editTargetModule === editingPerm.module}
                                className="flex items-center gap-2 px-6 py-2.5 text-sm font-bold text-white bg-primary-500 hover:bg-primary-600 rounded-2xl shadow-md shadow-primary-500/10 transition-all disabled:opacity-50">
                                {editSaving ? 'جاري النقل...' : 'تأكيد النقل'}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {/* ── Add Module Modal ── */}
            <Modal isOpen={showAddModule} onClose={() => setShowAddModule(false)} title="إضافة قسم جديد للصلاحيات">
                <form onSubmit={createModule} className="space-y-5">
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">اسم القسم بالعربية <span className="text-accent-500">*</span></label>
                        <input type="text" required placeholder="مثال: الإدارة المالية"
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all"
                            value={newModuleLabel} onChange={e => setNewModuleLabel(e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-bold text-dark-900 dark:text-white mb-2">المعرف البرمجي (Key) <span className="text-accent-500">*</span></label>
                        <input type="text" required placeholder="مثال: finance_management"
                            className="w-full bg-slate-50 dark:bg-slate-900/50 dark:text-white border border-slate-200 dark:border-slate-700 rounded-2xl px-4 py-3 text-sm font-mono focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 outline-none transition-all"
                            value={newModuleKey} onChange={e => setNewModuleKey(e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, ''))} />
                        <p className="text-[10px] text-slate-400 mt-1">يجب أن يكون بالإنجليزية، بدون مسافات (استخدم _).</p>
                    </div>
                    <div className="flex justify-end gap-3 pt-2">
                        <button type="button" onClick={() => setShowAddModule(false)}
                            className="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">إلغاء</button>
                        <button type="submit" disabled={!newModuleKey || !newModuleLabel || moduleSaving}
                            className="px-6 py-2.5 text-sm font-bold text-white bg-primary-500 hover:bg-primary-600 rounded-2xl shadow-md shadow-primary-500/10 transition-all disabled:opacity-50">
                            {moduleSaving ? 'جاري الإضافة...' : 'إضافة القسم'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* ── Delete Module Modal ── */}
            <Modal isOpen={!!showDelModule} onClose={() => setShowDelModule(null)} title="حذف قسم الصلاحيات">
                <div className="flex flex-col items-center text-center gap-4">
                    <div className="w-16 h-16 rounded-2xl bg-accent-50 dark:bg-accent-500/10 flex items-center justify-center animate-pulse">
                        <AlertTriangle size={32} className="text-accent-500 dark:text-accent-400" />
                    </div>
                    <div>
                        <p className="font-bold text-dark-900 dark:text-white text-lg mb-1">تأكيد حذف القسم</p>
                        <p className="text-sm text-slate-500 dark:text-slate-400">هل أنت متأكد من حذف قسم "{showDelModule?.label}" بشكل نهائي؟</p>
                    </div>
                    <div className="flex gap-3 w-full mt-2">
                        <button onClick={() => setShowDelModule(null)}
                            className="flex-1 py-3 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-2xl hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors">إلغاء</button>
                        <button onClick={deleteModule}
                            className="flex-1 py-3 text-sm font-bold text-white bg-accent-500 hover:bg-accent-600 rounded-2xl shadow-md shadow-accent-500/10 transition-all">حذف القسم</button>
                    </div>
                </div>
            </Modal>
        </AdminLayout>
    );
}
