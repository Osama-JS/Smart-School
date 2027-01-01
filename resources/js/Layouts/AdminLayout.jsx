import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import {
    LayoutDashboard, Users, Calendar, Settings, Search, Bell,
    Menu, X, BookOpen, Clock, ShieldCheck, Map, Activity,
    Home, LogOut, ChevronDown, CheckSquare, CheckCircle, Store, Sun, Moon,
    PanelLeftClose, PanelLeftOpen, User, FileText, Sliders, Layers, BarChart,
    UserPlus, FileSignature, ShieldAlert, ListTodo, AlertTriangle, Eye, Shield,
    HeartPulse, GraduationCap, ArrowUp, ClipboardList, Book, Library, Briefcase,
    Star, AlertCircle, Megaphone, Trophy, Medal, Database, Award, Building2,
    Palette, Globe, MoreHorizontal, Wallet, Receipt, Bus
} from 'lucide-react';
import NotificationDropdown from '@/Components/NotificationDropdown';
import ToastNotification from '@/Components/ToastNotification';

export default function AdminLayout({ children, activeMenu = 'المستخدمون' }) {
    const {
        auth,
        logo_url,
        isAdmin,
        isSystemAdmin,
        isChairman,
        canManageExecutive = false,
        canViewExecutive = false,
        chairmanActiveBranchId,
        chairmanActiveBranch,
        chairmanBranches = [],
        active_child_id,
        pending_notification_approvals_count = 0,
        can_review_employee_requests = false,
    } = usePage().props;

    const { url } = usePage();

    const [sidebarOpen, setSidebarOpen] = useState(true);
    const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);
    const [sidebarClosing, setSidebarClosing] = useState(false);
    const [profileDropdown, setProfileDropdown] = useState(false);
    const [branchDropdown, setBranchDropdown] = useState(false);
    const [moreDeptDropdown, setMoreDeptDropdown] = useState(false);
    const [childSwitchModal, setChildSwitchModal] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const [mobileSearchOpen, setMobileSearchOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [visibleDeptCount, setVisibleDeptCount] = useState(99);

    const sidebarSearchRef = useRef(null);
    const deptBarRef = useRef(null);

    const [theme, setTheme] = useState(() => {
        if (typeof window !== 'undefined') {
            return localStorage.getItem('theme') || 'light';
        }
        return 'light';
    });

    const handleChairmanSwitchBranch = (branchId, redirectTo = null) => {
        setBranchDropdown(false);
        router.post(
            route('executive.switch-branch'),
            { branch_id: branchId, redirect_to: redirectTo },
            { preserveScroll: true }
        );
    };

    const isMenuActive = useCallback((menuUrl, menuName, menuKey = null) => {
        if (menuName === activeMenu || menuKey === activeMenu) return true;
        if (!menuUrl || menuUrl === '#') return false;
        try {
            const path = new URL(menuUrl, window.location.origin).pathname;
            if (path === '/') return url === '/' || url === '';
            return url.startsWith(path);
        } catch (e) {
            return false;
        }
    }, [activeMenu, url]);

    const hasPermission = useCallback((permissionName) => {
        if (isAdmin || isChairman) return true;
        if (!permissionName) return true;
        const list = String(permissionName).split('|').map((p) => p.trim()).filter(Boolean);
        return list.some((perm) => auth?.permissions?.includes(perm));
    }, [isAdmin, isChairman, auth?.permissions]);

    const hasExecView = isChairman || canViewExecutive;
    const hasExecManage = isChairman || canManageExecutive;

    // Build departmental navigation hierarchy
    const departments = useMemo(() => {
        const safeRoute = (name, fallback = '#') => {
            try {
                return route().has(name) ? route(name) : fallback;
            } catch {
                return fallback;
            }
        };

        const rawDepartments = isSystemAdmin
            ? [
                {
                    id: 'sys_general',
                    name: 'إدارة النظام',
                    icon: Settings,
                    groups: [
                        {
                            title: 'إدارة النظام العام',
                            items: [
                                { name: 'الرئيسية', icon: Home, url: route('dashboard') },
                                { name: 'إدارة الفروع', icon: Store, url: route('hr.branches') },
                                { name: 'إدارة الصلاحيات', icon: Shield, url: route('admin.permissions') },
                                { name: 'إعدادات النظام', icon: Settings, url: route('admin.settings') },
                                { name: 'النسخ الاحتياطي', icon: Database, url: route('admin.backups') },
                            ]
                        }
                    ]
                },
                {
                    id: 'sys_reports',
                    name: 'التقارير والسجلات',
                    icon: BarChart,
                    groups: [
                        {
                            title: 'التقارير والإحصائيات',
                            items: [
                                { name: 'تقارير الأداء', icon: BarChart, url: route('admin.performance.index') },
                                { name: 'إحصائيات المرور', icon: Users, url: route('admin.traffic.index') },
                                { name: 'سجلات النظام', icon: Activity, url: route('admin.activity-logs.index') },
                            ]
                        }
                    ]
                }
            ]
            : [
                {
                    id: 'overview',
                    name: hasExecView ? 'التنفيذية' : 'الرئيسية',
                    icon: LayoutDashboard,
                    groups: [
                        {
                            title: hasExecView ? 'مكتب رئيس مجلس الإدارة' : 'القائمة الرئيسية',
                            items: [
                                { name: 'الرئيسية', icon: Home, url: route('dashboard'), role: '!طالب', allowParent: true },
                                ...(hasExecView ? [
                                    { name: 'لوحة القيادة التنفيذية', icon: LayoutDashboard, url: route('executive.dashboard') },
                                    ...(hasExecManage ? [
                                        { name: 'مركز الاعتمادات الموحد', icon: ShieldCheck, url: route('executive.approvals') },
                                    ] : []),
                                    { name: 'مقارنة الأداء الأكاديمي', icon: BarChart, url: route('executive.academic-comparison') },
                                    ...(hasExecManage ? [
                                        { name: 'التعميمات والقرارات', icon: Megaphone, url: route('executive.announcements') },
                                    ] : []),
                                    ...(isChairman ? [
                                        { name: 'سجل التفاعل والنشاط', icon: Users, url: route('admin.engagement.index') },
                                    ] : []),
                                ] : []),
                            ]
                        }
                    ]
                },
                {
                    id: 'parent_portal',
                    name: 'بوابة ولي الأمر',
                    icon: Users,
                    groups: [
                        {
                            title: 'بوابة ولي الأمر',
                            items: [
                                { name: 'مركز التحكم الشامل', icon: LayoutDashboard, url: route('parent.dashboard'), role: 'ولي أمر' },
                                { name: 'الجدول الأسبوعي', icon: Calendar, url: route('parent.timetable'), role: 'ولي أمر' },
                                { name: 'الحضور والغياب', icon: Clock, url: route('parent.attendance'), role: 'ولي أمر' },
                                { name: 'جدول الاختبارات', icon: ClipboardList, url: route('parent.exam-schedule'), role: 'ولي أمر' },
                                { name: 'المهام والواجبات', icon: ListTodo, url: route('parent.tasks'), role: 'ولي أمر' },
                                { name: 'المخالفات والتعهدات', icon: AlertTriangle, url: route('parent.discipline'), role: 'ولي أمر' },
                                { name: 'درجاتي ونتائجي', icon: Award, url: route('parent.grades'), role: 'ولي أمر' },
                                { name: 'سجل الإنجازات', icon: Trophy, url: route('parent.achievements'), role: 'ولي أمر' },
                                { name: 'المالية والأقساط', icon: Wallet, url: route('parent.finance'), role: 'ولي أمر' },
                                { name: 'النقل والمواصلات', icon: Bus, url: safeRoute('parent.transport', '/parent/transport'), role: 'ولي أمر' },
                                { name: 'العيادة والملف الطبي', icon: HeartPulse, url: safeRoute('parent.clinic', '/parent/clinic'), role: 'ولي أمر' },
                                { name: 'المكتبة الرقمية', icon: Library, url: route('parent.library'), role: 'ولي أمر' },
                                { name: 'إشعاراتي', icon: Bell, url: route('notifications.my-notifications'), role: 'ولي أمر' },
                            ]
                        }
                    ]
                },
                {
                    id: 'student_portal',
                    name: 'بوابة الطالب',
                    icon: GraduationCap,
                    groups: [
                        {
                            title: 'بوابة الطالب',
                            items: [
                                { name: 'لوحة الطالب', icon: Home, url: route('student.dashboard'), role: 'طالب' },
                                { name: 'الجدول الأسبوعي', icon: Calendar, url: route('student.timetable'), role: 'طالب' },
                                { name: 'الحضور والغياب', icon: Clock, url: route('student.attendance'), role: 'طالب' },
                                { name: 'جدول الاختبارات', icon: ClipboardList, url: route('student.exam-schedule'), role: 'طالب' },
                                { name: 'المهام والواجبات', icon: ListTodo, url: route('student.tasks'), role: 'طالب' },
                                { name: 'المخالفات والتعهدات', icon: AlertTriangle, url: route('student.discipline'), role: 'طالب' },
                                { name: 'درجاتي ونتائجي', icon: Award, url: route('student.grades'), role: 'طالب' },
                                { name: 'سجل الإنجازات', icon: Trophy, url: route('student.achievements'), role: 'طالب' },
                                { name: 'المالية والأقساط', icon: Wallet, url: route('student.finance'), role: 'طالب' },
                                { name: 'النقل والمواصلات', icon: Bus, url: safeRoute('student.transport', '/student/my-transport'), role: 'طالب' },
                                { name: 'المكتبة الرقمية', icon: Library, url: route('student.library'), role: 'طالب' },
                                { name: 'الأخبار والإعلانات', icon: Megaphone, url: route('news.index'), allowStudent: true },
                                { name: 'إشعاراتي', icon: Bell, url: route('notifications.my-notifications'), role: 'طالب' },
                            ]
                        }
                    ]
                },
                {
                    id: 'academic',
                    name: 'الأكاديمية',
                    icon: GraduationCap,
                    groups: [
                        {
                            title: 'الهيكلة والجداول',
                            items: [
                                { name: 'السنوات الدراسية', icon: Calendar, url: route('academic.years'), permission: 'إدارة السنوات الدراسية' },
                                { name: 'الصفوف والشعب', icon: Layers, url: route('academic.structure'), permission: 'إدارة الفصول الدراسية' },
                                { name: 'المواد الدراسية', icon: BookOpen, url: route('academic.subjects.index'), permission: 'إدارة المواد الدراسية' },
                                { name: 'إعداد الحصص اليومية', icon: Clock, url: route('academic.periods'), permission: 'إدارة الجداول الدراسية' },
                                { name: 'جدول الحصص العام', icon: Calendar, url: route('academic.timetable'), permission: 'إدارة الجداول الدراسية' },
                                { name: 'جدولي الدراسي', icon: Calendar, url: route('academic.my-timetable'), role: 'معلم' },
                                { name: 'التغطية والاحتياط', icon: ShieldCheck, url: route('academic.coverage.index'), permission: 'إدارة الجداول الدراسية' },
                                { name: 'جداول الاختبارات', icon: FileText, url: route('academic.exam-schedules.index'), permission: 'إدارة الجداول الدراسية' },
                                { name: 'قاعات الاختبارات', icon: Building2, url: route('academic.exam-halls.index'), permission: 'إدارة الجداول الدراسية' },
                            ]
                        },
                        {
                            title: 'الدرجات والنتائج',
                            items: [
                                { name: 'فترات الرصد', icon: Calendar, url: route('academic.result-periods.index'), permission: 'إدارة الدرجات' },
                                { name: 'سياسة الدرجات الموحدة', icon: Sliders, url: route('academic.grading-policy.index'), permission: 'إدارة الدرجات' },
                                { name: 'سجل الدرجات', icon: BarChart, url: route('academic.monthly-grades.index'), permission: 'عرض درجات الطلاب' },
                                { name: 'نتائج الفصل', icon: BarChart, url: route('academic.semester-results.index'), permission: 'إدارة الدرجات' },
                                { name: 'إصدار الشهادات', icon: Award, url: route('academic.certificates.index'), permission: 'عرض درجات الطلاب' },
                            ]
                        }
                    ]
                },
                {
                    id: 'students',
                    name: 'الطلاب',
                    icon: Users,
                    groups: [
                        {
                            title: 'بيانات الطلاب',
                            items: [
                                { name: 'الطلاب المسجلين', icon: UserPlus, url: route('academic.students'), permission: 'إدارة الطلاب' },
                                { name: 'الترفيع الجماعي', icon: ArrowUp, url: route('academic.promotions'), permission: 'إدارة الطلاب' },
                                { name: 'أولياء الأمور', icon: Users, url: route('academic.parents'), permission: 'إدارة أولياء الأمور' },
                            ]
                        },
                        {
                            title: 'الحضور والانضباط',
                            items: [
                                { name: 'الغياب المدرسي', icon: AlertTriangle, url: route('academic.attendances.index'), permission: 'إدارة الطلاب' },
                                { name: 'غياب الحصص', icon: Clock, url: route('academic.attendances.classes'), permission: 'إدارة الطلاب' },
                                { name: 'لائحة المخالفات (طلاب)', icon: ShieldAlert, url: route('academic.student-violation-types.index'), permission: 'إدارة الطلاب' },
                                { name: 'سجل المخالفات (طلاب)', icon: AlertCircle, url: route('academic.student-violations.index'), permission: 'إدارة الطلاب' },
                                { name: 'تعهدات الطلاب', icon: FileSignature, url: route('academic.student-pledges.index'), permission: 'إدارة الطلاب' },
                                { name: 'استدعاءات أولياء الأمور', icon: Users, url: route('academic.parent-summons.index'), permission: 'إدارة الطلاب' },
                                { name: 'زيارات أولياء الأمور', icon: UserPlus, url: route('academic.parent-visits.index'), permission: 'إدارة الطلاب' },
                            ]
                        },
                        {
                            title: 'التحفيز والعيادة',
                            items: [
                                { name: 'أنواع إنجازات الطلاب', icon: Star, url: route('academic.achievement-types.index'), permission: 'إدارة أنواع الإنجازات' },
                                { name: 'إعدادات التلعيب والشارات', icon: Medal, url: route('academic.gamification.index'), permission: 'إعدادات التلعيب والشارات' },
                                { name: 'سجل إنجازات الطلاب', icon: Trophy, url: route('academic.achievements.index'), permission: 'عرض إنجازات الطلاب' },
                                { name: 'لوحة العيادة', icon: HeartPulse, url: route('clinic.index'), permission: 'إدارة العيادة' },
                            ]
                        }
                    ]
                },
                {
                    id: 'supervision',
                    name: 'التوجيه',
                    icon: ClipboardList,
                    groups: [
                        {
                            title: 'التقييم والزيارات',
                            items: [
                                { name: 'التقييم', icon: Star, url: safeRoute('academic.evaluations.index', '/academic/evaluations'), permission: 'عرض التقييمات' },
                                { name: 'تقييم طلابي', icon: Star, url: safeRoute('academic.evaluations.students.entry', '/academic/evaluations/students/entry'), role: 'معلم' },
                                { name: 'الزيارات الصفية', icon: Eye, url: route('academic.classroom-visits'), permission: 'إدارة الزيارات الصفية' },
                                { name: 'زياراتي الصفية', icon: Eye, url: route('teacher.my-classroom-visits'), permission: 'عرض زياراتي الصفية' },
                            ]
                        },
                        {
                            title: 'التحضير والخطط',
                            items: [
                                { name: 'تحضير الحصص', icon: CheckSquare, url: route('teacher.class-attendances.index'), role: 'معلم' },
                                { name: 'دفاتري للتحضير', icon: BookOpen, url: route('teacher.lesson-preparations.index') },
                                { name: 'دفاتر تحضير المعلمين', icon: Book, url: route('academic.lesson-preparations'), permission: 'عرض دفاتر التحضير' },
                                { name: 'دفتر المتابعة', icon: ClipboardList, url: safeRoute('teacher.followup-books.index', '/teacher/followup-books') },
                                { name: 'إدارة ومتابعة دفاتر المتابعة', icon: ClipboardList, url: safeRoute('academic.followup-books.index', '/academic/followup-books') },
                                { name: 'متابعة انضباط التحضير', icon: BookOpen, url: route('admin.followup-books.index') },
                                { name: 'خططي الدراسية', icon: Map, url: route('teacher.study-plans.index') },
                                { name: 'متابعة الخطط الدراسية', icon: BookOpen, url: route('academic.study-plans.index'), permission: 'إدارة الخطط الدراسية' },
                                { name: 'قوالب الخطط الدراسية', icon: FileSignature, url: route('academic.study-plan-templates.index'), permission: 'إدارة قوالب الخطط الدراسية' },
                                { name: 'جدول المراقبة والاختبارات', icon: Calendar, url: route('teacher.my-exam-schedules') },
                            ]
                        }
                    ]
                },
                {
                    id: 'hr',
                    name: 'الموارد البشرية',
                    icon: Briefcase,
                    groups: [
                        {
                            title: 'الهيكل والموظفون',
                            items: [
                                { name: 'الأقسام والإدارات', icon: BookOpen, url: route('hr.departments'), permission: 'إدارة الأقسام' },
                                { name: 'الدرجات الوظيفية', icon: ShieldCheck, url: route('hr.job-grades'), permission: 'إدارة الدرجات الوظيفية' },
                                { name: 'الشفتات', icon: Clock, url: route('hr.shifts'), permission: 'إدارة الشفتات' },
                                { name: 'دليل الموظفين', icon: UserPlus, url: route('hr.employees'), permission: 'إدارة الموظفين' },
                                { name: 'توزيع الإشراف والنطاقات', icon: ShieldCheck, url: route('hr.supervision-scopes'), permission: 'عرض نطاقات الإشراف|إدارة نطاقات الإشراف|إدارة الموظفين' },
                            ]
                        },
                        {
                            title: 'الحضور والإجازات',
                            items: [
                                { name: 'سجل الحضور', icon: CheckSquare, url: route('hr.attendance'), permission: 'إدارة الحضور والانصراف' },
                                { name: 'كشف الحضور الشهري', icon: FileText, url: route('hr.attendance.report'), permission: 'إدارة الحضور والانصراف' },
                                { name: 'الإجازات الرسمية', icon: Calendar, url: route('hr.holidays'), permission: 'إدارة الموظفين' },
                                { name: 'أنواع الإجازات', icon: Sliders, url: route('hr.leave-types'), permission: 'إدارة الموظفين' },
                                { name: 'أرصدة الإجازات', icon: Activity, url: route('hr.leave-balances'), permission: 'إدارة الموظفين' },
                                { name: 'إجازات الموظفين', icon: Clock, url: route('hr.leaves'), permission: 'إدارة الموظفين' },
                            ]
                        },
                        {
                            title: 'السلوك والتقييم',
                            items: [
                                { name: 'أنواع المخالفات', icon: ShieldAlert, url: route('hr.violation-types'), permission: 'إدارة أنواع المخالفات' },
                                { name: 'مخالفات الموظفين', icon: AlertTriangle, url: route('hr.employee-violations'), permission: 'إدارة المخالفات' },
                                { name: 'أنواع الإنجازات', icon: Star, url: route('hr.achievement-types'), permission: 'عرض أنواع الإنجازات' },
                                { name: 'سجل الإنجازات', icon: CheckCircle, url: route('hr.employee-achievements'), permission: 'عرض الإنجازات' },
                                { name: 'قوالب التقييم', icon: FileSignature, url: route('hr.appraisals.templates.index'), permission: 'إدارة التقييمات الإدارية' },
                                { name: 'دورات التقييم', icon: Calendar, url: route('hr.appraisals.cycles.index'), permission: 'إدارة التقييمات الإدارية' },
                                { name: hasPermission('إدارة التقييمات الإدارية') ? 'تقييمات الأداء' : 'تقييماتي', icon: Star, url: route('hr.appraisals.index') },
                            ]
                        },
                        {
                            title: 'الطلبات والاجتماعات',
                            items: [
                                { name: 'طلبات الموظفين', icon: Layers, url: route('hr.requests.index'), allowIf: Boolean(can_review_employee_requests) },
                                { name: 'طلباتي', icon: FileText, url: route('hr.my-requests.index'), permission: null },
                                { name: 'مخالفاتي', icon: AlertCircle, url: route('hr.my-violations'), permission: 'عرض مخالفاتي' },
                                { name: 'إنجازاتي', icon: Star, url: route('hr.my-achievements'), permission: null },
                                { name: 'الإجتماعات', icon: Users, url: route('meetings.index'), permission: 'إدارة الاجتماعات' },
                            ]
                        }
                    ]
                },
                {
                    id: 'finance',
                    name: 'المالية',
                    icon: Wallet,
                    groups: [
                        {
                            title: 'الإدارة المالية للطلاب',
                            items: [
                                { name: 'لوحة المالية', icon: Wallet, url: safeRoute('finance.dashboard', '/finance/dashboard'), permission: 'عرض لوحة المالية' },
                                { name: 'فواتير وحسابات الطلاب', icon: FileText, url: safeRoute('finance.invoices.index', '/finance/invoices'), permission: 'عرض فواتير الطلاب' },
                                { name: 'إنزال الرسوم الدراسية', icon: Layers, url: safeRoute('finance.billing.index', '/finance/billing'), permission: 'إنزال الرسوم الدراسية الجماعي|إصدار وتعديل الفواتير' },
                                { name: 'رفع وخفض الرسوم', icon: ArrowUp, url: safeRoute('finance.fee-adjustments.index', '/finance/fee-adjustments'), permission: 'رفع وخفض الرسوم الدراسية' },
                                { name: 'التحصيل وسندات القبض', icon: Receipt, url: safeRoute('finance.payments.index', '/finance/payments'), permission: 'تحصيل وتسجيل سندات القبض|عرض فواتير الطلاب' },
                                { name: 'مراقب تواريخ السندات', icon: Clock, url: safeRoute('finance.payments.date-monitor.index', '/finance/payments/date-monitor'), permission: 'مراقبة وتعديل تواريخ السندات' },
                                { name: 'مراجعة التحويلات والخصومات', icon: CheckCircle, url: safeRoute('finance.approvals.index', '/finance/approvals'), permission: 'مراجعة واعتماد التحويلات البنكية|إدارة واعتماد الخصومات والمنح' },
                                { name: 'الجهات المانحة والمنح', icon: Award, url: safeRoute('finance.sponsors.index', '/finance/sponsors'), permission: 'عرض الجهات المانحة وكشوفاتها|إدارة الجهات المانحة والمنح الدراسية|عرض التقارير المالية' },
                                { name: 'التقارير المالية', icon: BarChart, url: safeRoute('finance.reports.index', '/finance/reports'), permission: 'عرض التقارير المالية' },
                                { name: 'إعدادات الرسوم والخطط', icon: Sliders, url: safeRoute('finance.settings.index', '/finance/settings'), permission: 'عرض إعدادات النظام المالي|إدارة إعدادات الرسوم والخطط' },
                            ]
                        }
                    ]
                },
                {
                    id: 'transport',
                    name: 'النقل والمواصلات',
                    icon: Bus,
                    groups: [
                        {
                            title: 'إدارة النقل والمواصلات',
                            items: [
                                { name: 'لوحة النقل', icon: LayoutDashboard, url: safeRoute('transport.dashboard', '/transport'), permission: 'عرض لوحة النقل' },
                                { name: 'متابعة وحالات الحافلات', icon: Activity, url: safeRoute('transport.monitoring.index', '/transport/monitoring'), permission: 'عرض لوحة النقل' },
                                { name: 'مناطق النقل', icon: Map, url: safeRoute('transport.zones.index', '/transport/zones'), permission: 'إدارة مناطق النقل' },
                                { name: 'الحافلات', icon: Bus, url: safeRoute('transport.vehicles.index', '/transport/vehicles'), permission: 'إدارة الحافلات' },
                                { name: 'مشرفو الحافلات', icon: Users, url: safeRoute('transport.staff.index', '/transport/staff'), permission: 'إدارة السائقين والمشرفين' },
                                { name: 'المسارات والمحطات', icon: Layers, url: safeRoute('transport.routes.index', '/transport/routes'), permission: 'إدارة المسارات والمحطات' },
                                { name: 'اشتراكات الطلاب', icon: UserPlus, url: safeRoute('transport.subscriptions.index', '/transport/subscriptions'), permission: 'إدارة اشتراكات النقل' },
                                { name: 'الرحلات والتحضير', icon: ClipboardList, url: safeRoute('transport.trips.index', '/transport/trips'), permission: 'إدارة الرحلات والتحضير' },
                                { name: 'تقارير النقل', icon: BarChart, url: safeRoute('transport.reports.index', '/transport/reports'), permission: 'عرض تقارير النقل' },
                            ]
                        }
                    ]
                },
                {
                    id: 'reports',
                    name: 'التقارير',
                    icon: BarChart,
                    groups: [
                        {
                            title: 'منظومة التقارير',
                            items: [
                                { name: 'مركز التقارير', icon: FileText, url: route('reports.center'), permission: 'عرض مركز التقارير|تقارير شؤون الموظفين والـ HR|تقارير الإشراف الأكاديمي|تقارير الطلاب والحضور|تقارير العيادة المدرسية|تقارير التوجيه والإرشاد|تقارير الاختبارات والنتائج|تقارير الجداول والاحتياط|تقارير الاجتماعات والمجالس|عرض التقارير المالية|عرض تقارير النقل|عرض مؤشرات الأداء في مركز التقارير|استخدام منشئ التقارير المخصصة|إدارة تصميم التقارير الرسمية' },
                                { name: 'التقارير', icon: FileText, url: route('reports.index'), permission: 'إدارة التقارير' },
                                { name: 'تقاريري', icon: FileText, url: route('hr.reports.my-reports.index'), permission: null },
                                { name: 'إدارة القوالب', icon: Settings, url: route('reports.templates'), permission: 'إدارة قوالب التقارير' },
                                { name: 'تصميم التقارير الرسمية', icon: Palette, url: route('reports.design-settings'), permission: 'إدارة تصميم التقارير الرسمية' },
                            ]
                        },
                        ...(isChairman ? [{
                            title: 'التحليلات التقنية',
                            items: [
                                { name: 'تقارير الأداء', icon: BarChart, url: route('admin.performance.index') },
                                { name: 'إحصائيات المرور', icon: Activity, url: route('admin.traffic.index') },
                            ]
                        }] : [])
                    ]
                },
                {
                    id: 'comms_admin',
                    name: 'التواصل والنظام',
                    icon: Megaphone,
                    groups: [
                        {
                            title: 'الإشعارات والتواصل',
                            items: [
                                { name: 'إنشاء إشعار وطلباتي', icon: Bell, url: route('admin.notifications.campaigns.index'), permission: 'إنشاء إشعار|إرسال إشعار مباشر' },
                                { name: 'صندوق الاعتمادات', icon: ShieldCheck, url: route('admin.notifications.approvals.index'), permission: 'اعتماد الإشعارات|الاعتماد النهائي للإشعارات', badge: pending_notification_approvals_count },
                                { name: 'إرسال إشعارات', icon: Bell, url: route('admin.notifications.send'), permission: 'إرسال إشعار مباشر' },
                                { name: 'مراقبة الإشعارات', icon: Eye, url: route('admin.notifications.global-monitor'), permission: 'مراقبة الإشعارات الشاملة' },
                                { name: 'سياسات الاعتماد', icon: Sliders, url: route('admin.notifications.policies.index'), permission: 'إدارة سياسات الاعتماد|إدارة قوالب الإشعارات' },
                                ...(isChairman ? [
                                    { name: 'إعدادات الإشعارات التلقائية', icon: Bell, url: route('admin.notifications.settings'), permission: 'إدارة إعدادات الإشعارات التلقائية' },
                                ] : []),
                            ]
                        },
                        {
                            title: 'المحتوى والمكتبة',
                            items: [
                                { name: 'الأخبار والإعلانات', icon: Megaphone, url: route('news.index'), allowStudent: true },
                                { name: 'المكتبة الرقمية', icon: Library, url: route('academic.library.digital.index'), permission: 'عرض المكتبة الرقمية' },
                                { name: 'الكتب الورقية', icon: Book, url: route('academic.library.books.index'), permission: 'عرض الكتب الورقية' },
                                { name: 'استعارة الكتب', icon: BookOpen, url: route('academic.library.borrowings.index'), permission: 'عرض الاستعارات' },
                            ]
                        },
                        {
                            title: 'إدارة النظام',
                            items: [
                                { name: 'المستخدمون', icon: Users, url: route('users.index'), permission: 'إدارة المستخدمين|عرض المستخدمين' },
                                ...((isSystemAdmin || isChairman) ? [
                                    { name: 'إدارة الفروع', icon: Store, url: route('hr.branches') },
                                    { name: 'إدارة الصلاحيات', icon: Shield, url: route('admin.permissions') },
                                    { name: 'إعدادات النظام', icon: Settings, url: route('admin.settings') },
                                    { name: 'النسخ الاحتياطي', icon: Database, url: route('admin.backups') },
                                ] : []),
                                ...((isAdmin || isSystemAdmin || isChairman) ? [
                                    { name: 'سجل النشاطات', icon: Activity, url: route('admin.activity-logs.index') },
                                ] : []),
                                ...((isAdmin && !isChairman) ? [
                                    { name: 'سجل التفاعل والنشاط', icon: Users, url: route('admin.engagement.index') },
                                ] : []),
                            ]
                        }
                    ]
                }
            ];

        const userRoleName = auth?.user?.role?.name;

        const filterItem = (item) => {
            if (userRoleName === 'طالب') {
                return item.role === 'طالب' || item.allowStudent === true;
            }
            if (userRoleName === 'ولي أمر') {
                return item.role === 'ولي أمر' || item.allowParent === true;
            }
            if (item.role) {
                if (item.role.startsWith('!') && userRoleName === item.role.substring(1)) return false;
                if (!item.role.startsWith('!') && userRoleName !== item.role) return false;
            }
            if (item.allowIf !== undefined) {
                return Boolean(item.allowIf);
            }
            return !item.permission || hasPermission(item.permission);
        };

        // For students and parents, merge into their single dedicated portal cleanly
        if (userRoleName === 'طالب') {
            return rawDepartments
                .filter((d) => d.id === 'student_portal')
                .map((d) => ({
                    ...d,
                    groups: d.groups.map((g) => ({ ...g, items: g.items.filter(filterItem) })).filter((g) => g.items.length > 0),
                    badge: 0,
                }))
                .filter((d) => d.groups.length > 0);
        }

        if (userRoleName === 'ولي أمر') {
            return rawDepartments
                .filter((d) => d.id === 'parent_portal')
                .map((d) => ({
                    ...d,
                    groups: d.groups.map((g) => ({ ...g, items: g.items.filter(filterItem) })).filter((g) => g.items.length > 0),
                    badge: 0,
                }))
                .filter((d) => d.groups.length > 0);
        }

        return rawDepartments
            .filter((d) => d.id !== 'student_portal' && d.id !== 'parent_portal')
            .map((d) => {
                const groups = d.groups
                    .map((g) => ({ ...g, items: g.items.filter(filterItem) }))
                    .filter((g) => g.items.length > 0);
                const badge = groups.reduce(
                    (sum, g) => sum + g.items.reduce((s, item) => s + (Number(item.badge) || 0), 0),
                    0
                );
                return { ...d, groups, badge };
            })
            .filter((d) => d.groups.length > 0);
    }, [
        isSystemAdmin,
        isChairman,
        hasExecView,
        hasExecManage,
        isAdmin,
        auth?.user?.role?.name,
        can_review_employee_requests,
        pending_notification_approvals_count,
        hasPermission,
    ]);

    // Split pinned main menu (overview) out of the header tabs so it always sits at the top of the sidebar
    const pinnedDepartment = useMemo(
        () => departments.find((d) => d.id === 'overview') || null,
        [departments]
    );
    const headerDepartments = useMemo(
        () => departments.filter((d) => d.id !== 'overview'),
        [departments]
    );

    // Determine which department tab owns the current active URL
    const routeDeptId = useMemo(() => {
        for (const dept of headerDepartments) {
            for (const group of dept.groups) {
                for (const item of group.items) {
                    if (isMenuActive(item.url, item.name)) {
                        return dept.id;
                    }
                }
            }
        }
        return null;
    }, [headerDepartments, isMenuActive]);

    const [selectedDeptId, setSelectedDeptId] = useState(() => {
        if (typeof window !== 'undefined') {
            const saved = localStorage.getItem('erp_active_dept');
            return saved === 'overview' ? null : (saved || null);
        }
        return null;
    });

    // Keep active department synced with the current URL when navigating
    useEffect(() => {
        if (routeDeptId) {
            setSelectedDeptId(routeDeptId);
            if (typeof window !== 'undefined') {
                localStorage.setItem('erp_active_dept', routeDeptId);
            }
        }
    }, [routeDeptId]);

    const activeDepartment = useMemo(() => {
        if (headerDepartments.length === 0) return null;
        return (
            headerDepartments.find((d) => d.id === selectedDeptId) ||
            headerDepartments.find((d) => d.id === routeDeptId) ||
            headerDepartments[0]
        );
    }, [headerDepartments, selectedDeptId, routeDeptId]);

    const handleSelectDepartment = useCallback((deptId) => {
        setSelectedDeptId(deptId);
        setMoreDeptDropdown(false);
        setSearchQuery('');
        if (typeof window !== 'undefined') {
            localStorage.setItem('erp_active_dept', deptId);
        }
        // Automatically expand sidebar on desktop when switching department
        if (typeof window !== 'undefined' && window.innerWidth >= 1024 && !sidebarOpen) {
            setSidebarOpen(true);
        }
    }, [sidebarOpen]);

    // Responsive department bar overflow calculation (Desktop / Laptop / Tablet)
    useEffect(() => {
        if (typeof window === 'undefined' || !deptBarRef.current) return;
        const container = deptBarRef.current;

        const calculate = () => {
            const width = container.clientWidth;
            if (width <= 0) {
                setVisibleDeptCount(headerDepartments.length);
                return;
            }
            const estTabWidth = 118;
            const moreBtnWidth = 92;
            const totalNeeded = headerDepartments.length * estTabWidth;
            if (width >= totalNeeded) {
                setVisibleDeptCount(headerDepartments.length);
            } else {
                const count = Math.max(1, Math.floor((width - moreBtnWidth) / estTabWidth));
                setVisibleDeptCount(Math.min(count, headerDepartments.length));
            }
        };

        calculate();
        const ro = new ResizeObserver(calculate);
        ro.observe(container);
        return () => ro.disconnect();
    }, [headerDepartments.length, sidebarOpen]);

    const visibleDepartments = headerDepartments.slice(0, visibleDeptCount);
    const overflowDepartments = headerDepartments.slice(visibleDeptCount);
    const isActiveInOverflow = overflowDepartments.some((d) => d.id === activeDepartment?.id);
    const overflowBadgeSum = overflowDepartments.reduce((sum, d) => sum + (d.badge || 0), 0);

    // Flatten all accessible navigation items for global search across ALL departments
    const allNavItems = useMemo(() => {
        return departments.flatMap((dept) =>
            dept.groups.flatMap((group) =>
                group.items.map((item) => ({
                    ...item,
                    deptId: dept.id,
                    deptName: dept.name,
                    groupTitle: group.title,
                }))
            )
        );
    }, [departments]);

    const searchResults = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return [];
        return allNavItems.filter(
            (item) =>
                item.url &&
                (item.name.toLowerCase().includes(q) ||
                    item.groupTitle.toLowerCase().includes(q) ||
                    item.deptName.toLowerCase().includes(q))
        );
    }, [allNavItems, searchQuery]);

    // Theme sync
    useEffect(() => {
        if (theme === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        localStorage.setItem('theme', theme);
    }, [theme]);

    // Scroll detection
    useEffect(() => {
        const handleScroll = () => setScrolled(window.scrollY > 10);
        window.addEventListener('scroll', handleScroll, { passive: true });
        return () => window.removeEventListener('scroll', handleScroll);
    }, []);

    // Scroll active sidebar item into view
    useEffect(() => {
        const timer = setTimeout(() => {
            const activeItem = document.querySelector('.erp-sidebar-item.active');
            if (activeItem) {
                activeItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }, 120);
        return () => clearTimeout(timer);
    }, [url, activeDepartment?.id]);

    // Close dropdowns on outside click
    useEffect(() => {
        const handleClick = () => {
            setProfileDropdown(false);
            setBranchDropdown(false);
            setMoreDeptDropdown(false);
        };
        if (profileDropdown || branchDropdown || moreDeptDropdown) {
            document.addEventListener('click', handleClick);
        }
        return () => document.removeEventListener('click', handleClick);
    }, [profileDropdown, branchDropdown, moreDeptDropdown]);

    // Animated close for mobile sidebar
    const closeMobileSidebar = useCallback(() => {
        setSidebarClosing(true);
        setTimeout(() => {
            setMobileSidebarOpen(false);
            setSidebarClosing(false);
        }, 250);
    }, []);

    // Keyboard shortcuts: Ctrl/Cmd+K to focus search, Escape to close overlays
    useEffect(() => {
        const handleKey = (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                if (window.innerWidth < 768) {
                    setMobileSearchOpen(true);
                } else {
                    if (!sidebarOpen) setSidebarOpen(true);
                    setTimeout(() => sidebarSearchRef.current?.focus(), 60);
                }
            } else if (e.key === 'Escape') {
                if (moreDeptDropdown) setMoreDeptDropdown(false);
                if (mobileSearchOpen) setMobileSearchOpen(false);
                if (mobileSidebarOpen) closeMobileSidebar();
                if (searchQuery) setSearchQuery('');
            }
        };
        document.addEventListener('keydown', handleKey);
        return () => document.removeEventListener('keydown', handleKey);
    }, [mobileSidebarOpen, mobileSearchOpen, moreDeptDropdown, sidebarOpen, searchQuery, closeMobileSidebar]);

    // Lock body scroll when mobile sidebar is open
    useEffect(() => {
        document.body.style.overflow = mobileSidebarOpen ? 'hidden' : '';
        return () => { document.body.style.overflow = ''; };
    }, [mobileSidebarOpen]);

    // Bottom navigation items (mobile only)
    const bottomNavItems = [
        { name: 'الرئيسية', icon: Home, url: route('dashboard'), key: 'الرئيسية' },
        { name: 'الموظفين', icon: Users, url: route('hr.employees'), key: 'دليل الموظفين', permission: 'إدارة الموظفين' },
        { name: 'الحضور', icon: CheckSquare, url: route('hr.attendance'), key: 'سجل الحضور', permission: 'إدارة الحضور والانصراف' },
        { name: 'المزيد', icon: Menu, action: 'sidebar', key: '__more' },
    ];
    const filteredBottomNavItems = bottomNavItems.filter((item) => !item.permission || hasPermission(item.permission));

    const showDeptBar = headerDepartments.length > 1;
    const isSearching = searchQuery.trim() !== '';

    const sidebarContent = (
        <div className="flex flex-col h-full">
            {/* Brand Line */}
            <div className="brand-line" />

            {/* Logo & Close button for mobile */}
            <div className="px-4 py-3.5 flex items-center gap-3 border-b border-white/10">
                <img
                    src={logo_url || '/images/school_logo.png'}
                    alt="مدارس القيم"
                    className="h-10 w-10 rounded-xl object-contain bg-white/10 p-1 shrink-0"
                />
                <div className="leading-tight overflow-hidden flex-1 min-w-0">
                    <h1 className="font-bold text-white text-[14.5px] truncate">مدارس القيم</h1>
                    <p className="text-[10.5px] text-gray-500 truncate">
                        {activeDepartment ? activeDepartment.name : 'المنظومة المدرسية الذكية'}
                    </p>
                </div>
                <button
                    className="lg:hidden erp-btn-ghost text-gray-400 hover:text-white hover:bg-white/10 rounded-lg p-1.5"
                    onClick={closeMobileSidebar}
                    aria-label="إغلاق القائمة"
                >
                    <X size={19} />
                </button>
            </div>

            {/* Sidebar Global Search Bar */}
            <div className="px-3 pt-3 pb-2 border-b border-white/10">
                <div className="relative flex items-center">
                    <Search
                        size={15}
                        className={`absolute right-3 pointer-events-none transition-colors ${
                            isSearching ? 'text-primary-500' : 'text-slate-400'
                        }`}
                    />
                    <input
                        ref={sidebarSearchRef}
                        type="text"
                        placeholder="بحث في جميع القوائم..."
                        className="w-full rounded-md bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 text-slate-800 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 pr-9 pl-12 py-2 text-[12.5px] font-semibold focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500/60 focus:bg-white dark:focus:bg-slate-900 transition-all"
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                    />
                    {isSearching ? (
                        <button
                            type="button"
                            onClick={() => setSearchQuery('')}
                            className="absolute left-2.5 p-0.5 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors"
                            aria-label="مسح البحث"
                        >
                            <X size={14} />
                        </button>
                    ) : (
                        <kbd className="hidden lg:inline-flex absolute left-2.5 items-center px-1.5 py-0.5 text-[10px] font-bold text-slate-400 dark:text-slate-500 bg-white/80 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-700 rounded pointer-events-none">
                            Ctrl+K
                        </kbd>
                    )}
                </div>

                {/* Mobile Department Pills (only shown on < md inside Drawer when user has > 1 department) */}
                {showDeptBar && !isSearching && (
                    <div className="md:hidden mt-2.5 -mx-1 px-1 flex items-center gap-1.5 overflow-x-auto pb-1 no-scrollbar">
                        {headerDepartments.map((dept) => {
                            const Icon = dept.icon;
                            const isDeptActive = activeDepartment?.id === dept.id;
                            return (
                                <button
                                    key={dept.id}
                                    type="button"
                                    onClick={() => handleSelectDepartment(dept.id)}
                                    className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md text-[11.5px] font-bold whitespace-nowrap shrink-0 transition-all ${
                                        isDeptActive
                                            ? 'bg-primary-600 text-white shadow-sm'
                                            : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700'
                                    }`}
                                >
                                    <Icon size={13} />
                                    <span>{dept.name}</span>
                                    {dept.badge > 0 && (
                                        <span className={`px-1.5 py-0.2 rounded-full text-[9.5px] font-black ${
                                            isDeptActive ? 'bg-white text-rose-600' : 'bg-rose-500 text-white'
                                        }`}>
                                            {dept.badge}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Menu Groups (Contextual to Active Department OR Global Search Results) */}
            <nav className="flex-1 overflow-y-auto py-3 px-2 space-y-4" scroll-region="true">
                {isSearching ? (
                    <div>
                        <div className="flex items-center justify-between px-3 mb-2">
                            <p className="erp-sidebar-section !p-0 !m-0">نتائج البحث</p>
                            <span className="text-[10px] font-black px-1.5 py-0.5 rounded-md bg-primary-500/15 text-primary-600 dark:text-primary-400">
                                {searchResults.length}
                            </span>
                        </div>
                        {searchResults.length > 0 ? (
                            <ul className="space-y-0.5">
                                {searchResults.map((menu, index) => {
                                    const isActive = isMenuActive(menu.url, menu.name);
                                    return (
                                        <li key={`${menu.deptId}-${menu.url}-${index}`}>
                                            <Link
                                                href={menu.url}
                                                className={`erp-sidebar-item ${isActive ? 'active' : ''} !py-2`}
                                                onClick={() => {
                                                    setSelectedDeptId(menu.deptId);
                                                    localStorage.setItem('erp_active_dept', menu.deptId);
                                                    setSearchQuery('');
                                                    if (mobileSidebarOpen) closeMobileSidebar();
                                                }}
                                            >
                                                <menu.icon size={17} className="sidebar-icon" />
                                                <div className="flex-1 min-w-0 leading-tight">
                                                    <span className="block truncate">{menu.name}</span>
                                                    <span className={`block text-[10px] truncate mt-0.5 ${
                                                        isActive ? 'text-white/80' : 'text-slate-400 dark:text-slate-500'
                                                    }`}>
                                                        {menu.deptName} • {menu.groupTitle}
                                                    </span>
                                                </div>
                                                {menu.badge > 0 && (
                                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                                                        {menu.badge}
                                                    </span>
                                                )}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <div className="px-4 py-8 text-center">
                                <Search size={24} className="mx-auto text-slate-300 dark:text-slate-600 mb-2" />
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">
                                    لا توجد نتائج لـ «{searchQuery}»
                                </p>
                            </div>
                        )}
                    </div>
                ) : (
                    <>
                        {/* Pinned Main Menu (always visible across all department tabs) */}
                        {pinnedDepartment && pinnedDepartment.groups.map((group, gIdx) => (
                            <div
                                key={`pinned-${gIdx}`}
                                className="pb-3 border-b border-slate-200/70 dark:border-slate-800/80"
                            >
                                <p className="erp-sidebar-section">{group.title}</p>
                                <ul className="space-y-0.5">
                                    {group.items.map((menu, index) => {
                                        const isActive = isMenuActive(menu.url, menu.name);
                                        return (
                                            <li key={index}>
                                                <Link
                                                    href={menu.url || '#'}
                                                    className={`erp-sidebar-item ${isActive ? 'active' : ''}`}
                                                    onClick={() => {
                                                        if (mobileSidebarOpen) closeMobileSidebar();
                                                    }}
                                                >
                                                    <menu.icon size={17} className="sidebar-icon" />
                                                    <span className="flex-1 truncate">{menu.name}</span>
                                                    {menu.badge > 0 && (
                                                        <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                                                            {menu.badge}
                                                        </span>
                                                    )}
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}

                        {/* Active Department Menu Groups */}
                        {activeDepartment && activeDepartment.groups.map((group, gIdx) => (
                            <div key={`${activeDepartment.id}-${gIdx}`}>
                                <p className="erp-sidebar-section">{group.title}</p>
                                <ul className="space-y-0.5">
                                    {group.items.map((menu, index) => {
                                        const isActive = isMenuActive(menu.url, menu.name);
                                        return (
                                            <li key={index}>
                                                <Link
                                                    href={menu.url || '#'}
                                                    className={`erp-sidebar-item ${isActive ? 'active' : ''}`}
                                                    onClick={() => {
                                                        if (mobileSidebarOpen) closeMobileSidebar();
                                                    }}
                                                >
                                                    <menu.icon size={17} className="sidebar-icon" />
                                                    <span className="flex-1 truncate">{menu.name}</span>
                                                    {menu.badge > 0 && (
                                                        <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                                                            {menu.badge}
                                                        </span>
                                                    )}
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}
                    </>
                )}
            </nav>

            {/* Footer */}
            <div className="p-3.5 border-t border-white/10">
                <div className="flex items-center gap-3 px-1.5">
                    <div className="h-9 w-9 rounded-lg bg-gradient-to-br from-green-700/50 to-green-900/50 flex items-center justify-center shrink-0 ring-1 ring-green-600/30">
                        <User size={16} className="text-green-300" />
                    </div>
                    <div className="flex-1 min-w-0">
                        <p className="text-xs font-semibold text-slate-200 truncate">
                            {auth?.user?.name || 'مستخدم'}
                        </p>
                        <p className="text-[10px] text-gray-500 truncate">
                            {auth?.user?.role?.name || auth?.user?.username || 'admin'}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );

    return (
        <div className="min-h-screen flex font-sans" dir="rtl">
            {/* Desktop Sidebar */}
            <aside
                className={`erp-sidebar z-20 hidden lg:flex flex-col shrink-0 sticky top-0 h-screen transition-all duration-300 ${
                    sidebarOpen ? 'w-[264px]' : 'w-0 overflow-hidden'
                }`}
            >
                {sidebarContent}
            </aside>

            {/* Mobile & Tablet Drawer Sidebar */}
            {mobileSidebarOpen && (
                <div className="fixed inset-0 z-[60] lg:hidden">
                    <div
                        className={`sidebar-backdrop ${sidebarClosing ? 'closing' : ''}`}
                        onClick={closeMobileSidebar}
                    />
                    <aside className={`sidebar-mobile-panel erp-sidebar flex flex-col ${sidebarClosing ? 'closing' : ''}`}>
                        {sidebarContent}
                    </aside>
                </div>
            )}

            {/* Main Area */}
            <div className="flex-1 flex flex-col min-h-screen overflow-hidden min-w-0">
                {/* Topbar with Departmental Navigation */}
                <header className={`erp-topbar z-30 relative flex items-center justify-between gap-2 px-3 sm:px-4 lg:px-5 ${scrolled ? 'scrolled' : ''}`}>
                    {/* Right side: Menu Toggle + Branch Badge */}
                    <div className="flex items-center gap-1.5 sm:gap-2 shrink-0">
                        <button
                            className="erp-btn-ghost lg:hidden"
                            onClick={() => setMobileSidebarOpen(true)}
                            aria-label="فتح القائمة"
                        >
                            <Menu size={22} />
                        </button>
                        <button
                            className="erp-btn-ghost hidden lg:flex"
                            onClick={() => setSidebarOpen(!sidebarOpen)}
                            aria-label="تبديل القائمة"
                        >
                            {sidebarOpen ? <PanelLeftClose size={20} /> : <PanelLeftOpen size={20} />}
                        </button>

                        {/* Branch Badge (shown on xl+ to preserve space for departments) */}
                        {auth?.user?.branch && (
                            <div className="hidden xl:flex items-center gap-1.5 px-2.5 py-1 bg-primary-50 dark:bg-primary-500/10 border border-primary-100 dark:border-primary-500/20 rounded-xl text-primary-700 dark:text-primary-400">
                                <Store size={14} />
                                <span className="text-xs font-bold max-w-[115px] truncate">{auth.user.branch.name}</span>
                            </div>
                        )}

                        {/* Mobile Search Button */}
                        <button
                            className="erp-btn-ghost md:hidden"
                            onClick={() => setMobileSearchOpen(true)}
                            aria-label="بحث"
                        >
                            <Search size={20} />
                        </button>
                    </div>

                    {/* Center: Horizontal Departments Bar (md+) */}
                    {showDeptBar && (
                        <nav
                            ref={deptBarRef}
                            aria-label="الإدارات الرئيسية"
                            className="hidden md:flex flex-1 min-w-0 items-center gap-1 mx-1"
                        >
                            {visibleDepartments.map((dept) => {
                                const Icon = dept.icon;
                                const isActive = activeDepartment?.id === dept.id;
                                return (
                                    <button
                                        key={dept.id}
                                        type="button"
                                        onClick={() => handleSelectDepartment(dept.id)}
                                        className={`relative inline-flex items-center gap-1.5 px-2.5 lg:px-3 py-2 rounded-md text-[12.5px] font-bold whitespace-nowrap shrink-0 transition-all ${
                                            isActive
                                                ? 'bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 ring-1 ring-primary-200/80 dark:ring-primary-500/30'
                                                : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800/80 hover:text-slate-900 dark:hover:text-white'
                                        }`}
                                    >
                                        <Icon size={15} className={isActive ? 'text-primary-600 dark:text-primary-400' : 'opacity-70'} />
                                        <span>{dept.name}</span>
                                        {dept.badge > 0 && (
                                            <span className="min-w-[18px] h-[18px] px-1 inline-flex items-center justify-center rounded-full text-[10px] font-black bg-rose-500 text-white leading-none">
                                                {dept.badge}
                                            </span>
                                        )}
                                        {isActive && (
                                            <span className="absolute -bottom-[11px] right-2.5 left-2.5 h-[3px] rounded-t-full bg-primary-600 dark:bg-primary-400" />
                                        )}
                                    </button>
                                );
                            })}

                            {/* Overflow "More" Dropdown */}
                            {overflowDepartments.length > 0 && (
                                <div className="relative shrink-0" onClick={(e) => e.stopPropagation()}>
                                    <button
                                        type="button"
                                        onClick={() => setMoreDeptDropdown(!moreDeptDropdown)}
                                        className={`relative inline-flex items-center gap-1.5 px-2.5 py-2 rounded-md text-[12.5px] font-bold whitespace-nowrap transition-all ${
                                            isActiveInOverflow || moreDeptDropdown
                                                ? 'bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 ring-1 ring-primary-200/80 dark:ring-primary-500/30'
                                                : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800/80 hover:text-slate-900 dark:hover:text-white'
                                        }`}
                                    >
                                        <MoreHorizontal size={16} />
                                        <span>{isActiveInOverflow ? activeDepartment.name : 'المزيد'}</span>
                                        {overflowBadgeSum > 0 && (
                                            <span className="min-w-[18px] h-[18px] px-1 inline-flex items-center justify-center rounded-full text-[10px] font-black bg-rose-500 text-white leading-none">
                                                {overflowBadgeSum}
                                            </span>
                                        )}
                                        <ChevronDown size={13} className={`transition-transform ${moreDeptDropdown ? 'rotate-180' : ''}`} />
                                    </button>

                                    {moreDeptDropdown && (
                                        <div className="absolute right-0 top-full mt-2 w-56 bg-white dark:bg-slate-900 rounded-lg shadow-lg border border-slate-200 dark:border-slate-800 py-1.5 z-50 animate-scale-in">
                                            <p className="px-3.5 py-1.5 text-[10.5px] font-black text-slate-400 dark:text-slate-500">
                                                باقي الإدارات
                                            </p>
                                            {overflowDepartments.map((dept) => {
                                                const Icon = dept.icon;
                                                const isActive = activeDepartment?.id === dept.id;
                                                return (
                                                    <button
                                                        key={dept.id}
                                                        type="button"
                                                        onClick={() => handleSelectDepartment(dept.id)}
                                                        className={`w-full flex items-center gap-2.5 px-3.5 py-2.5 text-xs font-bold transition-colors ${
                                                            isActive
                                                                ? 'bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300'
                                                                : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800'
                                                        }`}
                                                    >
                                                        <Icon size={15} className={isActive ? 'text-primary-600 dark:text-primary-400' : 'text-slate-400'} />
                                                        <span className="flex-1 text-right">{dept.name}</span>
                                                        {dept.badge > 0 && (
                                                            <span className="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                                                                {dept.badge}
                                                            </span>
                                                        )}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            )}
                        </nav>
                    )}

                    {/* Left side: Chairman Branch Switcher + Theme + Notifications + Profile */}
                    <div className="flex items-center gap-1 sm:gap-1.5 shrink-0">
                        {hasExecManage && (
                            <div className="relative">
                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        setBranchDropdown(!branchDropdown);
                                    }}
                                    className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border text-xs font-black transition-all ${
                                        chairmanActiveBranch
                                            ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300'
                                            : 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300'
                                    }`}
                                >
                                    <Building2 size={15} />
                                    <span className="hidden 2xl:inline max-w-[130px] truncate">
                                        {chairmanActiveBranch ? chairmanActiveBranch.name : 'جميع الفروع'}
                                    </span>
                                    <ChevronDown size={13} />
                                </button>

                                {branchDropdown && (
                                    <div
                                        className="absolute left-0 top-full mt-2 w-64 bg-white dark:bg-slate-900 rounded-lg shadow-lg border border-slate-200 dark:border-slate-800 py-2 z-50 animate-scale-in"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        <div className="px-3.5 py-2 border-b border-slate-100 dark:border-slate-800">
                                            <p className="text-[11px] font-black text-slate-400">التبديل الفوري لنطاق الفرع</p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => handleChairmanSwitchBranch('all', '/executive/dashboard')}
                                            className={`w-full flex items-center justify-between px-3.5 py-2.5 text-xs font-bold transition-colors ${
                                                !chairmanActiveBranch
                                                    ? 'bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300'
                                                    : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800'
                                            }`}
                                        >
                                            <span className="flex items-center gap-2">
                                                <Globe size={14} />
                                                جميع الفروع (النظرة الشاملة)
                                            </span>
                                            {!chairmanActiveBranch && <CheckCircle size={14} className="text-amber-500" />}
                                        </button>
                                        <div className="my-1 border-t border-slate-100 dark:border-slate-800 max-h-64 overflow-y-auto">
                                            {chairmanBranches.map((b) => {
                                                const active = Number(chairmanActiveBranchId) === Number(b.id);
                                                return (
                                                    <button
                                                        key={b.id}
                                                        type="button"
                                                        onClick={() => handleChairmanSwitchBranch(b.id)}
                                                        className={`w-full flex items-center justify-between px-3.5 py-2.5 text-xs font-bold transition-colors ${
                                                            active
                                                                ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300'
                                                                : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800'
                                                        }`}
                                                    >
                                                        <span className="flex items-center gap-2 truncate">
                                                            <span className={`w-2 h-2 rounded-full shrink-0 ${b.is_active ? 'bg-emerald-500' : 'bg-rose-400'}`} />
                                                            <span className="truncate">{b.name}</span>
                                                        </span>
                                                        {active && <CheckCircle size={14} className="text-emerald-600 shrink-0" />}
                                                    </button>
                                                );
                            })}
                                        </div>
                                        <div className="pt-1 border-t border-slate-100 dark:border-slate-800 px-2">
                                            <Link
                                                href={route('hr.branches')}
                                                onClick={() => setBranchDropdown(false)}
                                                className="flex items-center justify-center gap-1.5 w-full py-2 rounded-xl text-xs font-black text-primary-600 hover:bg-primary-50 dark:hover:bg-primary-950/30 transition-colors"
                                            >
                                                <Store size={14} />
                                                إدارة الفروع والمدراء
                                            </Link>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        <button
                            onClick={() => setTheme(theme === 'light' ? 'dark' : 'light')}
                            className="erp-btn-ghost text-slate-500 hover:text-primary-600 transition-colors"
                            aria-label="تبديل المظهر"
                        >
                            {theme === 'light' ? <Moon size={20} /> : <Sun size={20} />}
                        </button>

                        <NotificationDropdown />

                        <div className="relative">
                            <button
                                className="flex items-center gap-2 py-1 px-1.5 sm:px-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors"
                                onClick={(e) => { e.stopPropagation(); setProfileDropdown(!profileDropdown); }}
                                aria-label="الملف الشخصي"
                            >
                                <div className="text-left hidden 2xl:block">
                                    <p className="text-xs font-bold text-slate-800 dark:text-slate-100 leading-tight max-w-[120px] truncate">
                                        {auth?.user?.name || 'مستخدم'}
                                    </p>
                                    <p className="text-[10px] text-slate-500 dark:text-slate-400">
                                        {auth?.user?.role?.name || 'بدون دور'}
                                    </p>
                                </div>
                                <div className="h-9 w-9 rounded-lg bg-gradient-to-br from-[#6b9b37] to-[#437020] flex items-center justify-center ring-2 ring-white dark:ring-slate-800 shadow-sm">
                                    <User size={16} className="text-white" />
                                </div>
                            </button>

                            {profileDropdown && (
                                <div className="absolute left-0 top-full mt-2 w-52 bg-white dark:bg-slate-900 rounded-lg shadow-lg border border-slate-200 dark:border-slate-800 py-1.5 animate-scale-in z-50">
                                    <Link href={route('profile.edit')} className="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                        <User size={16} /> <span>الملف الشخصي</span>
                                    </Link>

                                    {auth?.user?.role?.name === 'ولي أمر' && (
                                        <button
                                            onClick={() => {
                                                setProfileDropdown(false);
                                                setChildSwitchModal(true);
                                            }}
                                            className="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors w-full text-right"
                                        >
                                            <Users size={16} /> <span>تبديل الأبناء</span>
                                        </button>
                                    )}

                                    <Link href={route('admin.settings')} className="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                        <Settings size={16} /> <span>الإعدادات</span>
                                    </Link>
                                    <hr className="my-1 border-slate-100 dark:border-slate-800" />
                                    <Link href={route('logout')} method="post" as="button" className="flex items-center gap-3 px-4 py-2.5 text-sm text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors w-full">
                                        <LogOut size={16} /> <span>تسجيل الخروج</span>
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </header>

                {/* Mobile Search Overlay */}
                {mobileSearchOpen && (
                    <div className="search-overlay md:hidden z-[100] fixed inset-0 bg-slate-50 dark:bg-[#0B1120] flex flex-col animate-in fade-in zoom-in duration-200">
                        <div className="flex items-center gap-3 p-4 bg-white dark:bg-[#121820] border-b border-slate-100 dark:border-slate-800 shadow-sm">
                            <div className="flex-1 relative flex items-center group">
                                <Search size={18} className="absolute right-4 text-slate-400 group-focus-within:text-primary-500 transition-colors" />
                                <input
                                    type="text"
                                    placeholder="ابحث في جميع الإدارات..."
                                    className="w-full bg-slate-100/80 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-800 rounded-2xl pr-11 pl-4 py-3.5 text-sm focus:ring-2 focus:ring-primary-500/20 focus:border-primary-400 outline-none font-bold text-slate-800 dark:text-slate-100 transition-all shadow-inner"
                                    autoFocus
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                />
                                {searchQuery && (
                                    <button
                                        className="absolute left-4 p-1 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-500 hover:text-slate-800 dark:hover:text-white"
                                        onClick={() => setSearchQuery('')}
                                    >
                                        <X size={12} strokeWidth={3} />
                                    </button>
                                )}
                            </div>
                            <button
                                className="p-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 rounded-2xl hover:bg-rose-50 hover:text-rose-600 hover:border-rose-200 dark:hover:bg-rose-500/10 dark:hover:text-rose-400 dark:hover:border-rose-500/30 transition-all shadow-sm shrink-0 active:scale-95"
                                onClick={() => {
                                    setMobileSearchOpen(false);
                                    setSearchQuery('');
                                }}
                                aria-label="إغلاق البحث"
                            >
                                <span className="text-sm font-bold px-1">إلغاء</span>
                            </button>
                        </div>

                        <div className="flex-1 overflow-y-auto p-4 custom-scrollbar">
                            {isSearching ? (
                                searchResults.length > 0 ? (
                                    <div className="space-y-2">
                                        <div className="px-2 pb-2 text-xs font-bold text-slate-400 dark:text-slate-500 uppercase flex items-center gap-2">
                                            <span>نتائج البحث</span>
                                            <span className="w-5 h-5 rounded-md bg-slate-200 dark:bg-slate-800 flex items-center justify-center text-[10px] text-slate-600 dark:text-slate-400">
                                                {searchResults.length}
                                            </span>
                                        </div>
                                        {searchResults.map((item, idx) => (
                                            <Link
                                                key={idx}
                                                href={item.url}
                                                className="flex items-center gap-3.5 px-4 py-3 bg-white dark:bg-[#121820] border border-slate-100 dark:border-slate-800 rounded-2xl text-sm font-bold text-slate-700 dark:text-slate-200 shadow-sm hover:border-primary-500 transition-all active:scale-[0.98]"
                                                onClick={() => {
                                                    setSelectedDeptId(item.deptId);
                                                    localStorage.setItem('erp_active_dept', item.deptId);
                                                    setMobileSearchOpen(false);
                                                    setSearchQuery('');
                                                }}
                                            >
                                                <div className="w-10 h-10 rounded-xl bg-primary-50 dark:bg-primary-500/10 flex items-center justify-center text-primary-600 dark:text-primary-400 shrink-0">
                                                    <item.icon size={19} />
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <span className="block truncate text-[14.5px]">{item.name}</span>
                                                    <span className="block truncate text-[11px] font-medium text-slate-400 dark:text-slate-500">
                                                        {item.deptName} • {item.groupTitle}
                                                    </span>
                                                </div>
                                                <ChevronDown size={16} className="transform -rotate-90 text-slate-400 shrink-0" />
                                            </Link>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="flex flex-col items-center justify-center h-full text-center pb-20">
                                        <div className="w-20 h-20 bg-white dark:bg-[#121820] shadow-sm border border-slate-100 dark:border-slate-800 rounded-full flex items-center justify-center mb-5">
                                            <Search size={32} className="text-slate-300 dark:text-slate-600" />
                                        </div>
                                        <h3 className="text-lg font-black text-slate-800 dark:text-white mb-2">لم يتم العثور على نتائج</h3>
                                        <p className="text-slate-500 dark:text-slate-400 font-medium">
                                            حاول كلمات أخرى للبحث عن <span className="font-bold text-slate-700 dark:text-slate-300">"{searchQuery}"</span>
                                        </p>
                                    </div>
                                )
                            ) : (
                                <div className="flex flex-col items-center justify-center h-full text-center pb-20 opacity-60">
                                    <div className="w-20 h-20 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mb-5 border border-slate-200 dark:border-slate-700">
                                        <Search size={32} className="text-slate-400 dark:text-slate-500" />
                                    </div>
                                    <h3 className="text-lg font-black text-slate-800 dark:text-white mb-2">بحث سريع الملاحة</h3>
                                    <p className="text-slate-500 dark:text-slate-400 font-medium">ابحث عن أي صفحة في جميع الإدارات...</p>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* Main Content */}
                <main className="flex-1 overflow-y-auto p-3 sm:p-4 md:p-6 lg:p-8 bg-[var(--surface-bg)]">
                    <div className="max-w-7xl mx-auto page-enter">
                        {hasExecManage && chairmanActiveBranch && (
                            <div className="mb-5 px-4 py-3 rounded-2xl bg-gradient-to-l from-emerald-50 via-white to-emerald-50/40 dark:from-emerald-950/30 dark:via-slate-900 dark:to-slate-900 border border-emerald-200/80 dark:border-emerald-800/50 flex flex-wrap items-center justify-between gap-3 shadow-sm">
                                <div className="flex items-center gap-2.5 text-xs sm:text-sm font-bold text-emerald-900 dark:text-emerald-200">
                                    <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse shrink-0" />
                                    <span>
                                        نطاق الإدارة النشط حالياً: <strong className="font-black">{chairmanActiveBranch.name}</strong> (صلاحية التعديل والاعتماد الكاملة)
                                    </span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Link
                                        href={route('executive.branches.show', chairmanActiveBranch.id)}
                                        className="px-3 py-1.5 rounded-xl text-xs font-black bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 transition-colors"
                                    >
                                        ملف الفرع
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => handleChairmanSwitchBranch('all', '/executive/dashboard')}
                                        className="px-3 py-1.5 rounded-xl text-xs font-black bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition-colors"
                                    >
                                        العودة للنظرة الشاملة
                                    </button>
                                </div>
                            </div>
                        )}
                        {children}
                    </div>
                </main>
            </div>

            {/* Bottom Navigation — Mobile Only */}
            <nav className="bottom-nav" aria-label="التنقل السريع">
                <div className="bottom-nav-inner">
                    {filteredBottomNavItems.map((item, idx) => {
                        const isActive = isMenuActive(item.url, item.name, item.key);
                        const isMore = item.action === 'sidebar';

                        if (isMore) {
                            return (
                                <button
                                    key={idx}
                                    className={`bottom-nav-item ${mobileSidebarOpen ? 'active' : ''}`}
                                    onClick={() => setMobileSidebarOpen(true)}
                                    aria-label={item.name}
                                >
                                    <item.icon size={22} className="nav-icon" />
                                    <span>{item.name}</span>
                                </button>
                            );
                        }

                        return (
                            <Link
                                key={idx}
                                href={item.url}
                                className={`bottom-nav-item ${isActive ? 'active' : ''}`}
                            >
                                <item.icon size={22} className="nav-icon" />
                                <span>{item.name}</span>
                            </Link>
                        );
                    })}
                </div>
            </nav>

            {/* Global Toast Notifications */}
            <ToastNotification />

            {/* Child Switch Modal */}
            {childSwitchModal && auth?.user?.role?.name === 'ولي أمر' && auth?.user?.children && (
                <div className="fixed inset-0 z-[200] flex items-center justify-center p-4">
                    <div className="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onClick={() => setChildSwitchModal(false)} />
                    <div className="relative bg-white dark:bg-slate-900 rounded-lg shadow-xl border border-slate-200 dark:border-slate-800 w-full max-w-lg overflow-hidden animate-in zoom-in-95 duration-200">
                        <div className="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/50">
                            <h2 className="text-xl font-black text-slate-800 dark:text-white flex items-center gap-3">
                                <Users className="text-primary-500" size={24} /> تبديل الأبناء
                            </h2>
                            <button
                                onClick={() => setChildSwitchModal(false)}
                                className="p-2 rounded-full hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-500 transition-colors"
                            >
                                <X size={20} strokeWidth={3} />
                            </button>
                        </div>
                        <div className="p-6 max-h-[60vh] overflow-y-auto">
                            <div className="space-y-3">
                                {auth.user.children.length === 0 ? (
                                    <div className="text-center py-8 text-slate-500">لا يوجد أبناء مسجلين بحسابك</div>
                                ) : (
                                    auth.user.children.map((child) => {
                                        const isActive = active_child_id === child.id;
                                        return (
                                            <button
                                                key={child.id}
                                                onClick={() => {
                                                    router.get(window.location.pathname, { child_id: child.id }, { preserveState: false });
                                                    setChildSwitchModal(false);
                                                }}
                                                className={`w-full flex items-center gap-4 p-3.5 rounded-lg border transition-all text-right ${
                                                    isActive
                                                        ? 'border-primary-500 bg-primary-50 dark:bg-primary-500/10 shadow-sm'
                                                        : 'border-slate-100 dark:border-slate-800 hover:border-primary-200 dark:hover:border-primary-500/30 hover:bg-slate-50 dark:hover:bg-slate-800'
                                                }`}
                                            >
                                                <div className={`w-14 h-14 rounded-xl flex items-center justify-center shrink-0 border ${
                                                    isActive ? 'bg-primary-100 border-primary-200 dark:bg-primary-900/50 dark:border-primary-700' : 'bg-slate-100 dark:bg-slate-800 border-transparent text-slate-400'
                                                }`}>
                                                    {child.user?.profile_photo_path ? (
                                                        <img src={`/storage/${child.user.profile_photo_path}`} alt={child.user?.name} className="w-full h-full object-cover rounded-xl" />
                                                    ) : (
                                                        <span className={`text-xl font-bold ${isActive ? 'text-primary-600 dark:text-primary-400' : 'text-slate-400'}`}>
                                                            {child.user?.name ? child.user.name.charAt(0) : 'ط'}
                                                        </span>
                                                    )}
                                                </div>
                                                <div>
                                                    <h3 className={`font-bold text-lg ${isActive ? 'text-primary-700 dark:text-primary-300' : 'text-slate-700 dark:text-slate-200'}`}>
                                                        {child.user?.name || 'طالب غير معروف'}
                                                    </h3>
                                                    <p className={`text-sm mt-0.5 ${isActive ? 'text-primary-600/80 dark:text-primary-400/80' : 'text-slate-500 dark:text-slate-400'}`}>
                                                        {child.current_enrollment?.division?.grade?.name || 'غير مسجل'}
                                                        {child.current_enrollment?.division?.name ? ` - شعبة ${child.current_enrollment.division.name}` : ''}
                                                    </p>
                                                </div>
                                                {isActive && (
                                                    <div className="mr-auto w-6 h-6 rounded-full bg-primary-500 text-white flex items-center justify-center shadow-sm">
                                                        <CheckSquare size={14} />
                                                    </div>
                                                )}
                                            </button>
                                        );
                                    })
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
