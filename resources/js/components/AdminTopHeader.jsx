// resources/js/components/AdminTopHeader.jsx
import React, { useState, useEffect, useRef } from "react";
import { flushSync } from "react-dom";
import { logout } from "../utils/logout";
import { readShellCache, writeShellCache } from "../utils/shellCache";

const STORAGE_KEY = "admin.dismissedNotifications";
const MAX_VISIBLE = 5;

// 🚫 Notifications of these types/ids/links are hidden from the bell
const HIDDEN_TYPES = new Set(["report", "report-export", "export", "reports"]);
const HIDDEN_IDS = new Set([
    "report-export",
    "report-export-ready",
    "reports-ready",
]);

function isHiddenNotification(n) {
    if (!n) return true;
    if (HIDDEN_TYPES.has(n.type)) return true;
    if (HIDDEN_IDS.has(n.id)) return true;
    if (
        typeof n.link === "string" &&
        (n.link.includes("/admin/reports") ||
            n.link.includes("/reports/export"))
    )
        return true;
    return false;
}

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

function csrfToken() {
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content") || ""
    );
}

/* Reusable avatar block */
function UserAvatar({ src, name = "User", size = 36 }) {
    if (src && typeof src === "string" && src.trim() !== "" && src !== "null") {
        return (
            <img
                src={src}
                alt={name}
                className="rounded-full object-cover border border-slate-200"
                style={{ width: `${size}px`, height: `${size}px` }}
            />
        );
    }
    return (
        <div
            className="rounded-full bg-slate-100 text-slate-400 flex items-center justify-center border border-slate-200"
            style={{ width: `${size}px`, height: `${size}px` }}
            aria-label={name}
        >
            <i className="fa-solid fa-user" style={{ fontSize: size * 0.45 }} />
        </div>
    );
}

