// resources/js/components/ReceiptCheck.jsx
//
// Inline result of the GCash receipt check, shown under the receipt upload
// on every tenant payment screen. The tenant sees what was read (Ref No.,
// amount, date, recipient) and, when it is not accepted, a checklist of
// exactly which checks failed and why, before submitting.
import React from "react";
import { formatPeso, formatRef, receiptCheck, receiptChecklist } from "../utils/receiptOcr";

const TONES = {
    ok:    { box: "border-emerald-200 bg-emerald-50 text-emerald-800", icon: "fa-solid fa-circle-check text-emerald-600", title: "Receipt verified" },
    warn:  { box: "border-amber-200 bg-amber-50 text-amber-800",       icon: "fa-solid fa-triangle-exclamation text-amber-600", title: "Not auto-checked" },
    error: { box: "border-rose-200 bg-rose-50 text-rose-800",          icon: "fa-solid fa-circle-xmark text-rose-600", title: "Receipt not accepted" },
};

const MARK = {
    true:  { icon: "fa-solid fa-check", cls: "bg-emerald-100 text-emerald-700", sr: "passed" },
    false: { icon: "fa-solid fa-xmark", cls: "bg-rose-100 text-rose-700", sr: "failed" },
    null:  { icon: "fa-solid fa-question", cls: "bg-slate-200 text-slate-600", sr: "could not be checked" },
};

function when(iso) {
    if (!iso) return null;
    const d = new Date(iso);
    return Number.isNaN(d.getTime())
        ? null
        : d.toLocaleString("en-PH", { month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit", hour12: true });
}

/** What to do next, from the first failed check. */
function nextStep(checks) {
    const failed = checks.find((c) => c.ok === false) || checks.find((c) => c.ok === null);
    switch (failed?.key) {
        case "gcash":        return "Upload the screenshot GCash shows right after you send the money (the one with \"Sent via GCash\").";
        case "reference":
        case "amount_read":  return "Upload the full screenshot, not cropped or zoomed, so the Ref No. and Total Amount Sent are readable.";
        case "amount_match": return "Send the exact amount due, then upload the receipt of that payment.";
        case "recipient":    return "Send the payment to the GCash number shown on this page.";
        case "date":         return "Upload the receipt of a new payment.";
        case "unused":       return "Each receipt can be used once. Upload the receipt of a new payment.";
        default:             return "Upload the screenshot GCash shows right after you send the money.";
    }
}

/**
 * @param scan      result of scanReceipt() (null before an upload)
 * @param loading   the scan is running
 * @param expected     amount due on screen (the receipt must show exactly this)
 * @param collapsible  when not accepted, fold the checklist + next step into a dropdown
 */
export default function ReceiptCheck({ scan, loading = false, expected = null, id, collapsible = false }) {
    if (loading) {
        return (
            <div id={id} className="mt-2 flex items-center gap-2 rounded-lg border border-blue-100 bg-blue-50 px-3 py-2.5 text-[12px] text-blue-700" role="status" aria-live="polite">
                <i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Checking your GCash receipt…
            </div>
        );
    }
    if (!scan) return null;

    const check = receiptCheck(scan, expected);
    const tone = TONES[check.tone];
    const checks = receiptChecklist(scan, expected);
    const issueCount = checks.filter((c) => c.ok !== true).length;

    const rows = [
        ["Ref No.", formatRef(scan.reference)],
        ["Amount", scan.amount != null ? formatPeso(scan.amount) : null],
        ["Date", when(scan.sentAt)],
        ["Sent to", [scan.recipient, scan.recipientNumber].filter(Boolean).join(" · ") || null],
    ].filter(([, v]) => v);

    // Every check, so it is clear what is wrong
    const checkList = checks.length > 0 && (
        <ul className="mt-2 space-y-1.5" aria-label="Receipt checks">
            {checks.map((c) => {
                const mark = MARK[String(c.ok)];
                return (
                    <li key={c.key} className="flex items-start gap-2">
                        <span className={`mt-px w-4 h-4 shrink-0 rounded-full flex items-center justify-center text-[9px] ${mark.cls}`} aria-hidden="true">
                            <i className={mark.icon} />
                        </span>
                        <span className="min-w-0">
                            <span className={`font-semibold ${c.ok === false ? "text-rose-800" : "text-slate-700"}`}>{c.label}</span>
                            <span className="sr-only"> — {mark.sr}</span>
                            {c.ok !== true && <span className="block text-slate-600">{c.detail}</span>}
                        </span>
                    </li>
                );
            })}
        </ul>
    );

    const nextStepNote = (
        <p className="mt-2 pt-2 border-t border-rose-200/70 font-medium">
            <i className="fa-solid fa-lightbulb mr-1.5" aria-hidden="true" />
            {nextStep(checks)}
        </p>
    );

    return (
        <div id={id} className={`mt-2 rounded-lg border px-3 py-2.5 text-[12px] leading-snug ${tone.box}`} role={check.ok ? "status" : "alert"} aria-live="polite">
            <p className="flex items-center gap-1.5 font-bold">
                <i className={tone.icon} aria-hidden="true" /> {tone.title}
            </p>
            {check.tone !== "ok" && <p className="mt-1">{check.message}</p>}

            {/* Not accepted, dropdown mode: the checklist + next step fold away */}
            {!check.ok && collapsible && (
                <details className="group mt-2">
                    <summary className="flex items-center justify-between gap-2 cursor-pointer select-none list-none [&::-webkit-details-marker]:hidden rounded-md px-2 py-1.5 bg-white/70 hover:bg-white font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-300">
                        <span>{issueCount > 0 ? `View ${issueCount} issue${issueCount === 1 ? "" : "s"}` : "View details"}</span>
                        <i className="fa-solid fa-chevron-down text-[10px] transition-transform group-open:rotate-180" aria-hidden="true" />
                    </summary>
                    {checkList}
                    {nextStepNote}
                </details>
            )}

            {!check.ok && !collapsible && checkList}

            {check.ok && rows.length > 0 && (
                <dl className="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5">
                    {rows.map(([k, v]) => (
                        <React.Fragment key={k}>
                            <dt className="opacity-75">{k}</dt>
                            <dd className="font-semibold tabular-nums break-all">{v}</dd>
                        </React.Fragment>
                    ))}
                </dl>
            )}

            {!check.ok && !collapsible && nextStepNote}
        </div>
    );
}
