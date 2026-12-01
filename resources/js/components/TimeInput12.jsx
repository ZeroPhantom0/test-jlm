// resources/js/components/TimeInput12.jsx
//
// Check-in / check-out time field: the browser's normal time picker
// (<input type="time">), so phones show their native wheel/clock UI.
//
// value / onChange use the "HH:mm" (24h) string, so the server and existing
// form code don't change. "" = no time picked.
import React from "react";

export default function TimeInput12({ value, onChange, className = "", ariaLabel = "Time", invalid = false }) {
    return (
        <input
            type="time"
            aria-label={ariaLabel}
            aria-invalid={invalid || undefined}
            value={value || ""}
            onChange={(e) => onChange(e.target.value)}
            className={`w-full border ${invalid ? "border-rose-400" : "border-slate-200"} rounded-lg px-3.5 py-2.5 text-[13px] bg-white outline-none focus:border-blue-400 ${className}`}
        />
    );
}
