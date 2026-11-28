// resources/js/components/tenant/NotificationBell.jsx
// Tenant notification bell + dropdown (lives in the TenantNavbar).
// Feed: /tenants/notifications/feed, refreshed live over Pusher.
import React, { useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { readShellCache, writeShellCache } from "../../utils/shellCache";

const STORAGE_KEY = "tenant.dismissedNotifications";
const MAX_VISIBLE = 5;

function readDismissed() {
    try {
        return new Set(JSON.parse(sessionStorage.getItem(STORAGE_KEY) || "[]"));
    } catch {
        return new Set();
    }
}

function saveDismissed(set) {
    try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify([...set]));
    } catch {}
}

function timeAgo(dateStr) {
    if (!dateStr) return "";
    const d = new Date(dateStr.replace(" ", "T"));
    const diff = Math.floor((Date.now() - d.getTime()) / 1000);
    if (diff < 60) return "Just now";
    if (diff < 3600) return `${Math.floor(diff / 60)} min ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)} hr ago`;
    if (diff < 604800) return `${Math.floor(diff / 86400)} day(s) ago`;
    return d.toLocaleDateString();
}

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
const isTruthy = (v) => v === true || v === 1 || v === "1" || v === "true";

const postJson = (url, body = {}) =>
    fetch(url, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-TOKEN": csrfToken(),
        },
        credentials: "same-origin",
        body: JSON.stringify(body),
    }).catch(console.error);

