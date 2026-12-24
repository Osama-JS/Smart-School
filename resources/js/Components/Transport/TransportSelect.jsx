import React, { forwardRef } from 'react';
import Select from 'react-select';

/**
 * Searchable RTL Select2-style dropdown for the Transport module.
 * Built on react-select and strictly follows Smart-School AGENTS.md design tokens.
 */
const TransportSelect = forwardRef(
    (
        {
            options = [],
            value,
            onChange,
            placeholder = 'اختر...',
            isClearable = false,
            isSearchable = true,
            isDisabled = false,
            isMulti = false,
            required = false,
            className = '',
            noOptionsMessage = () => 'لا توجد نتائج مطابقة',
            ...props
        },
        ref
    ) => {
        const formatValue = () => {
            if (isMulti) {
                if (!Array.isArray(value)) return [];
                return value.map((v) => {
                    if (v && typeof v === 'object') return v;
                    return options.find((opt) => String(opt.value) === String(v)) || { value: v, label: String(v) };
                });
            }

            if (value === null || value === undefined || value === '') {
                return options.find((opt) => opt.value === '') || null;
            }

            if (typeof value === 'object') return value;
            return options.find((opt) => String(opt.value) === String(value)) || null;
        };

        const handleChange = (selected) => {
            if (!onChange) return;
            if (isMulti) {
                onChange(selected ? selected.map((item) => item.value) : []);
            } else {
                onChange(selected ? selected.value : '');
            }
        };

        const classNames = {
            control: (state) =>
                `flex items-center min-h-[34px] px-2 py-0.5 text-sm rounded-md border transition-colors cursor-pointer bg-white dark:bg-slate-800 ${
                    state.isDisabled
                        ? 'opacity-60 cursor-not-allowed border-slate-200 dark:border-slate-700'
                        : state.isFocused
                            ? 'border-primary-500 ring-1 ring-primary-500/30'
                            : 'border-slate-300 dark:border-slate-700 hover:border-slate-400 dark:hover:border-slate-600'
                }`,
            valueContainer: () => 'flex flex-wrap items-center gap-1 px-1 py-0.5 text-slate-900 dark:text-slate-100',
            singleValue: () => 'text-slate-900 dark:text-slate-100 text-sm truncate',
            placeholder: () => 'text-slate-400 dark:text-slate-500 text-sm truncate',
            input: () => 'text-slate-900 dark:text-slate-100 text-sm outline-none m-0 p-0',
            indicatorsContainer: () => 'flex items-center gap-0.5 shrink-0',
            indicatorSeparator: () => 'w-px h-4 bg-slate-200 dark:bg-slate-700 mx-1',
            dropdownIndicator: () => 'p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200',
            clearIndicator: () => 'p-1 text-slate-400 hover:text-rose-600',
            menu: () =>
                'mt-1 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden shadow-sm',
            menuList: () => 'p-1 max-h-60 overflow-y-auto',
            option: (state) =>
                `px-2.5 py-1.5 rounded text-sm cursor-pointer transition-colors ${
                    state.isDisabled
                        ? 'opacity-45 cursor-not-allowed text-slate-400'
                        : state.isSelected
                            ? 'bg-primary-600 text-white font-semibold'
                            : state.isFocused
                                ? 'bg-slate-100 dark:bg-slate-800 text-slate-900 dark:text-white'
                                : 'text-slate-700 dark:text-slate-300'
                }`,
            noOptionsMessage: () => 'py-2.5 px-3 text-xs text-slate-400 text-center',
            multiValue: () => 'flex items-center bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-slate-100 rounded text-xs',
            multiValueLabel: () => 'px-1.5 py-0.5',
            multiValueRemove: () => 'px-1 hover:bg-rose-100 hover:text-rose-700 rounded-l cursor-pointer',
        };

        return (
            <div className={`relative ${className}`}>
                <Select
                    ref={ref}
                    options={options}
                    value={formatValue()}
                    onChange={handleChange}
                    placeholder={placeholder}
                    isClearable={isClearable}
                    isSearchable={isSearchable}
                    isDisabled={isDisabled}
                    isMulti={isMulti}
                    isRtl={true}
                    unstyled={true}
                    classNames={classNames}
                    noOptionsMessage={noOptionsMessage}
                    isOptionDisabled={(option) => Boolean(option.isDisabled)}
                    menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                    menuPosition="fixed"
                    styles={{
                        menuPortal: (base) => ({ ...base, zIndex: 9999 }),
                    }}
                    {...props}
                />
                {required && (
                    <input
                        tabIndex={-1}
                        autoComplete="off"
                        style={{ opacity: 0, height: 0, width: '100%', position: 'absolute', bottom: 0, right: 0, pointerEvents: 'none' }}
                        value={isMulti ? (Array.isArray(value) && value.length > 0 ? 'ok' : '') : (value ?? '')}
                        onChange={() => {}}
                        required
                    />
                )}
            </div>
        );
    }
);

TransportSelect.displayName = 'TransportSelect';

export default TransportSelect;
