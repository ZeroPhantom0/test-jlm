// resources/js/utils/receiptOcr.js
//
// Shared GCash receipt check for every tenant payment screen (Pay Now,
// Reservations, Room Change, Stay Extension).
//
//   1. compressForOcr() shrinks the screenshot in the browser (max 1600 px,
//      under 1 MB): OCR.space's free plan rejects bigger files and small
//      uploads answer faster.
//   2. scanReceipt() asks the server to read it (OCR.space, isTable=true)
//      and verify it: a GCash receipt, its Ref No. (8–30 characters), the amount sent,
//      not used before.
//   3. receiptCheck() combines that with the amount due on screen, which
//      can change after the upload (dates, payment option).
//
// Submit the SAME compressed file returned by scanReceipt(): the server
// re-checks it on submit and refuses anything that is not verified.

const ENDPOINT = "/tenants/home/parse-receipt";
const MAX_EDGE = 1600;
const MAX_BYTES = 950 * 1024;

const csrf = () =>
    document.querySelector('meta[name="csrf-token"]')?.content || window.__appConfig?.csrf || "";

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error("decode")); };
        img.src = url;
    });
}

const toBlob = (canvas, quality) => new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", quality));

/** Downscale/re-encode to a JPEG (max 1600 px, under ~950 KB). Falls back to the original file. */
export async function compressForOcr(file, name = "receipt.jpg") {
    if (!file) return file;
    try {
        const img = await loadImage(file);
        const big = Math.max(img.naturalWidth, img.naturalHeight) > MAX_EDGE;
        if (!big && file.size <= MAX_BYTES) return file;

        let edge = MAX_EDGE;
        for (let attempt = 0; attempt < 4; attempt++) {
            const scale = Math.min(1, edge / Math.max(img.naturalWidth, img.naturalHeight));
            const canvas = document.createElement("canvas");
            canvas.width = Math.round(img.naturalWidth * scale);
            canvas.height = Math.round(img.naturalHeight * scale);
            const ctx = canvas.getContext("2d");
            ctx.fillStyle = "#fff";
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            const blob = await toBlob(canvas, 0.85);
            if (blob && blob.size <= MAX_BYTES) return new File([blob], name, { type: "image/jpeg" });
            edge = Math.round(edge * 0.8);
        }
    } catch {
        // e.g. HEIC the browser can't decode — let the server try
    }
    return file;
}

/**
 * @returns {Promise<{
 *   file: File, status: 'verified'|'pending_review'|'failed'|'unavailable'|'error',
 *   message: string, reference: string|null, amount: number|null, amounts: number[],
 *   recipient: string|null, recipientNumber: string|null, sentAt: string|null
 * }>}
 *   file — the compressed image: submit this one as the payment proof
 */
export async function scanReceipt(file, { reference = "", invoiceRef = "" } = {}) {
    const typed = normalizeRef(reference);
    const empty = { reference: null, amount: null, amounts: [], recipient: null, recipientNumber: null, sentAt: null, checks: [], checkedRef: typed };
    if (!file) return { file, status: "error", message: "", ...empty };

    const small = await compressForOcr(file);
    try {
        const fd = new FormData();
        fd.append("receipt", small);
        if (typed) fd.append("reference_number", typed);
        if (invoiceRef) fd.append("invoice_ref", invoiceRef);

        const res = await fetch(ENDPOINT, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf(), "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin",
            body: fd,
        });
        const data = await res.json().catch(() => ({}));

        if (res.status === 422) {
            return { file: small, status: "failed", message: data.errors?.receipt?.[0] || "Please upload a JPG, PNG or WEBP image (max 10 MB).", ...empty };
        }
        if (res.status === 429) {
            return { file: small, status: "error", message: "Too many scans. Please wait a minute and try again.", ...empty };
        }
        if (!res.ok) {
            return { file: small, status: "error", message: "We couldn't check this receipt right now. Please try again.", ...empty };
        }

        return {
            file: small,
            status: data.status || "error",
            message: data.message || "",
            reference: data.reference_no || null,
            amount: data.amount ?? null,
            amounts: Array.isArray(data.amounts) ? data.amounts.map(Number) : [],
            recipient: data.recipient || null,
            recipientNumber: data.recipient_number || null,
            sentAt: data.sent_at || null,
            checks: Array.isArray(data.checks) ? data.checks : [],
            // The Ref No. this result was checked with (typed, else read off the receipt)
            checkedRef: typed || data.reference_no || "",
        };
    } catch {
        return { file: small, status: "error", message: "Receipt checking is unavailable right now. Please try again.", ...empty };
    }
}

