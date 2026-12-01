// resources/js/app.jsx
import "../css/app.css";
import { createRoot } from "react-dom/client";

// ── WebSocket / Real-time Imports ──
import Echo from "laravel-echo";
import Pusher from "pusher-js";

// Tenant components
import TenantNavbar from "./components/tenant/TenantNavbar";

// Admin components
import AdminTopHeader from "./components/AdminTopHeader";

// Global Modals
import LogoutModal from "./components/LogoutModal";

// Admin modal components
import RoomsModals from "./pages/Admin/RoomsModals";
import TenantsModals from "./pages/Admin/TenantsModals";
import ServicesModals from "./pages/Admin/ServicesModals";
import BillingModals from "./pages/Admin/BillingModals";
import ReservationsModals from "./pages/Admin/ReservationsModals";
import AnnouncementsModals from "./pages/Admin/AnnouncementsModals";
import VirtualTourModals from "./pages/Admin/VirtualTourModals";
import RoomChangeModals from "./pages/Admin/RoomChangeModals";
import StayExtensionModals from "./pages/Admin/StayExtensionModals";
import ScenesModals from "./pages/Admin/ScenesModals";
import MessagesModals from "./pages/Admin/MessagesModals";

// Tenant service modals
import TenantMaintenanceModals from "./pages/Services/TenantMaintenanceModals";
import TenantRoomChangeModals from "./pages/Services/RoomChangeModals";
import TenantStayExtensionModals from "./pages/Services/StayExtensionModals";

// Tenant billing modal
import PaymentModal from "./pages/Billing/PaymentModal";

// Tenant reservations modal
import TenantReservationsModal from "./pages/Reservations/ReservationsModal";

// Tenant announcements modal
import TenantAnnouncementsModals from "./pages/Announcements/AnnouncementsModals";

// Tenant history modal
import TenantHistoryModals from "./pages/History/HistoryModals";

// Admin settings modals
import AdminSettingsModals from "./pages/Admin/AdminSettingsModals";

// Tenant settings modals (NEW)
import TenantSettingsAccordions from "./pages/Settings/SettingsAccordions";
import SettingsModals from "./pages/Settings/SettingsModals";

// Client-side table pagination
import initTablePagers from "./utils/tablePager";
import initLivePages from "./utils/livePage";
import initSettingsForms from "./utils/settingsForms";
import initSessionTimeout from "./utils/sessionTimeout";
import initLiveNameInputs from "./utils/liveNameInputs";
import { initShellSnapshots } from "./utils/shellCache";

import TenantHome from "./pages/Home/TenantHome";
import { initPageMotion } from "./utils/motion";
import AdminSidebar from "./components/AdminSidebar";


