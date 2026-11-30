// resources/js/utils/useReopenTimer.js
//
// Rooms that are Occupied carry the moment they open again (available_at,
// ISO-8601). This calls onDue a few seconds after the earliest of them, so an
// open page re-fetches rooms and shows the freed room / bed / dates as
// Available without a manual refresh. (Loading the rooms is what makes the
// server open them: see ReservationExpiryService::runIfDue.)
import { useEffect, useRef } from "react";

const GRACE_MS = 5000;       // let the check-out moment pass
const RETRY_MS = 65000;      // server sync runs at most once a minute
const MAX_TIMEOUT = 2147483000;

export default function useReopenTimer(times, onDue) {
    const retried = useRef(new Set());
    const cb = useRef(onDue);
    cb.current = onDue;

    const key = (times || []).filter(Boolean).sort().join("|");

    useEffect(() => {
        const now = Date.now();
        let wait = null;
        let retryKey = null;

        for (const iso of key ? key.split("|") : []) {
            const at = Date.parse(iso);
            if (Number.isNaN(at)) continue;
            if (at > now) {
                const w = at - now + GRACE_MS;
                if (wait == null || w < wait) {
                    wait = w;
                    retryKey = null;
                }
            } else if (!retried.current.has(iso) && (wait == null || RETRY_MS < wait)) {
                // Already past but still shown as Occupied: re-check once
                wait = RETRY_MS;
                retryKey = iso;
            }
        }

        if (wait == null || wait > MAX_TIMEOUT) return undefined;
        const t = setTimeout(() => {
            if (retryKey) retried.current.add(retryKey);
            cb.current?.();
        }, wait);
        return () => clearTimeout(t);
    }, [key]);
}
