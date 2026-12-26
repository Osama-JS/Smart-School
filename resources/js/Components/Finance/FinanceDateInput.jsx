import React from 'react';
import FlatpickrInput from '@/Components/FlatpickrInput';

/**
 * Drop-in custom Arabic Flatpickr date picker replacement for native <input type="date">.
 * Emits a synthetic { target: { value, name } } event so existing onChange handlers work seamlessly.
 */
export default function FinanceDateInput({
    value,
    onChange,
    name,
    id,
    min,
    max,
    disabled = false,
    required = false,
    placeholder = 'اختر التاريخ...',
    className = '',
    options = {},
    type = 'date',
    ...rest
}) {
    const mergedOptions = {
        ...options,
        ...(min ? { minDate: min } : {}),
        ...(max ? { maxDate: max } : {}),
    };

    const handleDateChange = (formattedDate) => {
        if (!onChange) return;
        onChange({ target: { value: formattedDate || '', name: name || '' } });
    };

    return (
        <FlatpickrInput
            id={id}
            name={name}
            type={type}
            value={value || ''}
            onChange={handleDateChange}
            placeholder={placeholder}
            disabled={disabled}
            required={required}
            options={mergedOptions}
            className={`!py-2 !min-h-[38px] !rounded-md ${className}`}
            {...rest}
        />
    );
}