// ============================================================
// ECHO (REAL-TIME) BOOTSTRAP
// ============================================================
(function bootstrapEcho() {
    if (window.Echo) return;
    window.Pusher = Pusher;

    const cfg = window.__appConfig?.broadcast || {};
    const key = cfg.key || import.meta.env.VITE_PUSHER_APP_KEY;
    const cluster = cfg.cluster || import.meta.env.VITE_PUSHER_APP_CLUSTER || "ap1";

    if (!key) {
        console.warn("[Echo] Pusher key missing — real-time disabled.");
        window.__liveAvailable = false;
        return;
    }

    try {
        window.Echo = new Echo({
            broadcaster: "pusher",
            key,
            cluster,
            forceTLS: true,
            authEndpoint: "/broadcasting/auth",
            auth: {
                headers: {
                    "X-CSRF-TOKEN":
                        document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") ||
                        window.__appConfig?.csrf,
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            },
        });

        window.__liveAvailable = false;
        const conn = window.Echo.connector.pusher.connection;

        conn.bind("connected", () => {
            window.__liveAvailable = true;
            document.dispatchEvent(new CustomEvent("echo:connected"));
        });

        conn.bind("unavailable", () => {
            window.__liveAvailable = false;
            document.dispatchEvent(new CustomEvent("echo:unavailable"));
        });

        conn.bind("error", (err) => {
            window.__liveAvailable = false;
            console.warn("[Echo] connection error:", err);
            document.dispatchEvent(new CustomEvent("echo:unavailable"));
        });

        // ── SHARED CHANNEL HELPERS ──
        window.LiveAdminChannels = {
            reservations: (handler) => {
                const ch = window.Echo.private("admin.reservations");
                ch.listen(".reservation.updated", handler);
                return () => ch.stopListening(".reservation.updated", handler);
            },
            billing: (handler) => {
                const ch = window.Echo.private("admin.billing");
                ch.listen(".invoice.updated", handler);
                return () => ch.stopListening(".invoice.updated", handler);
            },
            announcements: (handler) => {
                const ch = window.Echo.private("admin.announcements");
                ch.listen(".announcement.updated", handler);
                return () => ch.stopListening(".announcement.updated", handler);
            },
            services: (handler) => {
                const ch = window.Echo.private("admin.services");
                const wrapped = (e) => handler(e);
                ch.listen(".maintenance.updated", wrapped);
                ch.listen(".room-change.updated", wrapped);
                ch.listen(".stay-extension.updated", wrapped);
                return () => {
                    ch.stopListening(".maintenance.updated", wrapped);
                    ch.stopListening(".room-change.updated", wrapped);
                    ch.stopListening(".stay-extension.updated", wrapped);
                };
            },
            messages: (handler) => {
                const ch = window.Echo.private("admin.messages");
                ch.listen(".message.sent", handler);
                return () => ch.stopListening(".message.sent", handler);
            },
            // Tenant accounts / records / profiles changed (TenantsUpdated)
            tenants: (handler) => {
                const ch = window.Echo.private("admin.tenants");
                ch.listen(".tenant.updated", handler);
                return () => ch.stopListening(".tenant.updated", handler);
            },
            // Database backups taken / failed / pruned / settings saved (BackupsUpdated)
            backups: (handler) => {
                const ch = window.Echo.private("admin.backups");
                ch.listen(".backups.updated", handler);
                return () => ch.stopListening(".backups.updated", handler);
            },
            // Any room saved — status, price, beds, tour (PublicRoomsUpdated)
            rooms: (handler) => {
                const ch = window.Echo.channel("public.rooms");
                ch.listen(".rooms.updated", handler);
                return () => ch.stopListening(".rooms.updated", handler);
            },
        };

        window.LiveTenantChannels = {
            reservations: (handler) => {
                const ch = window.Echo.private("tenant.reservations");
                ch.listen(".reservation.updated", handler);
                return () => ch.stopListening(".reservation.updated", handler);
            },
            billing: (handler) => {
                const ch = window.Echo.private("tenant.billing");
                ch.listen(".invoice.updated", handler);
                return () => ch.stopListening(".invoice.updated", handler);
            },
            announcements: (handler) => {
                const ch = window.Echo.private("tenant.announcements");
                ch.listen(".announcement.updated", handler);
                return () => ch.stopListening(".announcement.updated", handler);
            },
            services: (handler) => {
                const ch = window.Echo.private("tenant.services");
                const wrapped = (e) => handler(e);
                ch.listen(".maintenance.updated", wrapped);
                ch.listen(".room-change.updated", wrapped);
                ch.listen(".stay-extension.updated", wrapped);
                return () => {
                    ch.stopListening(".maintenance.updated", wrapped);
                    ch.stopListening(".room-change.updated", wrapped);
                    ch.stopListening(".stay-extension.updated", wrapped);
                };
            },
            messages: (tenantId, handler) => {
                const ch = window.Echo.private(`tenant.${tenantId}.messages`);
                ch.listen(".message.sent", handler);
                return () => ch.stopListening(".message.sent", handler);
            },
            // Any room saved — availability, price, tour (PublicRoomsUpdated)
            rooms: (handler) => {
                const ch = window.Echo.channel("public.rooms");
                ch.listen(".rooms.updated", handler);
                return () => ch.stopListening(".rooms.updated", handler);
            },
            // Messages sent to this user (also reaches tenants with no Tenant row yet)
            userMessages: (handler) => {
                const uid = window.__appConfig?.userId;
                if (!uid) return () => {};
                const ch = window.Echo.private(`user.${uid}.messages`);
                ch.listen(".message.sent", handler);
                return () => ch.stopListening(".message.sent", handler);
            },
            // This tenant's own record / profile changed (e.g. admin edited the stay)
            self: (handler) => {
                const uid = window.__appConfig?.userId;
                if (!uid) return () => {};
                const ch = window.Echo.private(`user.${uid}`);
                ch.listen(".tenant.updated", handler);
                return () => ch.stopListening(".tenant.updated", handler);
            },
        };

        // "A bell notification was stored for you" (private user.{id} channel).
        // Fires AFTER the row exists, so bells never refetch too early.
        window.LiveUserNotifications = (handler) => {
            const uid = window.__appConfig?.userId;
            if (!uid) return () => {};
            const ch = window.Echo.private(`user.${uid}`);
            ch.listen(".notification.created", handler);
            return () => ch.stopListening(".notification.created", handler);
        };

        console.info("[Echo] Initialized (single instance).");
    } catch (e) {
        console.warn("[Echo] Initialization failed:", e);
        window.__liveAvailable = false;
    }
})();

// ── Vite HMR: close the socket before the module is replaced ──
if (import.meta.hot) {
    import.meta.hot.dispose(() => {
        try {
            window.Echo?.disconnect();
        } catch {}
        window.Echo = null;
        window.__liveAvailable = false;
    });
}

// ============================================================
// EXISTING REACT COMPONENT MOUNTER (Tenant & Admin portals)
// ============================================================
function mountReact() {
    // Tenant top navbar (replaces the old sidebar + top header)
    const tenantNavbar = document.querySelector('[data-react="tenant-navbar"]');
    if (tenantNavbar && !tenantNavbar.dataset.mounted) {
        const props = JSON.parse(tenantNavbar.dataset.props || "{}");
        createRoot(tenantNavbar).render(<TenantNavbar {...props} />);
        tenantNavbar.dataset.mounted = "true";
    }

    const adminHeader = document.querySelector('[data-react="admin-top-header"]');
    if (adminHeader && !adminHeader.dataset.mounted) {
        const props = JSON.parse(adminHeader.dataset.props || "{}");
        createRoot(adminHeader).render(<AdminTopHeader {...props} />);
        adminHeader.dataset.mounted = "true";
    }

    const mountIfExists = (id, Component) => {
        const el = document.getElementById(id);
        if (el && !el.dataset.mounted) {
            createRoot(el).render(<Component />);
            el.dataset.mounted = "true";
        }
    };

    const adminSidebar = document.getElementById("admin-sidebar-root");
    if (adminSidebar && !adminSidebar.dataset.mounted) {
        const props = JSON.parse(adminSidebar.dataset.props || "{}");
        createRoot(adminSidebar).render(<AdminSidebar {...props} />);
        adminSidebar.dataset.mounted = "true";
    }

    mountIfExists("admin-rooms-modals", RoomsModals);
    mountIfExists("admin-tenants-modals", TenantsModals);
    mountIfExists("admin-services-modals", ServicesModals);
    mountIfExists("admin-billing-modals", BillingModals);
    mountIfExists("admin-reservations-modals", ReservationsModals);
    mountIfExists("admin-announcements-modals", AnnouncementsModals);
    mountIfExists("admin-virtual-tour-modals", VirtualTourModals);
    mountIfExists("admin-room-change-modals", RoomChangeModals);
    mountIfExists("admin-stay-extension-modals", StayExtensionModals);
    mountIfExists("admin-scenes-modals", ScenesModals);
    mountIfExists("admin-messages-root", MessagesModals);

    mountIfExists("tenant-maintenance-modals", TenantMaintenanceModals);
    mountIfExists("services-room-change-root", TenantRoomChangeModals);
    mountIfExists("services-stay-extension-root", TenantStayExtensionModals);

    // Billing modal — mounts on both /tenants/billing and /tenants (dashboard)
    mountIfExists("payment-modal-root", PaymentModal);

    mountIfExists("tenant-reservations-modals", TenantReservationsModal);

    // Tenant Home (props = TenantHomeService payload)
    const homeRoot = document.getElementById("tenant-home");
    if (homeRoot && !homeRoot.dataset.mounted) {
        const props = JSON.parse(homeRoot.dataset.props || "{}");
        createRoot(homeRoot).render(<TenantHome {...props} />);
        homeRoot.dataset.mounted = "true";
    }
    mountIfExists("tenant-announcements-modals", TenantAnnouncementsModals);
    mountIfExists("tenant-history-modals", TenantHistoryModals);

    mountIfExists("admin-settings-modals", AdminSettingsModals);

    // Mounts into the div at the top of settings.blade.php
    mountIfExists("tenant-settings-accordions", TenantSettingsAccordions);

    // NEW: Mount the SettingsModals
    mountIfExists("settings-modal-root", SettingsModals);

    let logoutModalRoot = document.getElementById("global-logout-modal-root");
    if (!logoutModalRoot) {
        logoutModalRoot = document.createElement("div");
        logoutModalRoot.id = "global-logout-modal-root";
        document.body.appendChild(logoutModalRoot);
    }
    if (!logoutModalRoot.dataset.mounted) {
        createRoot(logoutModalRoot).render(<LogoutModal />);
        logoutModalRoot.dataset.mounted = "true";
    }

    // Paginate every [data-paginate] table / list (10 per page by default)
    initTablePagers();

    // Real-time (Pusher) refresh for every [data-live-page]
    initLivePages();

    // Settings → Security Options / Preferences save buttons
    initSettingsForms();

    // Idle-session timeout for admins and tenants (no-op unless the layout enables it)
    initSessionTimeout();

    // Blade name fields ([data-name-input]): letters only + live error message
    initLiveNameInputs();

    // Snapshot sidebar/header on page leave so the next page paints them instantly
    initShellSnapshots();

    // Scroll reveal + count-up for server-rendered blocks ([data-reveal], [data-count-to])
    initPageMotion();
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mountReact);
} else {
    mountReact();
}

window.mountReact = mountReact;

// ── Re-mount React on Livewire SPA navigation ──
document.addEventListener("livewire:navigated", mountReact);

// Re-mount if the browser restores from back/forward cache
window.addEventListener("pageshow", (e) => {
    if (e.persisted) mountReact();
});