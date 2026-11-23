// resources/js/pages/Dashboard/components/Dropdown.jsx
// One dropdown for the whole dashboard (hero search + room filters), so it
// looks the same in every browser instead of the native <select> popup.
//   ≥640px  → menu anchored under the trigger (flips up when there's no room)
//   <640px  → bottom sheet with large touch targets
// Keyboard: ↑/↓, Home/End, Enter/Space, Esc, Tab, and type-to-jump.
import React, { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { cx } from "./ui";

const MOBILE = "(max-width: 639px)";
const MENU_MAX_H = 288;

function useIsMobile() {
    const get = () => typeof window !== "undefined" && window.matchMedia(MOBILE).matches;
    const [mobile, setMobile] = useState(get);
    useEffect(() => {
        const mq = window.matchMedia(MOBILE);
        const on = () => setMobile(mq.matches);
        mq.addEventListener("change", on);
        return () => mq.removeEventListener("change", on);
    }, []);
    return mobile;
}

/**
 * @param variant "hero"  — label above value, no border (sits inside the search bar)
 *                "field" — label above a bordered box (filter toolbar / filter sheet)
 */
export default function Dropdown({ label, value, options, onChange, variant = "field", className = "", id }) {
    const autoId = useId();
    const baseId = id || `dd-${autoId.replace(/:/g, "")}`;
    const triggerRef = useRef(null);
    const listRef = useRef(null);
    const typeahead = useRef({ text: "", t: 0 });
    const mobile = useIsMobile();

    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const [pos, setPos] = useState(null);

    const selectedIndex = Math.max(0, options.findIndex((o) => String(o.value) === String(value ?? "")));
    const selected = options[selectedIndex];

    const openMenu = (index = selectedIndex) => {
        setActive(index);
        setOpen(true);
    };
    const close = useCallback((refocus = true) => {
        setOpen(false);
        if (refocus) triggerRef.current?.focus();
    }, []);
    const choose = (i) => {
        const o = options[i];
        if (!o) return;
        if (String(o.value) !== String(value ?? "")) onChange(o.value);
        close();
    };

    // Anchor the desktop menu to the trigger; re-measure on scroll / resize
    useLayoutEffect(() => {
        if (!open || mobile) return;
        const place = () => {
            const r = triggerRef.current?.getBoundingClientRect();
            if (!r) return;
            const width = Math.max(r.width, 200);
            const left = Math.min(Math.max(8, r.left), window.innerWidth - width - 8);
            const below = window.innerHeight - r.bottom;
            const up = below < MENU_MAX_H + 16 && r.top > below;
            setPos(up ? { left, width, bottom: window.innerHeight - r.top + 6 } : { left, width, top: r.bottom + 6 });
        };
        place();
        window.addEventListener("resize", place);
        window.addEventListener("scroll", place, true);
        return () => {
            window.removeEventListener("resize", place);
            window.removeEventListener("scroll", place, true);
        };
    }, [open, mobile]);

    // Click outside closes; the bottom sheet also locks page scroll
    useEffect(() => {
        if (!open) return;
        const onDown = (e) => {
            if (triggerRef.current?.contains(e.target) || listRef.current?.contains(e.target)) return;
            close(false);
        };
        document.addEventListener("pointerdown", onDown);
        const prevOverflow = document.body.style.overflow;
        if (mobile) document.body.style.overflow = "hidden";
        return () => {
            document.removeEventListener("pointerdown", onDown);
            if (mobile) document.body.style.overflow = prevOverflow;
        };
    }, [open, mobile, close]);

    // Keep the highlighted option visible and focused for screen readers
    useEffect(() => {
        if (!open) return;
        listRef.current?.focus({ preventScroll: true });
        listRef.current?.querySelector(`[data-index="${active}"]`)?.scrollIntoView({ block: "nearest" });
    }, [open, active]);

    const onKey = (e) => {
        const last = options.length - 1;
        switch (e.key) {
            case "ArrowDown":
                e.preventDefault();
                open ? setActive((i) => Math.min(last, i + 1)) : openMenu();
                break;
            case "ArrowUp":
                e.preventDefault();
                open ? setActive((i) => Math.max(0, i - 1)) : openMenu();
                break;
            case "Home":
                if (open) { e.preventDefault(); setActive(0); }
                break;
            case "End":
                if (open) { e.preventDefault(); setActive(last); }
                break;
            case "Enter":
            case " ":
                e.preventDefault();
                open ? choose(active) : openMenu();
                break;
            case "Escape":
                if (open) { e.preventDefault(); e.stopPropagation(); close(); }
                break;
            case "Tab":
                if (open) close(false);
                break;
            default:
                if (e.key.length === 1 && /\S/.test(e.key)) {
                    const now = Date.now();
                    const ta = typeahead.current;
                    ta.text = (now - ta.t < 600 ? ta.text : "") + e.key.toLowerCase();
                    ta.t = now;
                    const hit = options.findIndex((o) => o.label.toLowerCase().startsWith(ta.text));
                    if (hit >= 0) open ? setActive(hit) : openMenu(hit);
                }
        }
    };

    const listId = `${baseId}-list`;
    const optionId = (i) => `${baseId}-opt-${i}`;

    const trigger = (
        <button ref={triggerRef} id={baseId} type="button"
            aria-haspopup="listbox" aria-expanded={open} aria-controls={open ? listId : undefined}
            aria-label={`${label}: ${selected?.label ?? ""}`}
            onClick={() => (open ? close() : openMenu())} onKeyDown={onKey}
            className={cx(
                "group w-full min-w-0 flex items-center gap-2 text-left transition-colors focus:outline-none",
                variant === "hero"
                    ? "h-full px-4 py-2 rounded-xl hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-[#E8710A]"
                    : cx("h-11 md:h-10 px-3 rounded-lg border bg-white focus-visible:ring-2 focus-visible:ring-[#E8710A]",
                        open ? "border-[#E8710A]" : "border-slate-200 hover:border-slate-300"),
            )}>
            <span className="flex-1 min-w-0">
                {variant === "hero" && (
                    <span className="block text-[10.5px] font-semibold uppercase tracking-wide text-slate-500">{label}</span>
                )}
                <span className={cx("block truncate text-slate-900", variant === "hero" ? "text-[14px] font-bold" : "text-[13px] font-medium")}>
                    {selected?.label}
                </span>
            </span>
            <i className={cx("fa-solid fa-chevron-down text-[11px] text-slate-400 transition-transform duration-200 shrink-0", open && "rotate-180 text-[#E8710A]")}
                aria-hidden="true" />
        </button>
    );

    const items = options.map((o, i) => {
        const isSel = i === selectedIndex;
        const isActive = i === active;
        return (
            <li key={String(o.value)} id={optionId(i)} data-index={i} role="option" aria-selected={isSel}
                onPointerEnter={() => setActive(i)}
                onClick={() => choose(i)}
                className={cx(
                    "flex items-center gap-3 rounded-lg cursor-pointer select-none transition-colors",
                    mobile ? "min-h-12 px-4 text-[15px]" : "min-h-10 px-3 text-[13.5px]",
                    isActive ? "bg-orange-50 text-slate-900" : "text-slate-700",
                    isSel && "font-semibold text-slate-900",
                )}>
                <span className="flex-1 min-w-0 truncate">{o.label}</span>
                <i className={cx("fa-solid fa-check text-[12px] text-[#E8710A] shrink-0", !isSel && "invisible")} aria-hidden="true" />
            </li>
        );
    });

    const listProps = {
        ref: listRef,
        id: listId,
        role: "listbox",
        tabIndex: -1,
        "aria-labelledby": baseId,
        "aria-activedescendant": optionId(active),
        onKeyDown: onKey,
    };

    const menu = open && createPortal(
        mobile ? (
            <div className="fixed inset-0 z-[1400]">
                <div className="absolute inset-0 bg-[#0F1A33]/50 backdrop-blur-[2px] rb-fade-in" onClick={() => close()} />
                <div className="rb-sheet absolute bottom-0 inset-x-0 bg-white rounded-t-2xl shadow-2xl pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    <div className="flex justify-center pt-2.5" aria-hidden="true"><span className="w-10 h-1 rounded-full bg-slate-200" /></div>
                    <div className="flex items-center justify-between px-5 pt-2 pb-1">
                        <p className="text-[15px] font-bold text-slate-900">{label}</p>
                        <button type="button" onClick={() => close()} aria-label="Close"
                            className="w-10 h-10 -mr-2 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100">
                            <i className="fa-solid fa-xmark text-[16px]" aria-hidden="true" />
                        </button>
                    </div>
                    <ul {...listProps} className="px-3 pb-2 max-h-[60dvh] overflow-y-auto focus:outline-none">{items}</ul>
                </div>
            </div>
        ) : (
            pos && (
                <ul {...listProps}
                    style={{ position: "fixed", left: pos.left, width: pos.width, top: pos.top, bottom: pos.bottom, maxHeight: MENU_MAX_H }}
                    className="z-[1400] overflow-y-auto p-1.5 bg-white rounded-xl border border-slate-200 shadow-[0_16px_40px_-12px_rgba(15,26,51,0.28)] rb-pop-in focus:outline-none">
                    {items}
                </ul>
            )
        ),
        document.body,
    );

    return (
        <div className={cx("relative min-w-0", className)}>
            {variant === "field" && (
                <span className="block mb-1 text-[11.5px] font-semibold text-slate-600" onClick={() => triggerRef.current?.focus()}>{label}</span>
            )}
            {trigger}
            {menu}
        </div>
    );
}
