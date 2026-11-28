// resources/js/components/tenant/TenantNavbar.jsx
//
// Tenant portal top navbar (replaces the old sidebar + top header):
//   Home · Explore Rooms (→ Home's room browser) · My Reservations · More ▾
//   More = Maintenance / Room Change / Stay Extension (approved tenants with a
//   settled balance) + Announcements / Activity History.
//   Right side: Messages, notification bell, profile menu.
// Below lg the links fold into a hamburger panel.
import React, { useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { logout } from "../../utils/logout";
import useLiveSidebar from "../../utils/liveSidebar";
import NotificationBell from "./NotificationBell";

const HOME_HREF = "/tenants";
const EXPLORE_ID = "browse-rooms";

const MAIN_LINKS = [
    { key: "home", label: "Home", icon: "fa-solid fa-house", href: HOME_HREF },
    { key: "explore", label: "Explore Rooms", icon: "fa-solid fa-magnifying-glass", href: `${HOME_HREF}#${EXPLORE_ID}` },
    { key: "reservations", label: "My Reservations", icon: "fa-regular fa-calendar-check", href: "/tenants/reservations", badge: "reservations" },
];

const SERVICE_LINKS = [
    { key: "services.maintenance", label: "Maintenance", icon: "fa-solid fa-wrench", href: "/tenants/services/maintenance" },
    { key: "services.room-change", label: "Room Change", icon: "fa-solid fa-house", href: "/tenants/services/room-change" },
    { key: "services.stay-extension", label: "Stay Extension", icon: "fa-solid fa-calendar", href: "/tenants/services/stay-extension" },
];

const OTHER_LINKS = [
    { key: "announcements", label: "Announcements", icon: "fa-solid fa-bullhorn", href: "/tenants/announcements" },
    { key: "history", label: "Activity History", icon: "fa-solid fa-clock-rotate-left", href: "/tenants/history" },
];

// Nav state refreshes whenever one of these tenant channels fires (Pusher)
const subscribeTenant = (handler) => {
    const c = window.LiveTenantChannels;
    if (!c) return [];
    const unsubs = [c.reservations(handler), c.billing(handler), c.services(handler)];
    const tenantId = window.__appConfig?.tenantId;
    if (tenantId) unsubs.push(c.messages(tenantId, handler));
    // Per-user channels: messages for tenants with no Tenant row yet, and the
    // admin approving / editing this account (role, Services, name, photo)
    if (c.userMessages) unsubs.push(c.userMessages(handler));
    if (c.self) unsubs.push(c.self(handler));
    return unsubs;
};

const onHomePage = () => window.location.pathname.replace(/\/+$/, "") === HOME_HREF;

function Avatar({ src, name = "User", size = 40 }) {
    const style = { width: size, height: size };
    if (src && typeof src === "string" && src.trim() !== "" && src !== "null") {
        return <img src={src} alt="" className="rounded-full object-cover shrink-0 ring-2 ring-white/80" style={style} />;
    }
    return (
        <span className="rounded-full bg-white/15 text-white/80 flex items-center justify-center shrink-0 ring-2 ring-white/30" style={style} aria-label={name}>
            <i className="fa-solid fa-user" style={{ fontSize: size * 0.42 }} aria-hidden="true" />
        </span>
    );
}

function CountBadge({ count, label, className = "" }) {
    if (!count) return null;
    return (
        <span className={`min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold inline-flex items-center justify-center tabular-nums ${className}`}
            aria-label={`${count} ${label}`}>
            {count > 99 ? "99+" : count}
        </span>
    );
}

/** Close a popover on outside click / Escape. */
function useDismiss(ref, open, close) {
    useEffect(() => {
        if (!open) return;
        const onDown = (e) => ref.current && !ref.current.contains(e.target) && close();
        const onKey = (e) => e.key === "Escape" && close();
        document.addEventListener("mousedown", onDown);
        document.addEventListener("keydown", onKey);
        return () => {
            document.removeEventListener("mousedown", onDown);
            document.removeEventListener("keydown", onKey);
        };
    }, [ref, open, close]);
}

const iconBtn =
    "relative w-11 h-11 flex items-center justify-center rounded-full text-white hover:bg-white/10 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#FF8A1F]";

export default function TenantNavbar({
    active: activeProp = "home",
    userName: userNameProp = "Tenant",
    userRole = "Tenant",
    userEmail: userEmailProp = "",
    avatar: avatarProp = null,
    isTenant: isTenantProp = false,
    servicesLocked: servicesLockedProp = false,
    badges: initialBadges = {},
}) {
    // Live nav state: Services unlock the moment a balance is settled,
    // unread / pending badges update without a reload.
    const live = useLiveSidebar(
        "/tenants/sidebar/state",
        { isTenant: isTenantProp, servicesLocked: servicesLockedProp, badges: initialBadges, userName: userNameProp, userEmail: userEmailProp, avatar: avatarProp },
        subscribeTenant,
    );
    // Profile follows live too (name / photo changed in Settings or by the admin)
    const userName = live.userName || userNameProp;
    const userEmail = live.userEmail ?? userEmailProp;
    const avatar = live.avatar !== undefined ? live.avatar : avatarProp;
    const isTenant = live.isTenant;
    const servicesLocked = live.servicesLocked;
    const badges = live.badges || {};
    const role = isTenant ? "Tenant" : userRole || "New Tenant";

    // Highlight the clicked item immediately (the page load follows)
    const [active, setActive] = useState(activeProp);
    const [moreOpen, setMoreOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);

    const moreRef = useRef(null);
    const profileRef = useRef(null);
    const headerRef = useRef(null);

    const closeMore = React.useCallback(() => setMoreOpen(false), []);
    const closeProfile = React.useCallback(() => setProfileOpen(false), []);
    const closeMobile = React.useCallback(() => setMobileOpen(false), []);
    useDismiss(moreRef, moreOpen, closeMore);
    useDismiss(profileRef, profileOpen, closeProfile);
    useDismiss(headerRef, mobileOpen, closeMobile);

    // Close every menu before the shell is snapshotted on page leave
    useEffect(() => {
        const close = () =>
            flushSync(() => {
                setMoreOpen(false);
                setProfileOpen(false);
                setMobileOpen(false);
            });
        window.addEventListener("shell:before-snapshot", close);
        return () => window.removeEventListener("shell:before-snapshot", close);
    }, []);

    // Back/forward cache restore: undo the optimistic highlight from the click
    useEffect(() => {
        const onShow = (e) => e.persisted && setActive(activeProp);
        window.addEventListener("pageshow", onShow);
        return () => window.removeEventListener("pageshow", onShow);
    }, [activeProp]);

    // Desktop width → the mobile panel has no place to be
    useEffect(() => {
        const mq = window.matchMedia("(min-width: 1024px)");
        const onChange = (e) => e.matches && setMobileOpen(false);
        mq.addEventListener?.("change", onChange);
        return () => mq.removeEventListener?.("change", onChange);
    }, []);

    // On Home: "Explore Rooms" takes the underline once the room browser
    // (#browse-rooms) reaches the upper half of the screen. The page scrolls
    // inside the layout's container, so listen in the capture phase.
    const [exploring, setExploring] = useState(false);
    const holdExploreUntil = useRef(0); // keeps the underline steady during the smooth scroll
    useEffect(() => {
        if (activeProp !== "home") return;
        let frame = 0;
        const check = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                const el = document.getElementById(EXPLORE_ID);
                if (Date.now() < holdExploreUntil.current) return;
                if (el) setExploring(el.getBoundingClientRect().top <= window.innerHeight * 0.5);
            });
        };
        window.addEventListener("scroll", check, { capture: true, passive: true });
        window.addEventListener("resize", check);
        check();
        // The browser is a separate React root that may mount after the navbar
        const late = setTimeout(check, 600);
        return () => {
            cancelAnimationFrame(frame);
            clearTimeout(late);
            window.removeEventListener("scroll", check, { capture: true });
            window.removeEventListener("resize", check);
        };
    }, [activeProp]);

    const current = active === "home" && exploring ? "explore" : active;

    const showServices = isTenant && !servicesLocked;
    const moreLinks = [...(showServices ? SERVICE_LINKS : []), ...OTHER_LINKS];
    const moreActive = current.startsWith("services") || OTHER_LINKS.some((l) => l.key === current);

    const go = (key) => (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        // Explore Rooms on the Home page itself → smooth-scroll, no reload
        if (key === "explore" && onHomePage()) {
            e.preventDefault();
            history.replaceState(null, "", `#${EXPLORE_ID}`);
            window.dispatchEvent(new Event("home:explore"));
            holdExploreUntil.current = Date.now() + 1200;
            setExploring(true);
        } else if (key === "home" && onHomePage()) {
            // Home on the Home page itself → smooth-scroll to the top, no reload
            e.preventDefault();
            if (window.location.hash) history.replaceState(null, "", HOME_HREF);
            const scroller = headerRef.current?.closest(".overflow-y-auto");
            (scroller || window).scrollTo({ top: 0, behavior: "smooth" });
            holdExploreUntil.current = Date.now() + 1200;
            setActive("home");
            setExploring(false);
        } else if (key !== "explore") {
            setActive(key);
            setExploring(false);
        }
        setMoreOpen(false);
        setMobileOpen(false);
    };

    const isActive = (key) => current === key;

    return (
        <header ref={headerRef} className="relative bg-[#001d4c] text-white shadow-[0_2px_12px_rgba(0,0,0,0.18)]">
            <div className="h-[72px] max-w-[1600px] mx-auto px-4 md:px-6 xl:px-8 flex items-center gap-3">
                {/* Brand */}
                <a href={HOME_HREF} onClick={go("home")} className="flex items-center gap-3 shrink-0 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-[#FF8A1F]">
                    <span className="w-10 h-10 rounded-full bg-white flex items-center justify-center overflow-hidden p-0.5 shadow-[0_2px_4px_rgba(0,0,0,0.15)]">
                        <img src="/images/jlm-logo.png" alt="" className="w-full h-full object-contain" />
                    </span>
                    <span className="hidden sm:block text-[17px] font-bold tracking-tight whitespace-nowrap">JLM Cozy Cabin</span>
                </a>

                {/* Desktop links */}
                <nav className="hidden lg:flex flex-1 justify-center items-center gap-2 xl:gap-6" aria-label="Main">
                    {MAIN_LINKS.map((l) => (
                        <a
                            key={l.key}
                            href={l.href}
                            onClick={go(l.key)}
                            aria-current={isActive(l.key) ? "page" : undefined}
                            className={`relative h-[72px] px-3 inline-flex items-center gap-2 text-[15px] font-medium transition-colors focus:outline-none focus-visible:text-[#FF8A1F]
                                ${isActive(l.key) ? "text-[#FF8A1F]" : "text-white/90 hover:text-white"}`}
                        >
                            {l.label}
                            <CountBadge count={l.badge ? badges[l.badge] : 0} label="pending" />
                            {isActive(l.key) && <span className="absolute left-3 right-3 bottom-[18px] h-[2px] rounded-full bg-[#FF8A1F]" aria-hidden="true" />}
                        </a>
                    ))}

                    {/* More ▾ */}
                    <div className="relative" ref={moreRef}>
                        <button
                            type="button"
                            onClick={() => setMoreOpen((o) => !o)}
                            aria-haspopup="true"
                            aria-expanded={moreOpen}
                            className={`relative h-[72px] px-3 inline-flex items-center gap-2 text-[15px] font-medium transition-colors focus:outline-none focus-visible:text-[#FF8A1F]
                                ${moreActive ? "text-[#FF8A1F]" : "text-white/90 hover:text-white"}`}
                        >
                            More
                            <i className={`fa-solid fa-caret-down text-[13px] transition-transform ${moreOpen ? "rotate-180" : ""}`} aria-hidden="true" />
                            {moreActive && <span className="absolute left-3 right-3 bottom-[18px] h-[2px] rounded-full bg-[#FF8A1F]" aria-hidden="true" />}
                        </button>

                        {moreOpen && (
                            <div className="absolute left-1/2 -translate-x-1/2 top-[calc(100%-8px)] w-60 bg-white text-slate-700 rounded-2xl border border-slate-200 shadow-2xl py-1.5 z-[1000] rb-fade-in">
                                <ul>
                                    {moreLinks.map((l, i) => (
                                        <li key={l.key} className={i > 0 ? "border-t border-slate-100" : ""}>
                                            <a
                                                href={l.href}
                                                onClick={go(l.key)}
                                                aria-current={isActive(l.key) ? "page" : undefined}
                                                className={`flex items-center gap-3 px-4 py-3 text-[14px] transition-colors
                                                    ${isActive(l.key) ? "text-[#E06800] font-semibold bg-orange-50" : "hover:bg-slate-50 hover:text-slate-900"}`}
                                            >
                                                <i className={`${l.icon} w-5 text-center text-[15px] ${isActive(l.key) ? "" : "text-slate-900"}`} aria-hidden="true" />
                                                {l.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                                {isTenant && servicesLocked && (
                                    <p className="mx-3 mt-1.5 mb-1 px-3 py-2 rounded-lg bg-amber-50 text-amber-800 text-[11.5px] leading-snug">
                                        <i className="fa-solid fa-lock mr-1.5" aria-hidden="true" />
                                        Services unlock once your balance is settled.
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                </nav>

                {/* Right side */}
                <div className="ml-auto lg:ml-0 flex items-center gap-1 sm:gap-2 shrink-0">
                    <a
                        href="/tenants/messages"
                        onClick={go("messages")}
                        className={`${iconBtn} ${isActive("messages") ? "bg-white/10 text-[#FF8A1F]" : ""}`}
                        aria-label={badges.messages ? `Messages, ${badges.messages} unread` : "Messages"}
                        aria-current={isActive("messages") ? "page" : undefined}
                        title="Messages"
                    >
                        <i className="fa-regular fa-comments text-[23px]" aria-hidden="true" />
                        <CountBadge count={badges.messages} label="unread" className="absolute top-0.5 right-0.5 ring-2 ring-[#001d4c] h-[17px] min-w-[17px] text-[9.5px]" />
                    </a>

                    <NotificationBell buttonClassName={iconBtn} />

                    <span className="hidden md:block w-px h-9 bg-white/25 mx-2" aria-hidden="true" />

                    {/* Profile */}
                    <div className="relative" ref={profileRef}>
                        <button
                            type="button"
                            onClick={() => setProfileOpen((o) => !o)}
                            aria-haspopup="true"
                            aria-expanded={profileOpen}
                            aria-label="Account menu"
                            className="flex items-center gap-3 rounded-full md:rounded-xl p-0.5 md:pl-2 md:pr-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#FF8A1F]"
                        >
                            <span className="hidden md:block text-right leading-tight max-w-[180px]">
                                <span className="block text-[14.5px] font-semibold truncate">{userName}</span>
                                <span className="block text-[12.5px] text-white/70">{role}</span>
                            </span>
                            <Avatar src={avatar} name={userName} size={40} />
                            <i className={`hidden md:block fa-solid fa-caret-down text-[13px] text-white/80 transition-transform ${profileOpen ? "rotate-180" : ""}`} aria-hidden="true" />
                        </button>

                        {profileOpen && (
                            <div className="absolute right-0 top-[calc(100%+12px)] w-64 bg-white text-slate-700 rounded-2xl border border-slate-100 shadow-xl p-3 z-[1000] rb-fade-in">
                                <div className="flex items-center gap-3 p-2 pb-3 border-b border-slate-100 mb-1.5">
                                    <Avatar src={avatar} name={userName} size={38} />
                                    <div className="min-w-0">
                                        <p className="text-[13px] font-bold text-slate-900 truncate">{userName}</p>
                                        <p className="text-[11px] text-slate-400 truncate">{userEmail || role}</p>
                                    </div>
                                </div>
                                <a href="/tenants/settings" onClick={go("settings")}
                                    className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-[13px] font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">
                                    <i className="fa-solid fa-gear w-[18px] text-center text-sm" aria-hidden="true" />
                                    Account Settings
                                </a>
                                <button type="button" onClick={(e) => logout(e)}
                                    className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-[13px] font-medium text-red-600 hover:bg-red-50 transition-colors w-full text-left">
                                    <i className="fa-solid fa-right-from-bracket w-[18px] text-center text-sm" aria-hidden="true" />
                                    Logout
                                </button>
                            </div>
                        )}
                    </div>

                    {/* Hamburger (below lg) */}
                    <button
                        type="button"
                        onClick={() => setMobileOpen((o) => !o)}
                        className={`${iconBtn} lg:hidden`}
                        aria-label={mobileOpen ? "Close menu" : "Open menu"}
                        aria-expanded={mobileOpen}
                        aria-controls="tenant-mobile-nav"
                    >
                        <i className={`fa-solid ${mobileOpen ? "fa-xmark" : "fa-bars"} text-[19px]`} aria-hidden="true" />
                    </button>
                </div>
            </div>

            {/* Mobile panel */}
            {mobileOpen && (
                <>
                    <div className="lg:hidden fixed inset-0 top-[72px] bg-black/40 z-[-1]" onClick={closeMobile} aria-hidden="true" />
                    <nav id="tenant-mobile-nav" aria-label="Main"
                        className="lg:hidden absolute inset-x-0 top-full bg-[#001d4c] border-t border-white/10 shadow-2xl max-h-[calc(100dvh-72px)] overflow-y-auto overscroll-contain px-3 py-3 rb-fade-in">
                        <ul className="space-y-0.5">
                            {MAIN_LINKS.map((l) => (
                                <MobileLink key={l.key} link={l} active={isActive(l.key)} onClick={go(l.key)} badge={l.badge ? badges[l.badge] : 0} />
                            ))}
                        </ul>

                        {showServices && (
                            <>
                                <p className="px-3 pt-4 pb-1.5 text-[11px] font-semibold tracking-wider uppercase text-white/50">Services</p>
                                <ul className="space-y-0.5">
                                    {SERVICE_LINKS.map((l) => (
                                        <MobileLink key={l.key} link={l} active={isActive(l.key)} onClick={go(l.key)} />
                                    ))}
                                </ul>
                            </>
                        )}
                        {isTenant && servicesLocked && (
                            <p className="mx-3 mt-3 px-3 py-2 rounded-lg bg-amber-400/15 text-amber-200 text-[12px]">
                                <i className="fa-solid fa-lock mr-1.5" aria-hidden="true" />
                                Services unlock once your balance is settled.
                            </p>
                        )}

                        <p className="px-3 pt-4 pb-1.5 text-[11px] font-semibold tracking-wider uppercase text-white/50">More</p>
                        <ul className="space-y-0.5">
                            {OTHER_LINKS.map((l) => (
                                <MobileLink key={l.key} link={l} active={isActive(l.key)} onClick={go(l.key)} />
                            ))}
                            <MobileLink link={{ key: "settings", label: "Account Settings", icon: "fa-solid fa-gear", href: "/tenants/settings" }}
                                active={isActive("settings")} onClick={go("settings")} />
                        </ul>

                        <div className="mt-3 pt-3 border-t border-white/10">
                            <button type="button" onClick={(e) => logout(e)}
                                className="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-[15px] font-medium text-rose-300 hover:bg-white/5">
                                <i className="fa-solid fa-right-from-bracket w-5 text-center" aria-hidden="true" />
                                Logout
                            </button>
                        </div>
                    </nav>
                </>
            )}
        </header>
    );
}

function MobileLink({ link, active, onClick, badge = 0 }) {
    return (
        <li>
            <a
                href={link.href}
                onClick={onClick}
                aria-current={active ? "page" : undefined}
                className={`flex items-center gap-3 px-3 py-3 rounded-xl text-[15px] font-medium transition-colors
                    ${active ? "bg-[#FF8A1F]/15 text-[#FF8A1F]" : "text-white/90 hover:bg-white/5 hover:text-white"}`}
            >
                <i className={`${link.icon} w-5 text-center text-[15px]`} aria-hidden="true" />
                <span className="flex-1">{link.label}</span>
                <CountBadge count={badge} label="pending" />
            </a>
        </li>
    );
}