const peso = (n) => "₱" + Number(n).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * The receipt's state against the amount due on screen right now.
 * @returns {{ ok: boolean, tone: 'ok'|'error'|'warn', message: string }}
 *   ok — the form may be submitted with this receipt
 */
export function receiptCheck(scan, expectedAmount) {
    if (!scan) return { ok: false, tone: "error", message: "" };

    // Not checked (OCR.space down, network error): never accepted, try again
    if (scan.status === "unavailable" || scan.status === "error") {
        return { ok: false, tone: "error", message: scan.message || "We couldn't check this receipt right now. Please upload it again in a minute." };
    }
    if (scan.status !== "verified") {
        return { ok: false, tone: "error", message: scan.message || "This receipt could not be verified." };
    }

    const due = Number(expectedAmount);
    if (Number.isFinite(due) && due > 0 && !scan.amounts.some((a) => Math.abs(a - due) < 0.01)) {
        return {
            ok: false,
            tone: "error",
            message: `This receipt shows ${peso(scan.amount)}, but the amount due is ${peso(due)}. Send the exact amount, then upload that receipt.`,
        };
    }
    return { ok: true, tone: "ok", message: "GCash receipt verified." };
}

/**
 * Every check on the receipt (from the server), plus "amount matches" against
 * the amount due on screen now. ok: true / false / null (could not check).
 * @returns {Array<{ key: string, label: string, ok: boolean|null, detail: string }>}
 */
export function receiptChecklist(scan, expectedAmount) {
    if (!scan?.checks?.length) return [];
    const list = scan.checks.filter((c) => c.key !== "amount_match");
    const due = Number(expectedAmount);
    if (Number.isFinite(due) && due > 0) {
        const read = scan.amount != null;
        const match = read && scan.amounts.some((a) => Math.abs(a - due) < 0.01);
        const item = {
            key: "amount_match",
            label: `Amount matches ${peso(due)}`,
            ok: read ? match : null,
            detail: !read
                ? "Could not compare: the amount was not read."
                : match ? "Exact amount due." : `Receipt shows ${peso(scan.amount)}, amount due is ${peso(due)}.`,
        };
        const at = list.findIndex((c) => c.key === "amount_read");
        list.splice(at + 1, 0, item);
    }
    return list;
}

// ── Ref No. input ─────────────────────────────────────────────
// Stored and sent normalized: no spaces or hyphens, uppercase, 8–30 letters
// and digits (9-digit Pay Online, 13-digit GCash, InstaPay / QR Ph trace IDs).
// Matches App\Services\GcashReceiptVerifier on the server.

export const REF_MIN = 8;
export const REF_MAX = 30;
/** Typing / pasting limit: room for the spaces and hyphens that are stripped. */
export const REF_INPUT_MAX = 35;

/** "1234 567-890123" → "1234567890123". */
export const normalizeRef = (value) => String(value ?? "").replace(/[\s-]+/g, "").toUpperCase();

/** Inline message for a cleaned Ref No. ("" = fine; empty input is left to the submit). */
export function refError(ref) {
    const clean = normalizeRef(ref);
    if (!clean) return "";
    if (!/^[A-Z0-9]+$/.test(clean)) return "The Ref No. can only contain letters and digits.";
    if (clean.length < REF_MIN) return `Too short: the Ref No. has ${clean.length} character${clean.length === 1 ? "" : "s"}, it needs ${REF_MIN} to ${REF_MAX}.`;
    if (clean.length > REF_MAX) return `Too long: the Ref No. has ${clean.length} characters, it can have at most ${REF_MAX}.`;
    return "";
}

/**
 * Re-check the receipt against a Ref No. the tenant typed (the server has the
 * receipt cached, so no new OCR call). Returns the scan to use: unchanged
 * when nothing needs checking.
 */
export async function recheckReceipt(scan, file, ref, opts = {}) {
    const clean = normalizeRef(ref);
    if (!scan || !file || !clean || refError(clean) || scan.checkedRef === clean) return scan;
    return scanReceipt(file, { ...opts, reference: clean });
}

/** "1234567890123" → "1234 567 890123" (how GCash prints it). */
export const formatRef = (ref) =>
    ref && /^\d{13}$/.test(ref) ? `${ref.slice(0, 4)} ${ref.slice(4, 7)} ${ref.slice(7)}` : ref || "";

export { peso as formatPeso };
