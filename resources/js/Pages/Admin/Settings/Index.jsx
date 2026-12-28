import React, { useState } from 'react';
import axios from 'axios';
import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Check, Save, Settings as SettingsIcon, Building, Clock, ShieldCheck, Upload, Calendar, Lock, Link, Mail, MessageSquare, MessageCircle, Key, Server, Hash, User, Users, Network, RefreshCw, Smartphone, Copy, Send, Globe } from 'lucide-react';

export default function SettingsIndex({ settings }) {
    const { flash, logo_url, errors } = usePage().props;
    const [form, setForm] = useState({
        school_name: settings.school_name || '',
        academic_year: settings.academic_year || '',
        google_play_url: settings.google_play_url || '',
        app_store_url: settings.app_store_url || '',
        session_timeout: settings.session_timeout || 120,
        max_login_attempts: settings.max_login_attempts || 5,
        max_accounts_per_device: settings.max_accounts_per_device || 5,
        maintenance_mode: settings.maintenance_mode || false,
        mail_host: settings.mail_host || '',
        mail_port: settings.mail_port || '',
        mail_username: settings.mail_username || '',
        mail_password: settings.mail_password || '',
        mail_encryption: settings.mail_encryption || 'tls',
        mail_from_address: settings.mail_from_address || '',
        sms_driver: settings.sms_driver || 'log',
        sms_default_country_code: settings.sms_default_country_code || '967',
        sms_daily_limit: settings.sms_daily_limit ?? 200,
        sms_throttle_seconds: settings.sms_throttle_seconds ?? 4,
        sms_android_gateway_url: settings.sms_android_gateway_url || '',
        sms_android_gateway_username: settings.sms_android_gateway_username || '',
        sms_android_gateway_password: '',
        sms_traccar_url: settings.sms_traccar_url || '',
        sms_traccar_token: '',
        sms_gateway_url: settings.sms_gateway_url || '',
        sms_api_key: '',
        sms_sender_id: settings.sms_sender_id || 'Alqiam',
        whatsapp_driver: settings.whatsapp_driver || 'log',
        whatsapp_default_country_code: settings.whatsapp_default_country_code || '967',
        whatsapp_meta_phone_number_id: settings.whatsapp_meta_phone_number_id || '',
        whatsapp_meta_access_token: '',
        whatsapp_meta_api_version: settings.whatsapp_meta_api_version || 'v21.0',
        whatsapp_meta_default_template: settings.whatsapp_meta_default_template || 'school_notification',
        whatsapp_meta_default_lang: settings.whatsapp_meta_default_lang || 'ar',
        whatsapp_meta_verify_token: settings.whatsapp_meta_verify_token || '',
        whatsapp_meta_app_secret: '',
        whatsapp_ultramsg_instance_id: settings.whatsapp_ultramsg_instance_id || '',
        whatsapp_ultramsg_token: '',
        local_server_url: settings.local_server_url || '',
        local_server_api_key: settings.local_server_api_key || '',
        local_server_sync_enabled: settings.local_server_sync_enabled || false,
        logo: null,
    });
    const [logoPreview, setLogoPreview] = useState(logo_url || '');
    const [saving, setSaving] = useState(false);
    const [testingConnection, setTestingConnection] = useState(false);
    const [testResult, setTestResult] = useState(null); // { success: true/false, message: '' }
    const [waTestPhone, setWaTestPhone] = useState('');
    const [waTestTemplate, setWaTestTemplate] = useState('hello_world');
    const [waTestLang, setWaTestLang] = useState('en_US');
    const [testingWa, setTestingWa] = useState(false);
    const [waTestResult, setWaTestResult] = useState(null);
    const [copiedWebhook, setCopiedWebhook] = useState(false);
    const [smsTestPhone, setSmsTestPhone] = useState('');
    const [smsTestMessage, setSmsTestMessage] = useState('رسالة SMS تجريبية من نظام مدارس القيم.');
    const [smsDailyUsage, setSmsDailyUsage] = useState(settings.sms_daily_usage ?? 0);
    const [testingSms, setTestingSms] = useState(false);
    const [smsTestResult, setSmsTestResult] = useState(null);
    const [activeTab, setActiveTab] = useState('general'); // 'general' | 'security'

    const calcSmsStats = (text) => {
        const value = String(text || '');
        const length = Array.from(value).length;
        const isUnicode = /[^\x20-\x7E\r\n]/.test(value);
        const maxSingle = isUnicode ? 70 : 160;
        const maxMulti = isUnicode ? 67 : 153;
        const segments = length === 0 ? 0 : (length <= maxSingle ? 1 : Math.ceil(length / maxMulti));
        return { length, segments, encoding: isUnicode ? 'عربي / Unicode' : 'إنجليزي / GSM-7', maxSingle };
    };

    const smsTestStats = calcSmsStats(smsTestMessage);

    const testSms = async () => {
        if (!smsTestPhone.trim()) {
            setSmsTestResult({ success: false, message: 'الرجاء إدخال رقم هاتف للاختبار أولاً.' });
            return;
        }

        setTestingSms(true);
        setSmsTestResult(null);

        try {
            const response = await axios.post(route('admin.settings.test-sms'), {
                phone: smsTestPhone.trim(),
                message: smsTestMessage.trim(),
            });
            if (typeof response.data.daily_usage === 'number') {
                setSmsDailyUsage(response.data.daily_usage);
            }
            setSmsTestResult({
                success: true,
                message: `${response.data.message} — ${response.data.segments} جزء (${response.data.encoding})`,
            });
        } catch (error) {
            if (typeof error.response?.data?.daily_usage === 'number') {
                setSmsDailyUsage(error.response.data.daily_usage);
            }
            setSmsTestResult({
                success: false,
                message: error.response?.data?.message || 'حدث خطأ أثناء محاولة إرسال رسالة SMS التجريبية.',
            });
        } finally {
            setTestingSms(false);
        }
    };

    const testWhatsApp = async () => {
        if (!waTestPhone.trim()) {
            setWaTestResult({ success: false, message: 'الرجاء إدخال رقم هاتف للاختبار أولاً.' });
            return;
        }

        setTestingWa(true);
        setWaTestResult(null);

        try {
            const response = await axios.post(route('admin.settings.test-whatsapp'), {
                phone: waTestPhone.trim(),
                mode: form.whatsapp_driver === 'meta' ? 'template' : 'text',
                template: waTestTemplate.trim() || 'hello_world',
                language: waTestLang.trim() || 'en_US',
            });
            setWaTestResult({
                success: true,
                message: response.data.message + (response.data.message_id ? ` (${response.data.message_id})` : ''),
            });
        } catch (error) {
            setWaTestResult({
                success: false,
                message: error.response?.data?.message || 'حدث خطأ أثناء محاولة إرسال رسالة الاختبار.',
            });
        } finally {
            setTestingWa(false);
        }
    };

    const copyWebhookUrl = async () => {
        const url = settings.whatsapp_webhook_url || '';
        if (!url) return;
        try {
            await navigator.clipboard.writeText(url);
            setCopiedWebhook(true);
            setTimeout(() => setCopiedWebhook(false), 2000);
        } catch {
            setCopiedWebhook(false);
        }
    };

    const testLocalServer = async () => {
        if (!form.local_server_url) {
            setTestResult({ success: false, message: 'الرجاء إدخال رابط الخادم أولاً.' });
            return;
        }

        setTestingConnection(true);
        setTestResult(null);

        try {
            const response = await axios.post(route('admin.settings.test-local-server'), {
                url: form.local_server_url,
                api_key: form.local_server_api_key,
            });
            setTestResult({ success: true, message: response.data.message });
        } catch (error) {
            setTestResult({
                success: false,
                message: error.response?.data?.message || 'حدث خطأ أثناء محاولة الاتصال بالخادم.'
            });
        } finally {
            setTestingConnection(false);
        }
    };

    const handleChange = (e) => {
        setForm({ ...form, [e.target.name]: e.target.value });
    };

    const toggleMaintenanceMode = () => {
        setForm({ ...form, maintenance_mode: !form.maintenance_mode });
    };

    const handleFileChange = (e) => {
        const file = e.target.files[0];
        if (file) {
            setForm({ ...form, logo: file });
            const reader = new FileReader();
            reader.onloadend = () => {
                setLogoPreview(reader.result);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setSaving(true);
        router.post(route('admin.settings.update'), form, {
            onFinish: () => setSaving(false),
        });
    };

    return (
        <AdminLayout activeMenu="إعدادات النظام">
            <Head title="إعدادات النظام | النظام الإداري" />

            {flash?.success && (
                <div className="mb-6 flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-700 dark:bg-emerald-500/10 dark:border-emerald-500/20 dark:text-emerald-400 px-5 py-4 rounded-2xl text-sm font-bold shadow-sm">
                    <Check size={18} className="text-emerald-500 dark:text-emerald-400 shrink-0" />
                    <span>{flash.success}</span>
                </div>
            )}

            {/* Header Section with Brand Colors and Geometric Accent */}
            <div className="erp-page-header">
                {/* Brand Line Accent */}
                <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700" />
                
                <div className="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div>
                        <h1 className="text-2xl md:text-3xl font-black text-dark-900 dark:text-white tracking-tight">إعدادات النظام</h1>
                        <p className="text-primary-700/80 dark:text-primary-300/80 mt-2 text-sm font-semibold">التحكم في الإعدادات العامة والمتغيرات الأساسية للمدرسة</p>
                    </div>
                </div>
            </div>

            <div className="max-w-5xl">
                <form onSubmit={handleSubmit} className="flex flex-col md:flex-row gap-8 items-start">
                    {/* Sidebar Tabs Menu */}
                    <div className="w-full md:w-64 shrink-0 flex flex-row md:flex-col gap-1.5 bg-slate-50/50 dark:bg-slate-900/30 p-2 rounded-2xl border border-slate-200/50 dark:border-slate-800/80">
                        <button
                            type="button"
                            onClick={() => setActiveTab('general')}
                            className={`flex items-center gap-3 w-full px-4 py-3 rounded-xl text-sm font-bold transition-all duration-300 relative ${
                                activeTab === 'general'
                                    ? 'bg-white dark:bg-[#121820] text-primary-600 dark:text-primary-400 shadow-sm border border-slate-200/40 dark:border-slate-800'
                                    : 'text-slate-550 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-250 hover:bg-slate-100/50 dark:hover:bg-slate-900/20'
                            }`}
                        >
                            <Building size={16} className={activeTab === 'general' ? 'text-primary-500' : 'text-slate-400'} />
                            <span>المعلومات الأساسية</span>
                            {activeTab === 'general' && (
                                <div className="absolute right-0 top-1/4 bottom-1/4 w-1 bg-primary-500 rounded-l-md" />
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('security')}
                            className={`flex items-center gap-3 w-full px-4 py-3 rounded-xl text-sm font-bold transition-all duration-300 relative ${
                                activeTab === 'security'
                                    ? 'bg-white dark:bg-[#121820] text-primary-600 dark:text-primary-400 shadow-sm border border-slate-200/40 dark:border-slate-800'
                                    : 'text-slate-550 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-250 hover:bg-slate-100/50 dark:hover:bg-slate-900/20'
                            }`}
                        >
                            <ShieldCheck size={16} className={activeTab === 'security' ? 'text-primary-500' : 'text-slate-400'} />
                            <span>الأمان والوصول</span>
                            {activeTab === 'security' && (
                                <div className="absolute right-0 top-1/4 bottom-1/4 w-1 bg-primary-500 rounded-l-md" />
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('integrations')}
                            className={`flex items-center gap-3 w-full px-4 py-3 rounded-xl text-sm font-bold transition-all duration-300 relative ${
                                activeTab === 'integrations'
                                    ? 'bg-white dark:bg-[#121820] text-primary-600 dark:text-primary-400 shadow-sm border border-slate-200/40 dark:border-slate-800'
                                    : 'text-slate-550 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-250 hover:bg-slate-100/50 dark:hover:bg-slate-900/20'
                            }`}
                        >
                            <Link size={16} className={activeTab === 'integrations' ? 'text-primary-500' : 'text-slate-400'} />
                            <span>بوابات الربط (API)</span>
                            {activeTab === 'integrations' && (
                                <div className="absolute right-0 top-1/4 bottom-1/4 w-1 bg-primary-500 rounded-l-md" />
                            )}
                        </button>
                    </div>

                    {/* Active Form Panel Card */}
                    <div className="flex-1 w-full bg-white dark:bg-[#121820] rounded-3xl border border-slate-100 dark:border-primary-500/10 shadow-sm dark:shadow-none overflow-hidden relative min-h-[420px] flex flex-col justify-between">
                        {/* Dot Matrix Decorative Background */}
                        <div className="absolute top-0 left-0 w-32 h-32 opacity-[0.03] dark:opacity-[0.05] pointer-events-none overflow-hidden rounded-tr-3xl">
                            <div className="w-full h-full bg-[radial-gradient(#5b8a2d_1.5px,transparent_1.5px)] [background-size:12px_12px]" />
                        </div>

                        <div className="p-6 md:p-8 space-y-8 flex-1">
                            {/* Tab 1: General Info */}
                            <div className={activeTab === 'general' ? 'block space-y-6' : 'hidden'}>
                                <div>
                                    <h3 className="text-lg font-bold text-dark-900 dark:text-white mb-2 flex items-center gap-3">
                                        <div className="p-2 bg-primary-50 dark:bg-primary-500/10 rounded-xl text-primary-500 dark:text-primary-400 shrink-0">
                                            <Building size={20} />
                                        </div>
                                        <span>المعلومات الأساسية وشعار المدرسة</span>
                                    </h3>
                                    <p className="text-slate-400 dark:text-slate-500 text-xs font-semibold mr-13">تعديل الاسم العام واللوجو الرسمي والنظام الدراسي للمنشأة التعليمية.</p>
                                </div>

                                <div className="flex flex-col lg:flex-row gap-8 items-start pt-4">
                                    {/* School Logo Upload */}
                                    <div className="flex flex-col items-center gap-3 shrink-0 w-full lg:w-auto">
                                        <span className="text-sm font-bold text-slate-700 dark:text-slate-200">شعار المدرسة</span>
                                        <div className="relative group cursor-pointer w-32 h-32 rounded-3xl border-2 border-dashed border-slate-200 dark:border-slate-800 hover:border-primary-400 dark:hover:border-primary-500/50 bg-slate-50/40 dark:bg-slate-900/20 hover:bg-slate-50/80 dark:hover:bg-slate-900/40 flex flex-col items-center justify-center overflow-hidden transition-all duration-300 shadow-sm">
                                            {logoPreview ? (
                                                <div className="relative w-full h-full p-2 flex items-center justify-center bg-white dark:bg-slate-900 rounded-2xl">
                                                    <img src={logoPreview} alt="شعار المدرسة" className="max-w-full max-h-full object-contain" />
                                                    <div className="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 flex flex-col items-center justify-center transition-opacity duration-300 gap-1 rounded-2xl">
                                                        <Upload size={20} className="text-white animate-bounce" />
                                                        <span className="text-[10px] text-white font-bold">تغيير الصورة</span>
                                                    </div>
                                                </div>
                                            ) : (
                                                <div className="flex flex-col items-center gap-2 p-3 text-center">
                                                    <Upload size={24} className="text-slate-400 dark:text-slate-500 group-hover:text-primary-500 dark:group-hover:text-primary-400 transition-colors" />
                                                    <span className="text-[11px] text-slate-400 dark:text-slate-500 font-bold">اختر صورة</span>
                                                </div>
                                            )}
                                            <input 
                                                type="file" 
                                                name="logo" 
                                                accept="image/*" 
                                                onChange={handleFileChange}
                                                className="absolute inset-0 opacity-0 cursor-pointer"
                                            />
                                        </div>
                                        <span className="text-[11px] text-slate-400 dark:text-slate-500 text-center max-w-[150px] font-semibold leading-relaxed">يفضل صورة PNG أو JPG بحجم أقل من 2 ميجابايت</span>
                                    </div>

                                    {/* Form Fields */}
                                    <div className="flex-1 w-full grid grid-cols-1 sm:grid-cols-2 gap-6">
                                        <div className="group/input flex flex-col">
                                            <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">اسم المدرسة <span className="text-accent-500">*</span></label>
                                            <div className="relative flex items-center">
                                                <Building size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                                <input type="text" name="school_name" required
                                                    className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100"
                                                    value={form.school_name} onChange={handleChange} />
                                            </div>
                                        </div>
                                        <div className="group/input flex flex-col">
                                            <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">العام الدراسي الحالي <span className="text-accent-500">*</span></label>
                                            <div className="relative flex items-center">
                                                <Calendar size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                                <input type="text" name="academic_year" required
                                                    className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100"
                                                    value={form.academic_year} onChange={handleChange} />
                                            </div>
                                        </div>

                                        <div className="sm:col-span-2 pt-4 border-t border-slate-100 dark:border-slate-800/80">
                                            <h4 className="text-sm font-black text-dark-900 dark:text-white flex items-center gap-2 mb-4">
                                                <Smartphone size={17} className="text-primary-500" />
                                                <span>روابط تطبيق الجوال</span>
                                            </h4>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                                <div className="group/input flex flex-col">
                                                    <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">رابط التطبيق في جوجل بلاي (Google Play)</label>
                                                    <div className="relative flex items-center">
                                                        <Link size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                                        <input type="url" name="google_play_url" placeholder="https://play.google.com/store/apps/details?id=..."
                                                            className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                            value={form.google_play_url} onChange={handleChange} />
                                                    </div>
                                                    {errors?.google_play_url && <span className="text-xs font-bold text-rose-500 mt-1">{errors.google_play_url}</span>}
                                                </div>
                                                <div className="group/input flex flex-col">
                                                    <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">رابط التطبيق في أبل ستور (App Store)</label>
                                                    <div className="relative flex items-center">
                                                        <Link size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                                        <input type="url" name="app_store_url" placeholder="https://apps.apple.com/app/..."
                                                            className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                            value={form.app_store_url} onChange={handleChange} />
                                                    </div>
                                                    {errors?.app_store_url && <span className="text-xs font-bold text-rose-500 mt-1">{errors.app_store_url}</span>}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* Tab 2: Security & Session Settings */}
                            <div className={activeTab === 'security' ? 'block space-y-6' : 'hidden'}>
                                <div>
                                    <h3 className="text-lg font-bold text-dark-900 dark:text-white mb-2 flex items-center gap-3">
                                        <div className="p-2 bg-primary-50 dark:bg-primary-500/10 rounded-xl text-primary-500 dark:text-primary-400 shrink-0">
                                            <ShieldCheck size={20} />
                                        </div>
                                        <span>الأمان وجلسات الاتصال</span>
                                    </h3>
                                    <p className="text-slate-400 dark:text-slate-500 text-xs font-semibold mr-13">تحديد معايير الجلسات وحماية حسابات المستخدمين من محاولات الاختراق.</p>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4">
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">مهلة انتهاء الجلسة (بالدقائق) <span className="text-accent-500">*</span></label>
                                        <div className="relative flex items-center">
                                            <Clock size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                            <input type="number" name="session_timeout" required min="10" max="1440"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100"
                                                value={form.session_timeout} onChange={handleChange} />
                                        </div>
                                        <span className="text-[10px] text-slate-400 dark:text-slate-500 font-semibold mt-1.5 mr-1">الحد الأدنى 10 دقائق والحد الأقصى يوم كامل (1440).</span>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">أقصى محاولات تسجيل دخول <span className="text-accent-500">*</span></label>
                                        <div className="relative flex items-center">
                                            <Lock size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                            <input type="number" name="max_login_attempts" required min="3" max="20"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3.5 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 dark:focus:border-primary-500 transition-all font-semibold text-slate-750 dark:text-slate-100"
                                                value={form.max_login_attempts} onChange={handleChange} />
                                        </div>
                                        <span className="text-[10px] text-slate-400 dark:text-slate-500 font-semibold mt-1.5 mr-1">عدد المحاولات الخاطئة المتاحة قبل قفل الحساب مؤقتاً.</span>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">أقصى عدد حسابات في الهاتف الواحد <span className="text-accent-500">*</span></label>
                                        <div className="relative flex items-center">
                                            <Users size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 dark:group-focus-within/input:text-primary-400 pointer-events-none transition-all duration-300" />
                                            <input type="number" name="max_accounts_per_device" required min="1" max="20"
                                                className="erp-input pr-11 pl-4 text-sm font-semibold"
                                                value={form.max_accounts_per_device} onChange={handleChange} />
                                        </div>
                                        <span className="text-[10px] text-slate-400 dark:text-slate-500 font-semibold mt-1.5 mr-1">الحد الأقصى للحسابات المحفوظة في تطبيق الجوال على نفس الجهاز (الافتراضي: 5).</span>
                                    </div>
                                </div>

                                {/* Maintenance Mode Toggle */}
                                <div className="group flex flex-col pt-4 border-t border-slate-100 dark:border-slate-800/80">
                                    <div className="flex items-center justify-between gap-4">
                                        <div>
                                            <label className="block text-sm font-bold text-red-600 dark:text-red-400 mb-1">وضع الصيانة (Maintenance Mode)</label>
                                            <span className="text-[11px] text-slate-400 dark:text-slate-500 font-semibold block max-w-lg">
                                                عند تفعيل وضع الصيانة، سيتم منع دخول جميع المستخدمين وعرض صفحة "النظام تحت الصيانة". لا يشمل هذا الإغلاق مدراء النظام لتتمكن من تحديث النظام بأمان.
                                            </span>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={toggleMaintenanceMode}
                                            className={`relative inline-flex h-7 w-14 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-300 ease-in-out focus:outline-none ${form.maintenance_mode ? 'bg-red-500' : 'bg-slate-300 dark:bg-slate-700'}`}
                                            role="switch"
                                            aria-checked={form.maintenance_mode}
                                        >
                                            <span
                                                aria-hidden="true"
                                                className={`pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow-sm ring-0 transition duration-300 ease-in-out ${form.maintenance_mode ? '-translate-x-7' : 'translate-x-0'}`}
                                            />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {/* Tab 3: Integrations Settings */}
                            <div className={activeTab === 'integrations' ? 'block space-y-8' : 'hidden'}>
                                <div>
                                    <h3 className="text-lg font-bold text-dark-900 dark:text-white mb-2 flex items-center gap-3">
                                        <div className="p-2 bg-primary-50 dark:bg-primary-500/10 rounded-xl text-primary-500 dark:text-primary-400 shrink-0">
                                            <Mail size={20} />
                                        </div>
                                        <span>إعدادات البريد الإلكتروني (SMTP)</span>
                                    </h3>
                                    <p className="text-slate-400 dark:text-slate-500 text-xs font-semibold mr-13">تكوين خادم إرسال البريد الإلكتروني الخاص بالمدرسة لإرسال الإشعارات.</p>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">خادم SMTP (Host)</label>
                                        <div className="relative flex items-center">
                                            <Server size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="text" name="mail_host" placeholder="smtp.mailtrap.io"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_host} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">المنفذ (Port)</label>
                                        <div className="relative flex items-center">
                                            <Hash size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="text" name="mail_port" placeholder="2525"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_port} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">اسم المستخدم (Username)</label>
                                        <div className="relative flex items-center">
                                            <User size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="text" name="mail_username"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_username} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">كلمة المرور (Password)</label>
                                        <div className="relative flex items-center">
                                            <Key size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="password" name="mail_password"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_password} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">التشفير (Encryption)</label>
                                        <div className="relative flex items-center">
                                            <Lock size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="text" name="mail_encryption" placeholder="tls / ssl"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_encryption} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">عنوان الإرسال (From Address)</label>
                                        <div className="relative flex items-center">
                                            <Mail size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="email" name="mail_from_address" placeholder="noreply@school.com"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.mail_from_address} onChange={handleChange} />
                                        </div>
                                    </div>
                                </div>

                                <div className="border-t border-slate-200 dark:border-slate-700/80 pt-8">
                                    <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                                        <h3 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2.5">
                                            <span className="p-2 bg-sky-50 dark:bg-sky-500/10 border border-sky-200/70 dark:border-sky-500/20 rounded-md text-sky-600 dark:text-sky-400 shrink-0">
                                                <MessageSquare size={18} />
                                            </span>
                                            <span>بوابة الرسائل النصية (SMS Gateway)</span>
                                        </h3>
                                        <span className="text-[11px] font-bold tabular-nums px-2 py-1 rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                            استهلاك اليوم: {smsDailyUsage} / {Number(form.sms_daily_limit) === 0 ? '∞' : form.sms_daily_limit} رسالة
                                        </span>
                                    </div>
                                    <p className="text-slate-500 dark:text-slate-400 text-xs font-medium">
                                        يدعم هاتف أندرويد + شريحة محلية (capcom6 أو Traccar) بتكلفة برمجية صفر، أو أي مزوّد SMS HTTP محلي. الأسرار تُحفظ مشفّرة.
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-5 pt-2">
                                    <div className="flex flex-col md:col-span-2">
                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">المزوّد المفعّل (SMS Driver)</label>
                                        <select
                                            name="sms_driver"
                                            value={form.sms_driver}
                                            onChange={handleChange}
                                            className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100"
                                        >
                                            <option value="log">وضع التطوير الآمن (Log فقط — بدون إرسال فعلي)</option>
                                            <option value="android_gateway">هاتف أندرويد — SMS Gateway (capcom6) — موصى به</option>
                                            <option value="traccar">هاتف أندرويد — Traccar SMS Gateway</option>
                                            <option value="generic_http">مزوّد SMS محلي عبر HTTP API</option>
                                        </select>
                                    </div>

                                    <div className="flex flex-col">
                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">السقف اليومي للرسائل (حماية الشريحة)</label>
                                        <input
                                            type="number"
                                            min="0"
                                            max="50000"
                                            name="sms_daily_limit"
                                            className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                            value={form.sms_daily_limit}
                                            onChange={handleChange}
                                        />
                                        <span className="text-[11px] text-slate-500 mt-1">0 = بدون حد. يوصى بـ 150–250 للشريحة المحلية العادية.</span>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="flex flex-col">
                                            <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">فاصل الإرسال (ثانية)</label>
                                            <input
                                                type="number"
                                                min="0"
                                                max="60"
                                                name="sms_throttle_seconds"
                                                className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                value={form.sms_throttle_seconds}
                                                onChange={handleChange}
                                            />
                                        </div>
                                        <div className="flex flex-col">
                                            <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">كود الدولة</label>
                                            <input
                                                type="text"
                                                name="sms_default_country_code"
                                                placeholder="967"
                                                className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                value={form.sms_default_country_code}
                                                onChange={handleChange}
                                            />
                                        </div>
                                    </div>

                                    {form.sms_driver === 'log' && (
                                        <div className="md:col-span-2 rounded-md border border-amber-200 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 px-4 py-3 text-xs font-medium text-amber-800 dark:text-amber-300">
                                            الوضع الحالي يسجّل رسائل SMS في ملف الـ Log فقط دون إرسال فعلي عبر الهاتف أو استهلاك رصيد الشريحة.
                                        </div>
                                    )}

                                    {form.sms_driver === 'android_gateway' && (
                                        <>
                                            <div className="flex flex-col md:col-span-2">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">رابط بوابة الأندرويد (Local أو Cloud URL)</label>
                                                <input
                                                    type="url"
                                                    name="sms_android_gateway_url"
                                                    placeholder="http://192.168.1.50:8080 أو https://api.sms-gate.app/3rdparty/v1"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_android_gateway_url}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">اسم المستخدم (Username)</label>
                                                <input
                                                    type="text"
                                                    name="sms_android_gateway_username"
                                                    placeholder="sms"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_android_gateway_username}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">كلمة المرور (Password)</label>
                                                    {settings.has_sms_android_password && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="sms_android_gateway_password"
                                                    placeholder={settings.has_sms_android_password ? 'اتركه فارغاً للإبقاء على كلمة المرور المحفوظة' : '••••••••'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_android_gateway_password}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                        </>
                                    )}

                                    {form.sms_driver === 'traccar' && (
                                        <>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">رابط Traccar SMS Gateway</label>
                                                <input
                                                    type="url"
                                                    name="sms_traccar_url"
                                                    placeholder="http://192.168.1.50:8082"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_traccar_url}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">رمز التحقق (Token)</label>
                                                    {settings.has_sms_traccar_token && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="sms_traccar_token"
                                                    placeholder={settings.has_sms_traccar_token ? 'اتركه فارغاً للإبقاء على التوكن المحفوظ' : 'Token'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_traccar_token}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                        </>
                                    )}

                                    {form.sms_driver === 'generic_http' && (
                                        <>
                                            <div className="flex flex-col md:col-span-2">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">رابط البوابة (Gateway URL)</label>
                                                <input
                                                    type="url"
                                                    name="sms_gateway_url"
                                                    placeholder="https://api.sms-provider.com/send"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_gateway_url}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">مفتاح الربط (API Key)</label>
                                                    {settings.has_sms_api_key && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="sms_api_key"
                                                    placeholder={settings.has_sms_api_key ? 'اتركه فارغاً للإبقاء على المفتاح المحفوظ' : '••••••••••••••••'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_api_key}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">اسم المرسل (Sender ID)</label>
                                                <input
                                                    type="text"
                                                    name="sms_sender_id"
                                                    placeholder="Alqiam"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.sms_sender_id}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                        </>
                                    )}

                                    <div className="md:col-span-2 rounded-lg border border-slate-200 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-900/40 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                            <div className="text-xs font-bold text-slate-800 dark:text-slate-200">اختبار إرسال SMS</div>
                                            <span className="text-[11px] font-medium tabular-nums text-slate-500 dark:text-slate-400">
                                                {smsTestStats.length} حرف · {smsTestStats.segments} جزء ({smsTestStats.encoding})
                                            </span>
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                            <input
                                                type="text"
                                                value={smsTestPhone}
                                                onChange={(e) => setSmsTestPhone(e.target.value)}
                                                placeholder="77XXXXXXX"
                                                className="sm:col-span-1 border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2 text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left outline-none focus:border-primary-500"
                                            />
                                            <input
                                                type="text"
                                                value={smsTestMessage}
                                                onChange={(e) => setSmsTestMessage(e.target.value)}
                                                placeholder="نص رسالة الاختبار..."
                                                className="sm:col-span-2 border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 outline-none focus:border-primary-500"
                                            />
                                            <button
                                                type="button"
                                                onClick={testSms}
                                                disabled={testingSms || !smsTestPhone.trim()}
                                                className="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-md border border-sky-600 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                                            >
                                                <Send size={13} />
                                                <span>{testingSms ? 'جاري الإرسال...' : 'إرسال تجريبي'}</span>
                                            </button>
                                        </div>
                                        {smsTestResult && (
                                            <div className={`mt-3 text-xs font-semibold px-3 py-2 rounded border ${smsTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-500/10 dark:border-emerald-500/20 dark:text-emerald-400' : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-500/10 dark:border-red-500/20 dark:text-red-400'}`}>
                                                {smsTestResult.message}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="border-t border-slate-200 dark:border-slate-700/80 pt-8">
                                    <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                                        <h3 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2.5">
                                            <span className="p-2 bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-500/20 rounded-md text-emerald-600 dark:text-emerald-400 shrink-0">
                                                <MessageCircle size={18} />
                                            </span>
                                            <span>بوابة الواتساب (WhatsApp Cloud API)</span>
                                        </h3>
                                        <span className="text-[11px] font-bold px-2 py-1 rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                                            {form.whatsapp_driver === 'meta'
                                                ? 'المزوّد الرسمي (Meta)'
                                                : form.whatsapp_driver === 'ultramsg'
                                                    ? 'UltraMsg'
                                                    : 'وضع التجربة (Log)'}
                                        </span>
                                    </div>
                                    <p className="text-slate-500 dark:text-slate-400 text-xs font-medium">
                                        تُحفظ المفاتيح السرية مشفّرة في قاعدة البيانات وتتفوّق على قيم <code className="dir-ltr">.env</code> عند ضبطها هنا.
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-5 pt-2">
                                    <div className="flex flex-col">
                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">المزوّد المفعّل (Driver)</label>
                                        <select
                                            name="whatsapp_driver"
                                            value={form.whatsapp_driver}
                                            onChange={handleChange}
                                            className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100"
                                        >
                                            <option value="log">وضع التطوير الآمن (Log فقط — بدون إرسال فعلي)</option>
                                            <option value="meta">Meta WhatsApp Cloud API الرسمي (موصى به)</option>
                                            <option value="ultramsg">UltraMsg (للتوافق الخلفي)</option>
                                        </select>
                                    </div>
                                    <div className="flex flex-col">
                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">كود الدولة الافتراضي</label>
                                        <div className="relative flex items-center">
                                            <Globe size={16} className="absolute right-3 text-slate-400 pointer-events-none" />
                                            <input
                                                type="text"
                                                name="whatsapp_default_country_code"
                                                placeholder="967"
                                                className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md pr-9 pl-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                value={form.whatsapp_default_country_code}
                                                onChange={handleChange}
                                            />
                                        </div>
                                    </div>

                                    {form.whatsapp_driver === 'log' && (
                                        <div className="md:col-span-2 rounded-md border border-amber-200 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 px-4 py-3 text-xs font-medium text-amber-800 dark:text-amber-300">
                                            الوضع الحالي يسجّل جميع رسائل الواتساب في ملف الـ Log فقط ولا يرسل أي رسائل فعلية ولا يخصم أي رصيد.
                                        </div>
                                    )}

                                    {form.whatsapp_driver === 'meta' && (
                                        <>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">معرّف رقم الهاتف (Phone Number ID)</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_meta_phone_number_id"
                                                    placeholder="123456789012345"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_phone_number_id}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">إصدار واجهة Meta (API Version)</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_meta_api_version"
                                                    placeholder="v21.0"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_api_version}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col md:col-span-2">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">رمز الوصول الدائم (Permanent Access Token)</label>
                                                    {settings.has_whatsapp_meta_access_token && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="whatsapp_meta_access_token"
                                                    placeholder={settings.has_whatsapp_meta_access_token ? 'اتركه فارغاً للإبقاء على التوكن المحفوظ' : 'EAAG...'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_access_token}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">القالب الافتراضي المعتمد (Default Template)</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_meta_default_template"
                                                    placeholder="school_notification"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_default_template}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">لغة القالب الافتراضية</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_meta_default_lang"
                                                    placeholder="ar"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_default_lang}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">رمز التحقق من Webhook (Verify Token)</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_meta_verify_token"
                                                    placeholder="رمز عشوائي تكتبه في لوحة Meta"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_verify_token}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">مفتاح التطبيق السري (App Secret)</label>
                                                    {settings.has_whatsapp_meta_app_secret && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="whatsapp_meta_app_secret"
                                                    placeholder={settings.has_whatsapp_meta_app_secret ? 'اتركه فارغاً للإبقاء على المفتاح المحفوظ' : 'App Secret من Meta'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_meta_app_secret}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="md:col-span-2 rounded-md border border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-900/50 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                                <div className="min-w-0">
                                                    <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-0.5">رابط Webhook لإلصاقه في لوحة Meta</div>
                                                    <div className="text-xs font-mono text-slate-800 dark:text-slate-200 truncate dir-ltr text-left">
                                                        {settings.whatsapp_webhook_url}
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={copyWebhookUrl}
                                                    className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors shrink-0 cursor-pointer"
                                                >
                                                    {copiedWebhook ? <Check size={14} className="text-emerald-600" /> : <Copy size={14} />}
                                                    <span>{copiedWebhook ? 'تم النسخ' : 'نسخ الرابط'}</span>
                                                </button>
                                            </div>
                                        </>
                                    )}

                                    {form.whatsapp_driver === 'ultramsg' && (
                                        <>
                                            <div className="flex flex-col">
                                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">معرّف الجلسة (Instance ID)</label>
                                                <input
                                                    type="text"
                                                    name="whatsapp_ultramsg_instance_id"
                                                    placeholder="instance12345"
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_ultramsg_instance_id}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                            <div className="flex flex-col">
                                                <div className="flex items-center justify-between mb-1.5">
                                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">مفتاح الربط (Token)</label>
                                                    {settings.has_whatsapp_ultramsg_token && (
                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                            محفوظ ومُشفّر
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="password"
                                                    name="whatsapp_ultramsg_token"
                                                    placeholder={settings.has_whatsapp_ultramsg_token ? 'اتركه فارغاً للإبقاء على التوكن المحفوظ' : 'Token'}
                                                    className="w-full border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2.5 text-sm outline-none focus:border-primary-500 transition-colors font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left"
                                                    value={form.whatsapp_ultramsg_token}
                                                    onChange={handleChange}
                                                />
                                            </div>
                                        </>
                                    )}

                                    <div className="md:col-span-2 rounded-lg border border-slate-200 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-900/40 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                            <div className="text-xs font-bold text-slate-800 dark:text-slate-200">اختبار إرسال واتساب</div>
                                            <span className="text-[11px] text-slate-500 dark:text-slate-400">احفظ الإعدادات أولاً قبل الضغط على الاختبار</span>
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                            <input
                                                type="text"
                                                value={waTestPhone}
                                                onChange={(e) => setWaTestPhone(e.target.value)}
                                                placeholder="77XXXXXXX"
                                                className="sm:col-span-1 border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2 text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-100 dir-ltr text-left outline-none focus:border-primary-500"
                                            />
                                            {form.whatsapp_driver === 'meta' ? (
                                                <>
                                                    <input
                                                        type="text"
                                                        value={waTestTemplate}
                                                        onChange={(e) => setWaTestTemplate(e.target.value)}
                                                        placeholder="hello_world"
                                                        className="sm:col-span-1 border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2 text-xs font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left outline-none focus:border-primary-500"
                                                    />
                                                    <input
                                                        type="text"
                                                        value={waTestLang}
                                                        onChange={(e) => setWaTestLang(e.target.value)}
                                                        placeholder="en_US"
                                                        className="sm:col-span-1 border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 rounded-md px-3 py-2 text-xs font-semibold text-slate-800 dark:text-slate-100 dir-ltr text-left outline-none focus:border-primary-500"
                                                    />
                                                </>
                                            ) : (
                                                <div className="sm:col-span-2 flex items-center text-[11px] text-slate-500 dark:text-slate-400 px-2">
                                                    سيتم إرسال رسالة نصية تجريبية عبر ({form.whatsapp_driver}).
                                                </div>
                                            )}
                                            <button
                                                type="button"
                                                onClick={testWhatsApp}
                                                disabled={testingWa || !waTestPhone.trim()}
                                                className="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-md border border-emerald-600 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                                            >
                                                <Send size={13} />
                                                <span>{testingWa ? 'جاري الإرسال...' : 'إرسال تجريبي'}</span>
                                            </button>
                                        </div>
                                        {waTestResult && (
                                            <div className={`mt-3 text-xs font-semibold px-3 py-2 rounded border ${waTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-500/10 dark:border-emerald-500/20 dark:text-emerald-400' : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-500/10 dark:border-red-500/20 dark:text-red-400'}`}>
                                                {waTestResult.message}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="border-t border-slate-100 dark:border-slate-800/80 pt-8">
                                    <h3 className="text-lg font-bold text-dark-900 dark:text-white mb-2 flex items-center gap-3">
                                        <div className="p-2 bg-primary-50 dark:bg-primary-500/10 rounded-xl text-primary-500 dark:text-primary-400 shrink-0">
                                            <Network size={20} />
                                        </div>
                                        <span>إعدادات الربط مع الخادم المحلي (Local Server)</span>
                                    </h3>
                                    <p className="text-slate-400 dark:text-slate-500 text-xs font-semibold mr-13">إعدادات المزامنة مع الخادم الخاص بالمدرسة لتبادل بيانات الحضور والانصراف والأنظمة الأخرى.</p>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                                    <div className="group/input flex flex-col md:col-span-2">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">رابط الخادم (Server URL)</label>
                                        <div className="relative flex items-center">
                                            <Server size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="url" name="local_server_url" placeholder="http://192.168.1.100:8080/api"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.local_server_url} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col">
                                        <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-2">مفتاح الربط (API Token)</label>
                                        <div className="relative flex items-center">
                                            <Key size={18} className="absolute right-4 text-slate-400 dark:text-slate-500 group-focus-within/input:text-primary-500 pointer-events-none transition-all duration-300" />
                                            <input type="password" name="local_server_api_key" placeholder="••••••••••••••••"
                                                className="w-full border border-slate-200 dark:border-slate-800 bg-transparent rounded-2xl pr-11 pl-4 py-3 text-sm outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-400 transition-all font-semibold text-slate-750 dark:text-slate-100 dir-ltr text-left"
                                                value={form.local_server_api_key} onChange={handleChange} />
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col justify-center border border-slate-200 dark:border-slate-800 rounded-2xl px-5 py-3">
                                        <div className="flex items-center justify-between gap-4">
                                            <div>
                                                <label className="block text-sm font-bold text-dark-900 dark:text-slate-200 mb-1 flex items-center gap-2">
                                                    <RefreshCw size={14} className={form.local_server_sync_enabled ? 'text-primary-500 animate-spin-slow' : 'text-slate-400'} />
                                                    تفعيل المزامنة التلقائية
                                                </label>
                                                <span className="text-[10px] text-slate-400 dark:text-slate-500 font-semibold block">
                                                    إرسال واستقبال البيانات مع الخادم المحلي دورياً
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setForm({ ...form, local_server_sync_enabled: !form.local_server_sync_enabled })}
                                                className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-300 ease-in-out focus:outline-none ${form.local_server_sync_enabled ? 'bg-primary-500' : 'bg-slate-300 dark:bg-slate-700'}`}
                                                role="switch"
                                                aria-checked={form.local_server_sync_enabled}
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    className={`pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm ring-0 transition duration-300 ease-in-out ${form.local_server_sync_enabled ? '-translate-x-5' : 'translate-x-0'}`}
                                                />
                                            </button>
                                        </div>
                                    </div>
                                    <div className="group/input flex flex-col justify-center border border-slate-200 dark:border-slate-800 rounded-2xl px-5 py-3">
                                        <div className="flex flex-col gap-2">
                                            <button 
                                                type="button" 
                                                onClick={testLocalServer}
                                                disabled={testingConnection || !form.local_server_url}
                                                className="flex items-center justify-center gap-2 w-full py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl font-bold text-xs transition-colors disabled:opacity-50"
                                            >
                                                {testingConnection ? (
                                                    <>
                                                        <div className="w-3.5 h-3.5 border-2 border-slate-500 border-t-transparent rounded-full animate-spin" />
                                                        <span>جاري الفحص...</span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <Network size={14} />
                                                        <span>فحص الاتصال</span>
                                                    </>
                                                )}
                                            </button>
                                            {testResult && (
                                                <div className={`text-[11px] font-bold p-2 rounded-lg text-center ${testResult.success ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400' : 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400'}`}>
                                                    {testResult.message}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Card Footer Submit Action */}
                        <div className="px-6 py-5 bg-slate-50 dark:bg-slate-900/30 border-t border-slate-100 dark:border-slate-850 flex justify-end shrink-0">
                            <button type="submit" disabled={saving}
                                className="flex items-center gap-2 px-6 py-3 text-sm font-bold text-white bg-gradient-to-r from-primary-500 to-primary-600 hover:from-primary-600 hover:to-primary-700 rounded-2xl shadow-md shadow-primary-500/15 transition-all disabled:opacity-60 active:scale-95 hover:scale-[1.02] cursor-pointer">
                                {saving ? (
                                    <>
                                        <div className="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin" />
                                        <span>جاري الحفظ...</span>
                                    </>
                                ) : (
                                    <>
                                        <Save size={16} />
                                        <span>حفظ الإعدادات</span>
                                    </>
                                )}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