export default function NotificationBell({ buttonClassName = "" }) {
    const [open, setOpen] = useState(false);
    // Seeded from the last page so the bell badge doesn't blink on navigation
    const [rawNotifications, setRawNotifications] = useState(() => readShellCache("notifications", []));
    // Dismissed IDs live in sessionStorage so they survive page reloads
    const [dismissed, setDismissed] = useState(() => readDismissed());
    const [loading, setLoading] = useState(false);
    const ref = useRef(null);
    const fetchingRef = useRef(false);
    const refetchAgainRef = useRef(false);

    const visible = rawNotifications.filter((n) => !dismissed.has(n.id)).slice(0, MAX_VISIBLE);
    const unreadCount = visible.filter((n) => isTruthy(n.unread)).length;

    // Close right before the shell is snapshotted on page leave
    useEffect(() => {
        const close = () => flushSync(() => setOpen(false));
        window.addEventListener("shell:before-snapshot", close);
        return () => window.removeEventListener("shell:before-snapshot", close);
    }, []);

    const fetchNotifications = async () => {
        if (fetchingRef.current) {
            // Already loading: run once more afterwards so a newer change isn't missed
            refetchAgainRef.current = true;
            return;
        }
        fetchingRef.current = true;
        try {
            setLoading(true);
            const res = await fetch("/tenants/notifications/feed", {
                headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
                credentials: "same-origin",
            });
            if (!res.ok) throw new Error("Failed to load notifications");
            const data = await res.json();
            setRawNotifications(data.notifications || []);
            writeShellCache("notifications", data.notifications || []);
        } catch (err) {
            console.error(err);
        } finally {
            setLoading(false);
            fetchingRef.current = false;
            if (refetchAgainRef.current) {
                refetchAgainRef.current = false;
                setTimeout(() => fetchNotifications(), 0);
            }
        }
    };

    // Initial load + slow polling fallback when the socket is down
    useEffect(() => {
        fetchNotifications();
        const intervalId = setInterval(() => {
            if (document.visibilityState !== "visible") return;
            if (window.__liveAvailable === true) return;
            fetchNotifications();
        }, 60000);
        const onVisible = () => {
            if (document.visibilityState === "visible") fetchNotifications();
        };
        document.addEventListener("visibilitychange", onVisible);
        return () => {
            clearInterval(intervalId);
            document.removeEventListener("visibilitychange", onVisible);
        };
    }, []);

    // Live updates
    useEffect(() => {
        if (!window.Echo) return;
        const chans = window.LiveTenantChannels;
        if (!chans) return;
        const handler = () => fetchNotifications();
        const tenantId = window.__appConfig?.tenantId;
        const unsubs = [
            // Primary: a bell row was stored for this tenant (fires after insert)
            window.LiveUserNotifications?.(handler),
            chans.reservations(handler),
            chans.billing(handler),
            chans.services(handler),
            chans.announcements(handler),
        ];
        if (tenantId) unsubs.push(chans.messages(tenantId, handler));
        document.addEventListener("echo:connected", handler);
        return () => {
            unsubs.forEach((fn) => fn && fn());
            document.removeEventListener("echo:connected", handler);
        };
    }, []);

    useEffect(() => {
        if (open) fetchNotifications();
    }, [open]);

    useEffect(() => {
        const onDown = (e) => {
            if (ref.current && !ref.current.contains(e.target)) setOpen(false);
        };
        const onKey = (e) => e.key === "Escape" && setOpen(false);
        document.addEventListener("mousedown", onDown);
        document.addEventListener("keydown", onKey);
        return () => {
            document.removeEventListener("mousedown", onDown);
            document.removeEventListener("keydown", onKey);
        };
    }, []);

    // Read state is stored on the server (per user); update optimistically, then persist.
    const setLocallyRead = (ids) =>
        setRawNotifications((list) =>
            list.map((n) => (ids === "all" || ids.includes(n.id) ? { ...n, unread: false } : n)),
        );

    const markAsRead = (id) => {
        setLocallyRead([id]);
        if (String(id).startsWith("n-")) postJson("/tenants/notifications/read", { id });
    };

    const markAllAsRead = () => {
        setLocallyRead("all");
        postJson("/tenants/notifications/read-all");
    };

    // Clear = mark everything read and hide it from the dropdown
    const clearAll = () => {
        markAllAsRead();
        const next = new Set(dismissed);
        visible.forEach((n) => next.add(n.id));
        saveDismissed(next);
        setDismissed(next);
    };

    const handleClick = (n) => {
        markAsRead(n.id);
        setOpen(false);
        if (n.type === "message" && String(n.id).startsWith("msg-")) {
            postJson("/tenants/notifications/message-read", { message_id: String(n.id).replace("msg-", "") });
        }
    };

    return (
        <div className="relative" ref={ref}>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                className={buttonClassName}
                aria-label={unreadCount ? `Notifications, ${unreadCount} unread` : "Notifications"}
                aria-expanded={open}
                title="Notifications"
            >
                <i className="fa-regular fa-bell text-[23px]" aria-hidden="true" />
                {unreadCount > 0 && (
                    <span className="absolute top-1 right-1 min-w-[17px] h-[17px] px-1 flex items-center justify-center bg-rose-500 text-white text-[9.5px] font-bold rounded-full ring-2 ring-[#001d4c] tabular-nums">
                        {unreadCount > 99 ? "99+" : unreadCount}
                    </span>
                )}
            </button>

            {open && (
                <>
                    <div className="fixed inset-0 z-[1999] bg-black/20 md:hidden" onClick={() => setOpen(false)} />

                    <div className="fixed md:absolute left-1/2 md:left-auto -translate-x-1/2 md:translate-x-0 md:right-0 md:mt-3 top-[80px] md:top-full w-[calc(100vw-2rem)] sm:w-[360px] md:w-[380px] max-w-[420px] max-h-[calc(100dvh-96px)] md:max-h-[560px] bg-white text-slate-800 rounded-2xl border border-slate-200 shadow-2xl z-[2000] flex flex-col overflow-hidden">
                        <div className="flex items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 shrink-0">
                            <div className="flex items-center gap-2 min-w-0">
                                <h4 className="text-[14px] font-bold text-slate-900 truncate">Notifications</h4>
                                {unreadCount > 0 && (
                                    <span className="px-2 py-0.5 bg-rose-100 text-rose-600 text-[10px] font-bold rounded-full shrink-0">
                                        {unreadCount} new
                                    </span>
                                )}
                            </div>

                            {visible.length > 0 && (
                                <div className="flex items-center gap-2 shrink-0">
                                    {unreadCount > 0 && (
                                        <button type="button" onClick={markAllAsRead}
                                            className="text-[11px] font-semibold text-slate-500 hover:text-slate-800 whitespace-nowrap">
                                            Mark all read
                                        </button>
                                    )}
                                    <button type="button" onClick={clearAll}
                                        className="text-[11px] font-semibold text-orange-600 hover:text-orange-700 whitespace-nowrap">
                                        Clear
                                    </button>
                                </div>
                            )}
                        </div>

                        <div className="flex-1 min-h-0 overflow-y-auto overscroll-contain">
                            {loading && visible.length === 0 ? (
                                <div className="py-12 text-center text-[12px] text-slate-500">Loading…</div>
                            ) : visible.length === 0 ? (
                                <div className="flex flex-col items-center justify-center py-12 px-4 text-center">
                                    <div className="w-12 h-12 rounded-xl bg-slate-100 flex items-center justify-center text-slate-400 text-lg mb-2">
                                        <i className="fa-solid fa-inbox" />
                                    </div>
                                    <p className="text-[12px] text-slate-500">No notifications</p>
                                </div>
                            ) : (
                                visible.map((n) => (
                                    <a
                                        key={n.id}
                                        href={n.link}
                                        onClick={() => handleClick(n)}
                                        className={`flex items-start gap-3 px-4 py-3 border-b border-slate-50 last:border-b-0 hover:bg-slate-50 transition ${isTruthy(n.unread) ? "bg-orange-50/40" : ""}`}
                                    >
                                        <div className={`w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 ${n.color}`}>
                                            <i className={`${n.icon} text-[13px]`} />
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className={`text-[12.5px] leading-tight break-words ${isTruthy(n.unread) ? "font-bold text-slate-900" : "font-medium text-slate-600"}`}>
                                                {n.title}
                                            </p>
                                            <p className="text-[11.5px] text-slate-500 mt-0.5 truncate">{n.description}</p>
                                            <p className="text-[10.5px] text-slate-400 mt-1">{timeAgo(n.time)}</p>
                                        </div>
                                        {isTruthy(n.unread) && <span className="w-2 h-2 rounded-full bg-rose-500 mt-1.5 flex-shrink-0" />}
                                    </a>
                                ))
                            )}
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}
