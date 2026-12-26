import React, { useMemo } from 'react';
import SelectInput from '@/Components/SelectInput';

/**
 * Drop-in Select2 (react-select) replacement for native <select> elements in Finance pages.
 * Accepts standard <option> children and emits a synthetic { target: { value, name } } event
 * so existing onChange handlers continue to work without modification.
 */
export default function FinanceSelect({
    children,
    options: explicitOptions,
    value,
    onChange,
    name,
    id,
    disabled = false,
    isDisabled,
    required = false,
    placeholder,
    className = '',
    isClearable,
    isSearchable = true,
    ...rest
}) {
    const { parsedOptions, derivedPlaceholder } = useMemo(() => {
        if (explicitOptions) {
            return { parsedOptions: explicitOptions, derivedPlaceholder: placeholder || 'اختر...' };
        }
        const opts = [];
        let emptyLabel = null;

        const visit = (node) => {
            if (!node) return;
            if (Array.isArray(node)) {
                node.forEach(visit);
                return;
            }
            if (React.isValidElement(node)) {
                if (node.type === React.Fragment) {
                    visit(node.props.children);
                    return;
                }
                if (node.type === 'optgroup') {
                    visit(node.props.children);
                    return;
                }
                if (node.type === 'option') {
                    const optVal = node.props.value !== undefined ? node.props.value : '';
                    const optLabel = Array.isArray(node.props.children)
                        ? node.props.children.map((c) => (typeof c === 'string' || typeof c === 'number' ? String(c) : '')).join('').trim()
                        : node.props.children !== undefined && node.props.children !== null
                            ? String(node.props.children)
                            : '';

                    if (String(optVal) === '' && emptyLabel === null) {
                        emptyLabel = optLabel || 'اختر...';
                    }
                    opts.push({
                        value: optVal,
                        label: optLabel || String(optVal),
                        isDisabled: Boolean(node.props.disabled),
                    });
                }
            }
        };

        visit(children);
        return {
            parsedOptions: opts,
            derivedPlaceholder: placeholder || emptyLabel || 'اختر...',
        };
    }, [children, explicitOptions, placeholder]);

    // Check if there is an explicit empty "" option in parsedOptions
    const hasEmptyOption = parsedOptions.some((o) => String(o.value) === '');
    const effectiveClearable = isClearable !== undefined ? isClearable : hasEmptyOption;

    // Strip native select padding/bg/border classes that belong on the inner react-select control
    const containerClass = (className || '')
        .split(/\s+/)
        .filter(
            (c) =>
                c &&
                !/^(p|px|py|pl|pr|pt|pb|bg|dark:bg|border|dark:border|rounded|text-|dark:text-|font-|focus:|ring-|appearance-)/.test(c)
        )
        .join(' ');

    const handleSelectChange = (selectedVal) => {
        if (!onChange) return;
        const val = selectedVal === null || selectedVal === undefined ? '' : selectedVal;
        onChange({ target: { value: val, name: name || '' } });
    };

    const resolvedDisabled = isDisabled !== undefined ? isDisabled : disabled;

    return (
        <div className={`min-w-[140px] ${containerClass}`}>
            <SelectInput
                inputId={id}
                name={name}
                options={parsedOptions}
                value={value === undefined || value === null ? '' : value}
                onChange={handleSelectChange}
                placeholder={derivedPlaceholder}
                isDisabled={resolvedDisabled}
                isClearable={effectiveClearable}
                isSearchable={isSearchable}
                required={required}
                {...rest}
            />
        </div>
    );
}
