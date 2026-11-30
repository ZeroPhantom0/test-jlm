// resources/js/components/PaymentProofs.jsx
//
// "Uploaded Proof of Payment" block for the admin service-request modals
// (room change, stay extension). Same look as the reservation modal: the
// GCash receipt image, click to open full size. One per invoice that still
// has a receipt (e.g. the upfront fee, then a remaining-balance payment).
import React from "react";

const STATUS_CLASS = {
    Pending: "bg-amber-50 text-amber-700 border-amber-200",
    Paid: "bg-emerald-50 text-emerald-700 border-emerald-200",
    Partial: "bg-sky-50 text-sky-700 border-sky-200",
};

/** @param proofs  [{ url, receipt_no, amount, transaction_no, status, uploaded }] */
export default function PaymentProofs({ proofs }) {
    const list = Array.isArray(proofs) ? proofs.filter((p) => p && p.url) : [];

    return (
        <div>
            <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-2">
                Uploaded Proof of Payment{list.length > 1 ? ` (${list.length})` : ""}
            </div>

            {list.length === 0 ? (
                <div className="bg-slate-100 rounded-xl p-4 text-center text-[12px] text-slate-500 italic">
                    No proof of payment uploaded.
                </div>
            ) : (
                <div className="flex flex-col gap-3">
                    {list.map((p, i) => (
                        <figure key={p.transaction_no || p.url || i} className="rounded-xl border border-slate-200 overflow-hidden bg-white">
                            <a
                                href={p.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="block hover:opacity-90 transition"
                                title="Open full size"
                            >
                                <img
                                    src={p.url}
                                    alt={`Proof of payment${p.receipt_no ? ` (Ref No. ${p.receipt_no})` : ""}`}
                                    loading="lazy"
                                    className="w-full h-auto max-h-[420px] object-contain bg-slate-50"
                                />
                            </a>
                            <figcaption className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2 border-t border-slate-100 text-[11.5px] text-slate-600">
                                <span className="min-w-0">
                                    {p.receipt_no && (
                                        <>
                                            Ref No. <strong className="text-slate-800 tabular-nums">{p.receipt_no}</strong>
                                        </>
                                    )}
                                    {p.amount && (
                                        <>
                                            {p.receipt_no ? " · " : ""}
                                            <strong className="text-slate-800 tabular-nums">₱{p.amount}</strong>
                                        </>
                                    )}
                                </span>
                                {p.status && (
                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full border text-[10.5px] font-bold ${STATUS_CLASS[p.status] || "bg-slate-50 text-slate-600 border-slate-200"}`}>
                                        {p.status === "Pending" ? "Awaiting verification" : p.status}
                                    </span>
                                )}
                            </figcaption>
                        </figure>
                    ))}
                </div>
            )}
        </div>
    );
}
