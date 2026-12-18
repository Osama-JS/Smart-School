import React from 'react';
import { usePage } from '@inertiajs/react';
import { ShieldCheck, Layers, BookOpen, UserCheck, AlertTriangle } from 'lucide-react';

export default function ScopeBadge({ scope: propScope = null, showBranchWide = false, className = '' }) {
    const pageScope = usePage().props?.supervisionScope;
    const scope = propScope || pageScope;

    if (!scope || !scope.mode || scope.mode === 'standard') {
        return null;
    }

    if (scope.mode === 'branch_wide' && !showBranchWide) {
        return null;
    }

    if (scope.mode === 'vice_principal_general' && !showBranchWide) {
        return null;
    }

    if (scope.is_unassigned) {
        return (
            <span className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-black bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30 ${className}`}>
                <AlertTriangle size={13} className="shrink-0" />
                <span>{scope.label}</span>
            </span>
        );
    }

    const styles = {
        branch_wide: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        vice_principal_general: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        vice_principal_section: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
        academic_mentor: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30',
        admin_supervisor: 'bg-teal-50 text-teal-700 border-teal-200 dark:bg-teal-500/15 dark:text-teal-300 dark:border-teal-500/30',
    };

    const Icon = scope.mode === 'vice_principal_section'
        ? Layers
        : scope.mode === 'academic_mentor'
            ? BookOpen
            : scope.mode === 'admin_supervisor'
                ? UserCheck
                : ShieldCheck;

    return (
        <span className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-black border ${styles[scope.mode] || styles.branch_wide} ${className}`}>
            <Icon size={13} className="shrink-0" />
            <span>{scope.label}</span>
        </span>
    );
}
