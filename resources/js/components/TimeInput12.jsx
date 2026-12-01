// resources/js/components/TimeInput12.jsx
//
// Always-12-hour time picker. A native <input type="time"> follows the
// device's clock setting (many phones/PCs show 24-hour), so this uses
// Hour · Minute · AM/PM selects instead.
//
// value / onChange use the same "HH:mm" (24h) string as <input type="time">,
// so the server and existing form code don't change. "" = no time picked.
import React from "react";

const HOURS = Array.from({ length: 12 }, (_, i) => i + 1); // 1..12
const MINUTES = Array.from({ length: 12 }, (_, i) => String(i * 5).padStart(2, "0")); // 00..55

const parse = (value) => {
    const m = /^(\d{1,2}):(\d{2})/.exec(String(value || ""));
    if (!m) return { hour: "", minute: "", period: "" };
    const h24 = Number(m[1]);
    return {
        hour: String(h24 % 12 || 12),
        minute: m[2],
        period: h24 >= 12 ? "PM" : "AM",
    };
};

const toValue = ({ hour, minute, period }) => {
    if (!hour) return "";
    let h = Number(hour) % 12;
    if ((period || "AM") === "PM") h += 12;
    return `${String(h).padStart(2, "0")}:${minute || "00"}`;
};

export default function TimeInput12({ value, onChange, className = "", ariaLabel = "Time", invalid = false }) {
    const parts = parse(value);
    // Keep an off-grid minute (e.g. "07") selectable if it came from the server
    const minutes = parts.minute && !MINUTES.includes(parts.minute)
        ? [...MINUTES, parts.minute].sort()
        : MINUTES;

    const update = (patch) => {
        const next = { ...parts, ...patch };
        if (next.hour && !next.minute) next.minute = "00";
        if (next.hour && !next.period) next.period = "AM";
        onChange(toValue(next));
    };

    const box = `border ${invalid ? "border-rose-400" : "border-slate-200"} rounded-lg px-2 py-2.5 text-[13px] bg-white outline-none focus:border-blue-400 cursor-pointer`;

    return (
        <div className={`flex items-center gap-1.5 ${className}`} role="group" aria-label={ariaLabel}>
            <select
                aria-label={`${ariaLabel} hour`}
                value={parts.hour}
                onChange={(e) => update({ hour: e.target.value })}
                className={`${box} flex-1 min-w-0`}
            >
                <option value="">--</option>
                {HOURS.map((h) => <option key={h} value={String(h)}>{h}</option>)}
            </select>
            <span className="text-slate-400 font-semibold" aria-hidden="true">:</span>
            <select
                aria-label={`${ariaLabel} minute`}
                value={parts.minute}
                onChange={(e) => update({ minute: e.target.value })}
                className={`${box} flex-1 min-w-0`}
            >
                <option value="">--</option>
                {minutes.map((m) => <option key={m} value={m}>{m}</option>)}
            </select>
            <select
                aria-label={`${ariaLabel} AM or PM`}
                value={parts.period}
                onChange={(e) => update({ period: e.target.value })}
                className={`${box} flex-1 min-w-0`}
            >
                <option value="">--</option>
                <option value="AM">AM</option>
                <option value="PM">PM</option>
            </select>
        </div>
    );
}
