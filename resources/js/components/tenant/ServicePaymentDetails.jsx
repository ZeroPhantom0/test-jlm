// resources/js/components/tenant/ServicePaymentDetails.jsx
// Payment card for the tenant's room change / stay extension "Request Details"
// modal. `payment` comes from BillingService::paymentSummaryForRef().
import React from "react";

const peso = (n) =>
    "₱" + Number(n || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const STATUS = {
    Pending:   { label: "Awaiting verification", cls: "bg-amber-100 text-amber-700",     icon: "fa-regular fa-clock" },
    Paid:      { label: "Verified",              cls: "bg-emerald-100 text-emerald-700", icon: "fa-solid fa-circle-check" },
    Partial:   { label: "Partially paid",        cls: "bg-blue-100 text-blue-700",       icon: "fa-solid fa-circle-half-stroke" },
    Unpaid:    { label: "Unpaid",                cls: "bg-rose-100 text-rose-700",       icon: "fa-solid fa-circle-exclamation" },
    Rejected:  { label: "Rejected",              cls: "bg-rose-100 text-rose-700",       icon: "fa-solid fa-circle-xmark" },
    Cancelled: { label: "Cancelled",             cls: "bg-slate-100 text-slate-600",     icon: "fa-solid fa-ban" },
};

function Field({ label, children, wide = false }) {
    return (
        <div className={wide ? "col-span-2" : ""}>
            <div className="text-[10px] text-slate-400 uppercase font-semibold mb-0.5">{label}</div>
            <div className="text-[13px] font-semibold text-slate-800 break-words">{children}</div>
        </div>
    );
}

export default function ServicePaymentDetails({ payment }) {
    if (!payment) {
        return (
            <div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <h4 className="text-[12px] font-bold text-slate-800 flex items-center gap-1.5 mb-2">
                    <i className="fa-solid fa-receipt text-slate-400"></i> Payment Details
                </h4>
                <p className="text-[12px] text-slate-400 italic">No payment is on record for this request.</p>
            </div>
        );
    }

    const st = STATUS[payment.status] || { label: payment.status, cls: "bg-slate-100 text-slate-600", icon: "fa-solid fa-receipt" };

    return (
        <div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
            <div className="flex items-center justify-between gap-2 mb-3 border-b border-slate-100 pb-2">
                <h4 className="text-[12px] font-bold text-slate-800 flex items-center gap-1.5">
                    <i className="fa-solid fa-receipt text-slate-400"></i> Payment Details
                </h4>
                <span className={`text-[10.5px] font-bold px-2 py-0.5 rounded-full inline-flex items-center gap-1 ${st.cls}`}>
                    <i className={st.icon}></i> {st.label}
                </span>
            </div>

            <div className="grid grid-cols-2 gap-x-4 gap-y-3 mb-3">
                <Field label="Amount Paid">{peso(payment.paid)}</Field>
                <Field label="Total Fee">{peso(payment.total)}</Field>
                <Field label="Method">{payment.method}</Field>
                <Field label="GCash Ref No.">{payment.receipt_no || "—"}</Field>
                <Field label="Transaction No.">{payment.transaction_no || "—"}</Field>
                <Field label="Date Paid">{payment.date_paid || "—"}</Field>
                {payment.balance > 0 && (
                    <Field label="Remaining Balance" wide>
                        <span className="text-rose-600">{peso(payment.balance)}</span>
                    </Field>
                )}
            </div>

            {payment.proof_url ? (
                <div>
                    <div className="text-[10px] text-slate-400 uppercase font-semibold mb-1.5">Attached Receipt</div>
                    <a
                        href={payment.proof_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="block relative rounded-lg overflow-hidden border border-slate-200 group"
                    >
                        <img
                            src={payment.proof_url}
                            alt="Payment receipt"
                            className="w-full h-32 object-cover group-hover:opacity-90 transition"
                        />
                        <div className="absolute inset-0 flex items-center justify-center bg-black/30 opacity-0 group-hover:opacity-100 transition">
                            <span className="bg-white text-slate-800 text-[11px] font-bold px-3 py-1.5 rounded-lg shadow-lg">
                                <i className="fa-solid fa-expand mr-1"></i> View Full Image
                            </span>
                        </div>
                    </a>
                </div>
            ) : (
                <div className="text-[12px] text-slate-400 italic text-center py-2 bg-slate-50 rounded-lg">
                    No receipt image uploaded.
                </div>
            )}
        </div>
    );
}
