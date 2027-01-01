import React, { useState, useEffect, useCallback } from 'react';
import { usePage } from '@inertiajs/react';
import { CheckCircle, Info, X, XCircle } from 'lucide-react';

export default function ToastNotification({ message = null, type = 'success', onClose = null } = {}) {
    const pageProps = usePage()?.props || {};
    const { flash, errors } = pageProps;
    const [toasts, setToasts] = useState([]);

    const removeToast = useCallback((id) => {
        setToasts((prev) => prev.filter((toast) => toast.id !== id));
    }, []);

    const addToast = useCallback((toastType, toastMessage) => {
        if (!toastMessage) return;
        const normalized = Array.isArray(toastMessage) ? toastMessage[0] : String(toastMessage);
        if (!normalized.trim()) return;

        const id = `${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
        setToasts((prev) => {
            const filtered = prev.filter((t) => !(t.message === normalized && t.type === toastType));
            return [...filtered, { id, type: toastType, message: normalized }];
        });

        const duration = toastType === 'error' ? 7500 : 5000;
        setTimeout(() => {
            removeToast(id);
        }, duration);
    }, [removeToast]);

    // Controlled mode (when called directly with message prop, e.g. Builder.jsx / Index.jsx)
    useEffect(() => {
        if (!message) return;
        const timer = setTimeout(() => {
            onClose?.();
        }, type === 'error' ? 7500 : 4500);
        return () => clearTimeout(timer);
    }, [message, type, onClose]);

    // Global Inertia flash & validation errors mode (when rendered without message prop in AdminLayout)
    useEffect(() => {
        if (message !== null) return;

        if (flash?.success) {
            addToast('success', flash.success);
        }
        if (flash?.error) {
            addToast('error', flash.error);
        }
        if (flash?.info) {
            addToast('info', flash.info);
        }
        if (errors && Object.keys(errors).length > 0) {
            const firstError = Object.values(errors)[0];
            addToast('error', firstError);
        }
    }, [message, flash, errors, addToast]);

    const itemsToRender = message !== null
        ? (message ? [{ id: 'controlled', type, message: String(message), isControlled: true }] : [])
        : toasts;

    if (itemsToRender.length === 0) return null;

    return (
        <div
            dir="rtl"
            className="fixed top-5 left-1/2 -translate-x-1/2 z-[99999] flex flex-col gap-2.5 items-center pointer-events-none w-full max-w-md px-4"
        >
            {itemsToRender.map((toast) => (
                <div
                    key={toast.id}
                    className={`pointer-events-auto w-full flex items-start gap-2.5 px-4 py-3 rounded-lg shadow-lg border transition-all ${
                        toast.type === 'success'
                            ? 'bg-emerald-50 dark:bg-emerald-950 border-emerald-300 dark:border-emerald-700 text-emerald-900 dark:text-emerald-100'
                            : toast.type === 'error'
                            ? 'bg-red-50 dark:bg-red-950 border-red-300 dark:border-red-700 text-red-900 dark:text-red-100'
                            : 'bg-blue-50 dark:bg-blue-950 border-blue-300 dark:border-blue-700 text-blue-900 dark:text-blue-100'
                    }`}
                    role="alert"
                >
                    <div className="shrink-0 mt-0.5">
                        {toast.type === 'success' && <CheckCircle size={18} className="text-emerald-600 dark:text-emerald-400" />}
                        {toast.type === 'error' && <XCircle size={18} className="text-red-600 dark:text-red-400" />}
                        {toast.type === 'info' && <Info size={18} className="text-blue-600 dark:text-blue-400" />}
                    </div>

                    <div className="flex-1 font-bold text-xs sm:text-sm leading-relaxed whitespace-pre-line">
                        {toast.message}
                    </div>

                    <button
                        type="button"
                        onClick={() => (toast.isControlled ? onClose?.() : removeToast(toast.id))}
                        className="shrink-0 p-1 rounded hover:bg-black/5 dark:hover:bg-white/10 transition-colors"
                        aria-label="إغلاق"
                    >
                        <X size={15} />
                    </button>
                </div>
            ))}
        </div>
    );
}
