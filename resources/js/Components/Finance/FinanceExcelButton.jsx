import React, { useState } from 'react';
import { FileSpreadsheet, Loader2 } from 'lucide-react';
import toast from 'react-hot-toast';
import { exportFinanceExcelFromCsv } from '@/Utils/financeExcel';

export default function FinanceExcelButton({
    reportKey,
    csvUrl,
    branchId = null,
    label = 'Excel (.xlsx)',
    filename = null,
    title = null,
    subtitle = null,
    accent = null,
    filters = [],
    className = '',
    size = 'sm',
    disabled = false,
}) {
    const [loading, setLoading] = useState(false);

    const handleClick = async () => {
        if (loading || disabled || !csvUrl) return;
        setLoading(true);
        const toastId = toast.loading('جاري تجهيز ملف Excel...');
        try {
            const name = await exportFinanceExcelFromCsv({
                reportKey,
                csvUrl,
                branchId,
                filename,
                title,
                subtitle,
                accent,
                filters,
            });
            toast.success(`تم تصدير ${name}`, { id: toastId });
        } catch (err) {
            console.error('Finance Excel export failed:', err);
            toast.error('تعذر تصدير ملف Excel. يرجى المحاولة مرة أخرى.', { id: toastId });
        } finally {
            setLoading(false);
        }
    };

    const sizeClasses = size === 'xs'
        ? 'px-2.5 py-1 text-[11px] gap-1'
        : 'px-3 py-1.5 text-xs gap-1.5';

    const iconSize = size === 'xs' ? 13 : 14;

    return (
        <button
            type="button"
            onClick={handleClick}
            disabled={loading || disabled || !csvUrl}
            className={`inline-flex items-center justify-center rounded-md border border-emerald-700/30 bg-emerald-50/80 text-emerald-900 hover:bg-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/60 dark:hover:bg-emerald-900/40 font-bold transition-colors disabled:opacity-50 disabled:cursor-not-allowed ${sizeClasses} ${className}`}
        >
            {loading ? <Loader2 size={iconSize} className="animate-spin" /> : <FileSpreadsheet size={iconSize} />}
            <span>{loading ? 'جاري التصدير...' : label}</span>
        </button>
    );
}