export default function AdminTopHeader({
    title = "Dashboard",
    userName = "Administrator",
    userRole = "Admin",
    userEmail = "",
    avatar = null,
    showHamburger = false,
}) {
    const [dropdownOpen, setDropdownOpen] = useState(false);
    const [notifOpen, setNotifOpen] = useState(false);

    // Store all fetched notifications from the server
    // Seeded from the last page so the bell badge doesn't blink on navigation
    const [rawNotifications, setRawNotifications] = useState(() =>
        readShellCache("notifications", []),
    );

    // Keep track of locally read IDs and dismissed IDs
    const [locallyRead, setLocallyRead] = useState(new Set());
    const [dismissed, setDismissed] = useState(() => readDismissed());

    const [loading, setLoading] = useState(false);

    const dropdownRef = useRef(null);
    const notifRef = useRef(null);

    // 1. Process notifications:
    //    - Drop report/export notifications
    //    - Apply read status
    //    - Filter dismissed
    //    - Limit to FIFO 5
    const processedNotifications = rawNotifications
        .filter((n) => !isHiddenNotification(n))
        .map((n) => ({
            ...n,
            isUnread:
                n.unread && !locallyRead.has(n.id) && !dismissed.has(n.id),
        }))
        .filter((n) => !dismissed.has(n.id))
        .slice(0, MAX_VISIBLE); // FIFO: take the first 5 (newest)

    const unreadCount = processedNotifications.filter((n) => n.isUnread).length;

    const fetchingRef = useRef(false);
    const refetchAgainRef = useRef(false);

    // Close menus right before the shell is snapshotted on page leave,
    // so they don't flash open on the next page.
    useEffect(() => {
        const close = () =>
            flushSync(() => {
                setNotifOpen(false);
                setDropdownOpen(false);
            });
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
            const res = await fetch("/admin/notifications/feed", {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                credentials: "same-origin",
            });
            if (!res.ok) throw new Error("Failed to load notifications");
            const data = await res.json();

            // Filter once at the source so no report items ever enter state
            const filtered = (data.notifications || []).filter(
                (n) => !isHiddenNotification(n),
            );
            setRawNotifications(filtered);
            writeShellCache("notifications", filtered);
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

    // Initial fetch + fallback poll (only when Echo is NOT live)
    useEffect(() => {
        fetchNotifications();

        const intervalId = setInterval(() => {
            if (document.visibilityState !== "visible") return;

            // If Echo is connected, it will push updates instantly —
            // polling here would just be duplicate requests.
            if (window.__liveAvailable === true) return;

            fetchNotifications();
        }, 60000); // 60s fallback when socket is down

        const onVisible = () => {
            if (document.visibilityState === "visible") fetchNotifications();
        };
        document.addEventListener("visibilitychange", onVisible);

        return () => {
            clearInterval(intervalId);
            document.removeEventListener("visibilitychange", onVisible);
        };
    }, []);

    // ── Real-time: refetch whenever any admin-side event fires ──
    useEffect(() => {
        if (!window.Echo) return;

        const chans = window.LiveAdminChannels;
        if (!chans) return;

        const handler = () => fetchNotifications();

        // Every domain event the admin bell cares about already broadcasts
        // on one of these channels — subscribing to all of them means we
        // don't need to add a new event type just for the bell.
        const unsubs = [
            // Primary: a bell row was stored for this admin (fires after insert)
            window.LiveUserNotifications?.(handler),
            chans.reservations(handler), // new / approved / rejected / cancelled reservations
            chans.billing(handler), // payment submitted / verified / rejected
            chans.services(handler), // maintenance / room-change / stay-extension
            chans.messages(handler), // new message from tenant
            chans.announcements(handler), // new announcement
        ];

        // When the socket reconnects, pull a fresh snapshot so we
        // don't miss anything that fired while disconnected.
        const onReconnected = () => fetchNotifications();
        document.addEventListener("echo:connected", onReconnected);

        return () => {
            unsubs.forEach((fn) => fn && fn());
            document.removeEventListener("echo:connected", onReconnected);
        };
    }, []);

    // Refetch on open
    useEffect(() => {
        if (notifOpen) fetchNotifications();
    }, [notifOpen]);

    useEffect(() => {
        const handleClickOutside = (e) => {
            if (
                dropdownRef.current &&
                !dropdownRef.current.contains(e.target)
            ) {
                setDropdownOpen(false);
            }
            if (notifRef.current && !notifRef.current.contains(e.target)) {
                setNotifOpen(false);
            }
        };
        document.addEventListener("mousedown", handleClickOutside);
        return () =>
            document.removeEventListener("mousedown", handleClickOutside);
    }, []);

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

    // Read state is stored on the server per admin — mark locally for an
    // instant UI, then persist.
    const markAsRead = (id) => {
        setLocallyRead((prev) => {
            const next = new Set(prev);
            next.add(id);
            return next;
        });
        if (String(id).startsWith("n-")) postJson("/admin/notifications/read", { id });
    };

    const markAllAsRead = () => {
        setLocallyRead((prev) => {
            const next = new Set(prev);
            processedNotifications.forEach((n) => next.add(n.id));
            return next;
        });
        postJson("/admin/notifications/read-all");
    };

    const clearAll = () => {
        // Only dismiss notifications that have been read
        const nextDismissed = new Set(dismissed);
        processedNotifications.forEach((n) => {
            if (!n.isUnread) {
                nextDismissed.add(n.id);
            }
        });
        saveDismissed(nextDismissed);
        setDismissed(nextDismissed);
    };

    const handleClickNotification = (n) => {
        // 1. Mark locally as read
        markAsRead(n.id);
        setNotifOpen(false);

        // 2. If it's a message, mark the underlying message as read in DB
        if (n.type === "message" && n.id.startsWith("msg-")) {
            const messageId = n.id.replace("msg-", "");
            fetch("/admin/notifications/message-read", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                credentials: "same-origin",
                body: JSON.stringify({ message_id: messageId }),
            }).catch(console.error);
        }
    };

    return (
        <header className="bg-white px-4 md:px-8 py-3.5 flex items-center justify-between border-b border-slate-200 sticky top-0 z-[100]">
            <div className="flex items-center gap-4">
                {showHamburger && (
                    <button
                        className="md:hidden text-slate-700 text-lg p-1"
                        onClick={() =>
                            window.dispatchEvent(
                                new Event("open-mobile-sidebar"),
                            )
                        }
                        aria-label="Open menu"
                    >
                        <i className="fa-solid fa-bars"></i>
                    </button>
                )}
                <h1 data-shell-title className="text-[20px] md:text-[22px] font-bold text-slate-900">
                    {title}
                </h1>
            </div>

            <div className="flex items-center gap-5 relative">
                {/* Notification Bell */}
                <div className="relative" ref={notifRef}>
                    <button
                        type="button"
                        onClick={() => setNotifOpen(!notifOpen)}
                        className="relative w-9 h-9 flex items-center justify-center rounded-full text-slate-600 hover:bg-slate-100 transition"
                        aria-label="Notifications"
                        aria-expanded={notifOpen}
                    >
                        <i className="fa-solid fa-bell text-[17px]"></i>
                        {unreadCount > 0 && (
                            <span className="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center bg-rose-500 text-white text-[10px] font-bold rounded-full border-2 border-white">
                                {unreadCount > 99 ? "99+" : unreadCount}
                            </span>
                        )}
                    </button>

                    {notifOpen && (
                        <>
                            {/* Mobile backdrop — closes the panel on tap outside */}
                            <div
                                className="fixed inset-0 z-[1999] bg-black/20 md:hidden"
                                onClick={() => setNotifOpen(false)}
                            />

                            <div
                                className="
                    fixed md:absolute
                    left-1/2 md:left-auto -translate-x-1/2 md:translate-x-0
                    md:right-0 md:mt-3
                    top-[68px] md:top-auto
                    w-[calc(100vw-2rem)] sm:w-[360px] md:w-[380px]
                    max-w-[420px]
                    max-h-[calc(100dvh-90px)] md:max-h-[560px]
                    bg-white rounded-2xl border border-slate-200 shadow-2xl
                    z-[2000] flex flex-col overflow-hidden
                "
                                role="dialog"
                                aria-label="Notifications"
                            >
                                {/* Header */}
                                <div className="flex items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 shrink-0">
                                    <div className="flex items-center gap-2 min-w-0">
                                        <h4 className="text-[14px] font-bold text-slate-900 truncate">
                                            Notifications
                                        </h4>
                                        {unreadCount > 0 && (
                                            <span className="px-2 py-0.5 bg-rose-100 text-rose-600 text-[10px] font-bold rounded-full shrink-0">
                                                {unreadCount} new
                                            </span>
                                        )}
                                    </div>

                                    {processedNotifications.length > 0 && (
                                        <div className="flex items-center gap-2 shrink-0">
                                            {unreadCount > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={markAllAsRead}
                                                    className="text-[11px] font-semibold text-slate-500 hover:text-slate-800 whitespace-nowrap"
                                                >
                                                    Mark all read
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={clearAll}
                                                className="text-[11px] font-semibold text-orange-600 hover:text-orange-700 whitespace-nowrap"
                                                title="Dismiss read notifications"
                                            >
                                                Clear read
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {/* Scrollable list — flex-1 so it shrinks when panel is short */}
                                <div className="flex-1 min-h-0 overflow-y-auto overscroll-contain">
                                    {loading &&
                                    processedNotifications.length === 0 ? (
                                        <div className="py-12 text-center text-[12px] text-slate-500">
                                            Loading…
                                        </div>
                                    ) : processedNotifications.length === 0 ? (
                                        <div className="flex flex-col items-center justify-center py-12 px-4 text-center">
                                            <div className="w-12 h-12 rounded-xl bg-slate-100 flex items-center justify-center text-slate-400 text-lg mb-2">
                                                <i className="fa-solid fa-inbox"></i>
                                            </div>
                                            <p className="text-[12px] text-slate-500">
                                                No notifications
                                            </p>
                                        </div>
                                    ) : (
                                        processedNotifications.map((n) => (
                                            <a
                                                key={n.id}
                                                href={n.link}
                                                onClick={() =>
                                                    handleClickNotification(n)
                                                }
                                                className={`flex items-start gap-3 px-4 py-3 border-b border-slate-50 last:border-b-0 hover:bg-slate-50 transition ${
                                                    n.isUnread
                                                        ? "bg-orange-50/40"
                                                        : ""
                                                }`}
                                            >
                                                <div
                                                    className={`w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 ${n.color}`}
                                                >
                                                    <i
                                                        className={`${n.icon} text-[13px]`}
                                                    ></i>
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <p
                                                        className={`text-[12.5px] leading-tight break-words ${
                                                            n.isUnread
                                                                ? "font-bold text-slate-900"
                                                                : "font-medium text-slate-600"
                                                        }`}
                                                    >
                                                        {n.title}
                                                    </p>
                                                    <p className="text-[11.5px] text-slate-500 mt-0.5 truncate">
                                                        {n.description}
                                                    </p>
                                                    <p className="text-[10.5px] text-slate-400 mt-1">
                                                        {timeAgo(n.time)}
                                                    </p>
                                                </div>
                                                {n.isUnread && (
                                                    <span className="w-2 h-2 rounded-full bg-rose-500 mt-1.5 flex-shrink-0" />
                                                )}
                                            </a>
                                        ))
                                    )}
                                </div>
                            </div>
                        </>
                    )}
                </div>

                {/* Profile Dropdown */}
                <div className="relative" ref={dropdownRef}>
                    <div
                        className="flex items-center gap-2.5 cursor-pointer select-none px-2 py-1 rounded-lg transition hover:bg-slate-100"
                        onClick={() => setDropdownOpen(!dropdownOpen)}
                    >
                        <div className="hidden md:block text-right">
                            <h4 className="text-[13px] font-bold text-slate-900 leading-tight">
                                {userName}
                            </h4>
                            <p className="text-[11px] text-slate-500">
                                {userRole}
                            </p>
                        </div>
                        <UserAvatar src={avatar} name={userName} size={36} />
                        <i
                            className={`fa-solid fa-chevron-down text-[11px] text-slate-500 transition-transform ${dropdownOpen ? "rotate-180" : ""}`}
                        ></i>
                    </div>

                    {dropdownOpen && (
                        <div className="absolute right-0 mt-3 w-[270px] bg-white rounded-2xl border border-slate-200 shadow-xl z-[2000] overflow-hidden">
                            <div className="p-4 bg-slate-50 border-b border-slate-100 flex items-center gap-3">
                                <UserAvatar
                                    src={avatar}
                                    name={userName}
                                    size={42}
                                />
                                <div className="overflow-hidden">
                                    <h4 className="text-[13.5px] font-bold text-slate-900 leading-tight">
                                        {userName}
                                    </h4>
                                    <p className="text-[11px] text-slate-500 mt-0.5 truncate">
                                        {userEmail || "admin@jlmcozycabin.com"}
                                    </p>
                                    <span className="inline-block mt-1 px-2 py-0.5 bg-orange-100 text-orange-700 text-[10px] font-bold rounded-[10px]">
                                        Super Admin
                                    </span>
                                </div>
                            </div>
                            <div className="p-2 flex flex-col gap-0.5">
                                <a
                                    href="/admin/settings"
                                    className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-[13px] font-medium text-slate-700 hover:bg-slate-100 transition"
                                >
                                    <i className="fa-regular fa-circle-user w-4 text-center text-slate-500"></i>
                                    <span>Account Settings</span>
                                </a>
                                <a
                                    href="/admin/audit-logs"
                                    className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-[13px] font-medium text-slate-700 hover:bg-slate-100 transition"
                                >
                                    <i className="fa-solid fa-user-clock w-4 text-center text-slate-500"></i>
                                    <span>Activity Log</span>
                                </a>
                                <button
                                    type="button"
                                    onClick={(e) => logout(e)}
                                    className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-[13px] font-medium text-rose-600 hover:bg-rose-50 transition border-t border-slate-100 mt-1 rounded-b-lg w-full text-left"
                                >
                                    <i className="fa-solid fa-arrow-right-from-bracket w-4 text-center text-rose-600"></i>
                                    <span>Logout</span>
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </header>
    );
}
