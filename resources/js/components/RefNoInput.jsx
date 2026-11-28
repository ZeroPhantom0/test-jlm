// resources/js/components/RefNoInput.jsx
//
// GCash Ref No. field shared by every tenant payment screen. Filled in from
// the receipt scan, but editable: pasting "1234 567-890123" is fine, spaces
// and hyphens are stripped and letters uppercased as you type. Shows an
// inline error when the cleaned value is not 8–30 letters and digits.
import React from "react";
import { REF_INPUT_MAX, normalizeRef, refError } from "../utils/receiptOcr";

/**
 * @param value          the cleaned Ref No.
 * @param onChange(ref)  receives the cleaned value
 * @param onBlur(ref)    e.g. re-check the receipt with the typed Ref No.
 * @param showRequired   show "required" when empty (after a submit attempt)
 * @param describedBy    id of the receipt check panel, for screen readers
 */
export default function RefNoInput({ id, value, onChange, onBlur, showRequired = false, describedBy, className = "" }) {
    const error = refError(value) || (showRequired && !value ? "Please enter the GCash Ref No. from your receipt." : "");
    const errorId = `${id}-error`;

    return (
        <>
            <input
                id={id}
                name="reference_number"
                type="text"
                inputMode="text"
                autoComplete="off"
                autoCapitalize="characters"
                spellCheck={false}
                maxLength={REF_INPUT_MAX}
                value={value}
                onChange={(e) => onChange(normalizeRef(e.target.value))}
                onBlur={() => onBlur?.(value)}
                placeholder="e.g. 1234567890123"
                aria-invalid={!!error}
                aria-describedby={[error ? errorId : null, describedBy].filter(Boolean).join(" ") || undefined}
                className={`w-full rounded-lg px-3 py-2.5 text-[13px] outline-none tabular-nums tracking-wide border bg-white
                    ${error ? "border-rose-400 focus:border-rose-500" : "border-slate-200 focus:border-blue-400"} ${className}`}
            />
            {error && (
                <p id={errorId} className="flex items-center gap-1.5 text-[11.5px] text-rose-600 mt-1" role="alert">
                    <i className="fa-solid fa-circle-exclamation" aria-hidden="true" /> {error}
                </p>
            )}
            {!error && value && (
                <p className="text-[11px] text-slate-500 mt-1 tabular-nums">{value.length} / 30 characters</p>
            )}
        </>
    );
}
