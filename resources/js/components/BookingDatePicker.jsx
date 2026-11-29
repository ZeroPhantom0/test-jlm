// resources/js/components/BookingDatePicker.jsx
//
// Date field with a pop-up month calendar that can grey out individual days
// (a native <input type="date"> cannot). Used by the reservation form so
// Solo / Barkada rooms show the dates that are already booked.
//
//   <BookingDatePicker value="2026-12-01" onChange={(ymd) => …}
//       min="2026-11-30" max="2027-11-30" isDisabled={(ymd) => bool}
//       disabledLabel="Booked" />
//
// Dates are "YYYY-MM-DD" strings in local time throughout.
import React, { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";

const WEEKDAYS = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];
const pad = (n) => String(n).padStart(2, "0");
export const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parse = (s) => {
    const [y, m, d] = String(s || "").split("-").map(Number);
    return y && m && d ? new Date(y, m - 1, d) : null;
};
const addDays = (s, n) => {
    const d = parse(s);
    d.setDate(d.getDate() + n);
    return ymd(d);
};
const pretty = (s) =>
    parse(s)?.toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" }) ?? "";

export default function BookingDatePicker({
    value,
    onChange,
    min,
    max,
    isDisabled = () => false,
    disabledLabel = "Unavailable",
    placeholder = "Select date",
    id,
    ariaLabel,
    invalid = false,
}) {
    const [open, setOpen] = useState(false);
    const start = parse(value) || parse(min) || new Date();
    const [view, setView] = useState(new Date(start.getFullYear(), start.getMonth(), 1));
    const [focus, setFocus] = useState(value || min || ymd(new Date()));
    const [pos, setPos] = useState(null);
    const triggerRef = useRef(null);
    const popRef = useRef(null);

    const blocked = useCallback(
        (s) => (min && s < min) || (max && s > max) || isDisabled(s),
        [min, max, isDisabled],
    );

    // Open on the selected month (or the first allowed one)
    useEffect(() => {
        if (!open) return;
        const s = parse(value) || parse(min) || new Date();
        setView(new Date(s.getFullYear(), s.getMonth(), 1));
        setFocus(value || min || ymd(new Date()));
    }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

    // Fixed position under the trigger (the form scrolls inside a modal)
    const place = useCallback(() => {
        const r = triggerRef.current?.getBoundingClientRect();
        if (!r) return;
        const width = 296;
        const height = 352;
        const left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8));
        const below = r.bottom + 6;
        const top = below + height > window.innerHeight && r.top - height - 6 > 8 ? r.top - height - 6 : below;
        setPos({ top, left, width });
    }, []);
    useLayoutEffect(() => {
        if (!open) return;
        place();
        window.addEventListener("resize", place);
        window.addEventListener("scroll", place, true);
        return () => {
            window.removeEventListener("resize", place);
            window.removeEventListener("scroll", place, true);
        };
    }, [open, place]);

    // Outside click / Escape closes
    useEffect(() => {
        if (!open) return;
        const onDown = (e) => {
            if (!popRef.current?.contains(e.target) && !triggerRef.current?.contains(e.target)) setOpen(false);
        };
        document.addEventListener("mousedown", onDown);
        return () => document.removeEventListener("mousedown", onDown);
    }, [open]);

    // Keyboard focus follows `focus`
    useEffect(() => {
        if (open) popRef.current?.querySelector(`[data-day="${focus}"]`)?.focus();
    }, [open, focus, view]);

    const days = useMemo(() => {
        const first = new Date(view.getFullYear(), view.getMonth(), 1);
        const cells = [];
        for (let i = 0; i < first.getDay(); i++) cells.push(null);
        const count = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
        for (let d = 1; d <= count; d++) cells.push(ymd(new Date(view.getFullYear(), view.getMonth(), d)));
        return cells;
    }, [view]);

    const monthLabel = view.toLocaleDateString(undefined, { month: "long", year: "numeric" });
    const prevMonthEnd = ymd(new Date(view.getFullYear(), view.getMonth(), 0));
    const nextMonthStart = ymd(new Date(view.getFullYear(), view.getMonth() + 1, 1));
    const canPrev = !min || prevMonthEnd >= min;
    const canNext = !max || nextMonthStart <= max;
    const today = ymd(new Date());

    const pick = (s) => {
        if (blocked(s)) return;
        onChange(s);
        setOpen(false);
        triggerRef.current?.focus();
    };

    const moveFocus = (s) => {
        setFocus(s);
        const d = parse(s);
        if (d.getMonth() !== view.getMonth() || d.getFullYear() !== view.getFullYear()) {
            setView(new Date(d.getFullYear(), d.getMonth(), 1));
        }
    };

    const onKeyDown = (e) => {
        const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
        if (step) {
            e.preventDefault();
            moveFocus(addDays(focus, step));
        } else if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            pick(focus);
        } else if (e.key === "Escape") {
            e.preventDefault();
            e.stopPropagation(); // keep the surrounding modal open
            setOpen(false);
            triggerRef.current?.focus();
        }
    };

    return (
        <>
            <button
                ref={triggerRef}
                id={id}
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-label={ariaLabel ? `${ariaLabel}${value ? `: ${pretty(value)}` : ""}` : undefined}
                className={`w-full flex items-center justify-between gap-2 border rounded-lg px-3.5 py-2.5 text-[13px] text-left outline-none bg-white transition
                    ${invalid ? "border-rose-400" : open ? "border-blue-400" : "border-slate-200 hover:border-slate-300"}
                    focus-visible:border-blue-400 focus-visible:ring-2 focus-visible:ring-blue-100`}
            >
                <span className={value ? "text-slate-900" : "text-slate-400"}>{value ? pretty(value) : placeholder}</span>
                <i className="fa-regular fa-calendar text-slate-400" aria-hidden="true" />
            </button>

            {open && pos &&
                createPortal(
                    <div
                        ref={popRef}
                        role="dialog"
                        aria-label={ariaLabel || "Choose a date"}
                        onKeyDown={onKeyDown}
                        style={{ position: "fixed", top: pos.top, left: pos.left, width: pos.width }}
                        className="z-[3000] bg-white rounded-2xl border border-slate-200 shadow-2xl p-3 rb-fade-in"
                    >
                        <div className="flex items-center justify-between mb-2">
                            <button type="button" disabled={!canPrev} aria-label="Previous month"
                                onClick={() => setView(new Date(view.getFullYear(), view.getMonth() - 1, 1))}
                                className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent">
                                <i className="fa-solid fa-chevron-left text-[12px]" aria-hidden="true" />
                            </button>
                            <span className="text-[13.5px] font-bold text-slate-900" aria-live="polite">{monthLabel}</span>
                            <button type="button" disabled={!canNext} aria-label="Next month"
                                onClick={() => setView(new Date(view.getFullYear(), view.getMonth() + 1, 1))}
                                className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent">
                                <i className="fa-solid fa-chevron-right text-[12px]" aria-hidden="true" />
                            </button>
                        </div>

                        <div className="grid grid-cols-7 gap-0.5 text-center" role="grid">
                            {WEEKDAYS.map((w) => (
                                <div key={w} className="text-[10.5px] font-bold text-slate-400 py-1" aria-hidden="true">{w}</div>
                            ))}
                            {days.map((s, i) => {
                                if (!s) return <div key={`b${i}`} />;
                                const off = blocked(s);
                                const taken = !off ? false : isDisabled(s) && !(min && s < min) && !(max && s > max);
                                const selected = s === value;
                                return (
                                    <button
                                        key={s}
                                        type="button"
                                        data-day={s}
                                        tabIndex={s === focus ? 0 : -1}
                                        disabled={off}
                                        onClick={() => pick(s)}
                                        title={taken ? disabledLabel : undefined}
                                        aria-label={`${pretty(s)}${taken ? `, ${disabledLabel}` : ""}`}
                                        aria-pressed={selected}
                                        className={`relative h-9 rounded-lg text-[12.5px] font-semibold tabular-nums outline-none transition
                                            focus-visible:ring-2 focus-visible:ring-[#FF8A1F]
                                            ${selected
                                                ? "bg-[#0A1F44] text-white"
                                                : taken
                                                    ? "bg-rose-50 text-rose-300 line-through cursor-not-allowed"
                                                    : off
                                                        ? "text-slate-300 cursor-not-allowed"
                                                        : "text-slate-700 hover:bg-emerald-50 hover:text-emerald-700"}
                                            ${s === today && !selected ? "ring-1 ring-inset ring-slate-300" : ""}`}
                                    >
                                        {Number(s.slice(8))}
                                    </button>
                                );
                            })}
                        </div>

                        <div className="flex items-center gap-4 mt-2.5 pt-2.5 border-t border-slate-100 text-[11px] text-slate-500" aria-hidden="true">
                            <span className="inline-flex items-center gap-1.5"><span className="w-3 h-3 rounded bg-rose-50 border border-rose-200" /> {disabledLabel}</span>
                            <span className="inline-flex items-center gap-1.5"><span className="w-3 h-3 rounded bg-[#0A1F44]" /> Selected</span>
                        </div>
                    </div>,
                    document.body,
                )}
        </>
    );
}
