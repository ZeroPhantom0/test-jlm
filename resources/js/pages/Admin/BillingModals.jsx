// resources/js/pages/Admin/BillingModals.jsx
import React, { useState, useEffect } from "react";
import Modal from "../../components/Modal";
import { LIMITS } from "../../utils/inputLimits";
import { onlyDecimal, onlyDigits } from '../../utils/numericInput';

const csrf = () =>
    document.querySelector('meta[name="csrf-token"]')?.content ||
    document.querySelector('input[name="_token"]')?.value;

const FALLBACK = {
    tn: "",
    description: "No description",
    tenant: "Unknown",
    room: "N/A",
    total: "₱0",
    rate: "₱ 0/day",
    paid: "₱0",
    days: "0 days",
    balance: "₱0",
    due: "-",
    status: "Unpaid",
    check_in: "-",
    check_out: "-",
    payment_method: "Not Set",
    receipt_url: null,
    is_remaining: false,
    date_paid: null,
    receipt_no: "-",
};

const parseMoney = (str) => {
    if (str === null || str === undefined) return 0;
    const n = parseFloat(String(str).replace(/[^\d.]/g, ""));
    return Number.isFinite(n) ? n : 0;
};

const willBePartial = (invoice) => {
    if (!invoice) return false;
    const total = parseMoney(invoice.total);
    const paid = parseMoney(invoice.paid_after ?? invoice.paid);
    if (total <= 0) return false;
    return paid + 0.005 < total;
};

const projectedRemaining = (invoice) => {
    if (!invoice) return 0;
    const total = parseMoney(invoice.total);
    const paid = parseMoney(invoice.paid_after ?? invoice.paid);
    return Math.max(0, total - paid);
};

const SOURCE_STYLE = {
    Reservation: { icon: "fa-solid fa-calendar-check", cls: "bg-blue-50 text-blue-700 border-blue-200" },
    Services: { icon: "fa-solid fa-screwdriver-wrench", cls: "bg-violet-50 text-violet-700 border-violet-200" },
    Manual: { icon: "fa-solid fa-user-pen", cls: "bg-slate-50 text-slate-700 border-slate-200" },
};

/** Paid in full or partially — falls back to the totals for older payloads. */
const paymentTypeOf = (data) => {
    if (data.payment_type !== undefined) return data.payment_type;
    if (data.status === "Paid") return "Full";
    if (data.status === "Partial") return "Partial";
    if (data.status === "Pending") return willBePartial(data) ? "Partial" : "Full";
    return parseMoney(data.paid) > 0 ? "Partial" : null;
};

/** Where the bill came from, full / partial payment, and how it was paid. */
function PaymentInfo({ data }) {
    const src = data.source || { group: data.is_remaining ? "Reservation" : "Manual", label: data.is_remaining ? "Reservation" : "Added by admin", ref: null };
    const style = SOURCE_STYLE[src.group] || SOURCE_STYLE.Manual;
    const type = paymentTypeOf(data);
    const typeCls = type === "Full"
        ? "bg-emerald-50 text-emerald-700 border-emerald-200"
        : type === "Partial"
            ? "bg-amber-50 text-amber-700 border-amber-200"
            : "bg-slate-50 text-slate-500 border-slate-200";
    const method = data.payment_method && data.payment_method !== "Not Set" ? data.payment_method : "Not set";

    return (
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 text-left">
            <div className="bg-slate-50 rounded-xl p-3">
                <div className="text-[11px] text-slate-400">Billing From</div>
                <span className={`mt-1 inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11.5px] font-bold ${style.cls}`}>
                    <i className={`${style.icon} text-[10px]`} aria-hidden="true"></i>
                    {src.group === "Services" ? `Services · ${src.label}` : src.label}
                </span>
                {src.ref && <div className="text-[11px] text-slate-500 mt-1">{src.ref}</div>}
            </div>
            <div className="bg-slate-50 rounded-xl p-3">
                <div className="text-[11px] text-slate-400">Payment Status</div>
                <span className={`mt-1 inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11.5px] font-bold ${typeCls}`}>
                    {type === "Full" ? "Full payment" : type === "Partial" ? "Partial payment" : "No payment yet"}
                </span>
                {data.status === "Pending" && <div className="text-[11px] text-slate-500 mt-1">Awaiting verification</div>}
            </div>
            <div className="bg-slate-50 rounded-xl p-3">
                <div className="text-[11px] text-slate-400">Payment Option</div>
                <div className="text-[13px] font-bold text-slate-900 mt-1 inline-flex items-center gap-1.5">
                    <i className={`${method === "GCash" ? "fa-solid fa-mobile-screen" : method === "Not set" ? "fa-regular fa-circle" : "fa-solid fa-money-bill-wave"} text-[11px] text-slate-400`} aria-hidden="true"></i>
                    {method}
                </div>
            </div>
        </div>
    );
}

/** Uploaded receipt shown right away (click for full size) — no extra "View proof" step. */
function ReceiptImage({ url, receiptNo }) {
    const [failed, setFailed] = useState(false);
    useEffect(() => setFailed(false), [url]);
    return (
        <div className="text-left">
            <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-2">
                Uploaded Receipt
            </div>
            {!url ? (
                <div className="bg-slate-100 rounded-xl p-4 text-center text-[12px] text-slate-500 italic">
                    No receipt uploaded.
                </div>
            ) : (
                <figure className="rounded-xl border border-slate-200 overflow-hidden bg-white">
                    <a href={url} target="_blank" rel="noopener noreferrer" className="block hover:opacity-90 transition" title="Open full size">
                        {failed ? (
                            <div className="p-4 text-center text-[12px] text-blue-600 font-semibold">
                                <i className="fa-solid fa-file mr-1.5"></i> Open uploaded receipt
                            </div>
                        ) : (
                            <img src={url} alt="Uploaded payment receipt" loading="lazy" onError={() => setFailed(true)}
                                className="w-full max-h-[420px] object-contain bg-slate-50" />
                        )}
                    </a>
                    {receiptNo && receiptNo !== "-" && (
                        <figcaption className="px-3 py-2 border-t border-slate-100 text-[11.5px] text-slate-600 flex justify-between">
                            <span>Ref No.</span>
                            <span className="font-bold text-slate-900">{receiptNo}</span>
                        </figcaption>
                    )}
                </figure>
            )}
        </div>
    );
}

export default function BillingModals() {
    const [showEdit, setShowEdit] = useState(false);
    const [showSummary, setShowSummary] = useState(false);
    const [showReceipt, setShowReceipt] = useState(false);
    const [showVerify, setShowVerify] = useState(false);
    const [showReject, setShowReject] = useState(false);
    const [rejectNotes, setRejectNotes] = useState("");
    const [invoice, setInvoice] = useState(null);
    const [saving, setSaving] = useState(false);
    const [invoicesData, setInvoicesData] = useState({});

    useEffect(() => {
        const el = document.getElementById("admin-billing-modals");
        if (el?.dataset?.invoices) {
            try {
                setInvoicesData(JSON.parse(el.dataset.invoices));
            } catch (e) {
                console.error("Invalid invoices JSON", e);
            }
        }

        const handleLiveUpdate = (e) => {
            setInvoicesData(e.detail || {});
        };

        const handleAction = (e, type) => {
            const tn = e.detail.tn;

            setInvoicesData((prev) => {
                const data = prev[tn] || FALLBACK;
                setInvoice(data);

                if (type === "edit") setShowEdit(true);
                if (type === "view") setShowSummary(true);
                if (type === "view-payment") setShowReceipt(true);
                if (type === "verify") setShowVerify(true);
                if (type === "reject") {
                    setRejectNotes("");
                    setShowReject(true);
                }
                return prev;
            });
        };

        const handleEdit = (e) => handleAction(e, "edit");
        const handleView = (e) => handleAction(e, "view");
        const handlePay = (e) => handleAction(e, "view-payment");
        const handleVerify = (e) => handleAction(e, "verify");
        const handleReject = (e) => handleAction(e, "reject");

        window.addEventListener("billing:data-updated", handleLiveUpdate);
        window.addEventListener("billing:edit", handleEdit);
        window.addEventListener("billing:view", handleView);
        window.addEventListener("billing:payment", handlePay);
        window.addEventListener("billing:verify", handleVerify);
        window.addEventListener("billing:reject", handleReject);

        return () => {
            window.removeEventListener("billing:data-updated", handleLiveUpdate);
            window.removeEventListener("billing:edit", handleEdit);
            window.removeEventListener("billing:view", handleView);
            window.removeEventListener("billing:payment", handlePay);
            window.removeEventListener("billing:verify", handleVerify);
            window.removeEventListener("billing:reject", handleReject);
        };
    }, []);

    const closeAll = () => {
        setShowEdit(false);
        setShowSummary(false);
        setShowReceipt(false);
        setShowVerify(false);
        setShowReject(false);
        setRejectNotes("");
        setInvoice(null);
    };

    const handleSaveEdit = async (formData) => {
        if (!invoice || !invoice.tn) return;
        setSaving(true);
        try {
            const payload = {
                ...formData,
                transaction_no: invoice.tn,
            };

            const res = await fetch(`/admin/billing/${invoice.tn}`, {
                method: "PUT",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || "Failed to update.");
            closeAll();

            // DO NOT RELOAD - Just fetch new data
            window.dispatchEvent(new Event("billing:refresh"));
        } catch (err) {
            alert(err.message);
        } finally {
            setSaving(false);
        }
    };

    const confirmVerify = async () => {
        if (!invoice || !invoice.tn) return;
        setSaving(true);
        const modalRoot = document.getElementById("admin-billing-modals");
        if (modalRoot) modalRoot.dataset.saving = "true";

        try {
            const res = await fetch(`/admin/billing/${invoice.tn}/verify-payment`, {
                method: "POST",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
            });
            const result = await res.json();

            if (!res.ok) {
                if (res.status === 422 && result.message.includes("not pending")) {
                    alert(result.message);
                    closeAll();
                    window.dispatchEvent(new Event("billing:refresh"));
                    return;
                }
                throw new Error(result.message || "Verification failed.");
            }

            closeAll();
            // Dispatch instantly
            window.dispatchEvent(new Event("billing:refresh"));
        } catch (err) {
            alert(err.message);
        } finally {
            setSaving(false);
            setTimeout(() => {
                if (modalRoot) delete modalRoot.dataset.saving;
            }, 1000);
        }
    };

    const confirmReject = async () => {
        if (!invoice || !invoice.tn) return;
        if (!rejectNotes.trim()) {
            alert("Please provide a reason for rejection.");
            return;
        }
        setSaving(true);
        const modalRoot = document.getElementById("admin-billing-modals");
        if (modalRoot) modalRoot.dataset.saving = "true";

        try {
            const res = await fetch(`/admin/billing/${invoice.tn}/reject-payment`, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: JSON.stringify({ admin_notes: rejectNotes }),
            });
            const result = await res.json();

            if (!res.ok) {
                if (res.status === 422 && result.message.includes("not pending")) {
                    alert(result.message);
                    closeAll();
                    window.dispatchEvent(new Event("billing:refresh"));
                    return;
                }
                throw new Error(result.message || "Rejection failed.");
            }

            closeAll();
            // Dispatch instantly
            window.dispatchEvent(new Event("billing:refresh"));
        } catch (err) {
            alert(err.message);
        } finally {
            setSaving(false);
            setTimeout(() => {
                if (modalRoot) delete modalRoot.dataset.saving;
            }, 1000);
        }
    };

    const data = invoice || FALLBACK;
    const displayDatePaid =
        data.date_paid && data.date_paid !== "-" ? data.date_paid : "-";

    const statusBadgeClass =
        {
            Unpaid: "bg-amber-100 text-amber-700",
            Partial: "bg-yellow-100 text-yellow-700",
            Pending: "bg-blue-100 text-blue-600",
            Paid: "bg-green-100 text-green-600",
        }[data.status] || "bg-slate-100 text-slate-500";

    const verifyWillBePartial = willBePartial(invoice);
    const verifyRemaining = projectedRemaining(invoice);
    const formattedRemaining =
        "₱" +
        verifyRemaining.toLocaleString(undefined, {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        });

    return (
        <>
            {showEdit && (
                <EditInvoiceModal
                    data={data}
                    onClose={closeAll}
                    onSave={handleSaveEdit}
                    saving={saving}
                />
            )}

            {showSummary && (
                <Modal onClose={closeAll} maxWidth="max-w-[520px]">
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">
                            Invoice Summary
                        </h3>
                        <button
                            onClick={closeAll}
                            className="text-slate-400 hover:text-slate-700 text-lg"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div className="p-6 overflow-y-auto flex flex-col gap-4">
                        <div className="flex items-center justify-between">
                            <span className="text-xs text-slate-400">
                                {data.tn}
                            </span>
                            <span
                                className={`px-3 py-1 rounded-full text-[11px] font-bold ${statusBadgeClass}`}
                            >
                                {data.status}
                            </span>
                        </div>

                        <div className="bg-orange-50 rounded-xl p-5 text-center">
                            <div className="text-[11px] font-bold text-orange-600">
                                Total Amount
                            </div>
                            <div className="text-[28px] font-extrabold text-orange-600 mt-1">
                                {data.total}
                            </div>
                            <div className="flex justify-center gap-5 text-[11px] text-slate-400 mt-1.5">
                                <span>{data.days}</span>
                                <span>
                                    {data.rate.replace("₱ ", "")} per day
                                </span>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            {[
                                ["Tenant", data.tenant],
                                ["Room Number", data.room],
                                ["Check In", data.check_in],
                                ["Check Out", data.check_out],
                                ["Amount Paid", data.paid],
                                ["Balance", data.balance],
                            ].map(([label, val], i) => (
                                <div
                                    key={i}
                                    className="bg-slate-50 rounded-xl p-3"
                                >
                                    <div className="text-[11px] text-slate-400">
                                        {label}
                                    </div>
                                    <div className="text-[13px] font-bold text-slate-900 mt-0.5">
                                        {val}
                                    </div>
                                </div>
                            ))}
                            <div className="bg-slate-50 rounded-xl p-3 col-span-2">
                                <div className="text-[11px] text-slate-400">
                                    Due Date
                                </div>
                                <div className="text-[13px] font-bold text-slate-900 mt-0.5">
                                    {data.due}
                                </div>
                            </div>
                        </div>

                        <PaymentInfo data={data} />

                        <ReceiptImage url={data.receipt_url} receiptNo={data.receipt_no} />
                    </div>

                    <div className="p-5 border-t border-slate-100 flex justify-between">
                        <button
                            onClick={closeAll}
                            className="bg-[#02122b] text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold hover:bg-slate-800 transition"
                        >
                            Close
                        </button>
                        {data.status === "Pending" && (
                            <div className="flex gap-2">
                                <button
                                    onClick={() => {
                                        setShowSummary(false);
                                        setShowVerify(true);
                                    }}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 rounded-lg text-[13px] font-semibold transition"
                                >
                                    Approve
                                </button>
                                <button
                                    onClick={() => {
                                        setShowSummary(false);
                                        setRejectNotes("");
                                        setShowReject(true);
                                    }}
                                    className="bg-rose-500 hover:bg-rose-600 text-white px-4 py-2.5 rounded-lg text-[13px] font-semibold transition"
                                >
                                    Reject
                                </button>
                            </div>
                        )}
                    </div>
                </Modal>
            )}

            {showReceipt && (
                <Modal onClose={closeAll} maxWidth="max-w-[520px]">
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">
                            Payment Receipt
                        </h3>
                        <button
                            onClick={closeAll}
                            className="text-slate-400 hover:text-slate-700 text-lg"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div className="p-6 overflow-y-auto">
                        <div className="border-[1.5px] border-dashed border-orange-400 bg-orange-50/30 rounded-2xl p-5 flex flex-col items-center gap-3">
                            <div className="w-11 h-11 rounded-full bg-orange-500 text-white flex items-center justify-center text-xl">
                                <i className="fa-solid fa-check"></i>
                            </div>
                            <div className="text-center">
                                <h4 className="text-base font-extrabold text-slate-900">
                                    Official Receipt
                                </h4>
                                <p className="text-[11px] text-orange-600 font-semibold">
                                    JLM Cozy Cabin
                                </p>
                            </div>
                            <div className="text-sm font-semibold text-slate-600">
                                Transaction No. {data.tn.toUpperCase()}
                            </div>
                            <div className="text-[11px] text-slate-400">
                                Date of Issue: {displayDatePaid}
                            </div>

                            <div className="w-full border-t border-slate-100 pt-3 flex flex-col gap-2">
                                {[
                                    ["Receipt No.", data.tn.toUpperCase()],
                                    ["Tenant", data.tenant],
                                    ["Room", `Room ${data.room}`],
                                    ["Description", data.description],
                                    [
                                        "Rate Per Day",
                                        data.rate.replace("₱ ", "₱"),
                                    ],
                                ].map((row, i) => (
                                    <div
                                        key={i}
                                        className="flex justify-between text-xs"
                                    >
                                        <span className="text-slate-500 font-medium">
                                            {row[0]}
                                        </span>
                                        <span className="text-slate-900 font-bold">
                                            {row[1]}
                                        </span>
                                    </div>
                                ))}
                                <div className="flex justify-between text-sm mt-2 pt-2 border-t border-slate-100">
                                    <span className="text-slate-900 font-bold">
                                        Total Amount
                                    </span>
                                    <span className="text-slate-900 font-extrabold">
                                        {data.total}
                                    </span>
                                </div>
                            </div>

                            <div className="w-full border-t border-dashed border-slate-200 pt-3 flex flex-col gap-2">
                                <div className="text-xs font-bold text-slate-900 mb-1">
                                    Payment Details:
                                </div>
                                <div className="flex justify-between text-xs">
                                    <span className="text-slate-500">
                                        Payment #
                                    </span>
                                    <span className="text-slate-900 font-bold">
                                        {data.receipt_no || "-"}
                                    </span>
                                </div>
                                <div className="flex justify-between text-xs">
                                    <span className="text-slate-500">
                                        Payment Method
                                    </span>
                                    <span className="text-slate-900 font-bold">
                                        {data.payment_method}
                                    </span>
                                </div>
                                <div className="flex justify-between text-xs">
                                    <span className="text-slate-500">
                                        {data.submitted
                                            ? "Amount Submitted"
                                            : "Amount Paid"}
                                    </span>
                                    <span className="text-slate-900 font-bold">
                                        {data.submitted || data.paid}
                                    </span>
                                </div>
                                <div className="flex justify-between text-xs">
                                    <span className="text-slate-500">
                                        Date Paid
                                    </span>
                                    <span className="text-slate-900 font-bold">
                                        {displayDatePaid}
                                    </span>
                                </div>
                            </div>

                            <div className="w-full">
                                <PaymentInfo data={data} />
                            </div>
                            <div className="w-full">
                                <ReceiptImage url={data.receipt_url} receiptNo={data.receipt_no} />
                            </div>

                            <div className="text-center mt-2">
                                <p className="text-[11px] text-slate-500">
                                    Authorized By: <strong>Leah Agujar</strong>
                                </p>
                                <p className="text-xs font-bold text-orange-500 mt-1">
                                    Thank You! :)
                                </p>
                            </div>
                        </div>
                    </div>
                </Modal>
            )}

            {showVerify && invoice && (
                <Modal
                    onClose={() => !saving && setShowVerify(false)}
                    maxWidth="max-w-[460px]"
                >
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">
                            Verify Payment
                        </h3>
                        <button
                            onClick={() => !saving && setShowVerify(false)}
                            disabled={saving}
                            className="text-slate-400 hover:text-slate-700 text-lg disabled:opacity-50"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div className="p-6 text-center">
                        <div
                            className={`w-16 h-16 mx-auto rounded-full flex items-center justify-center mb-4 ${
                                verifyWillBePartial
                                    ? "bg-amber-50"
                                    : "bg-emerald-50"
                            }`}
                        >
                            <i
                                className={`fa-solid text-2xl ${
                                    verifyWillBePartial
                                        ? "fa-circle-exclamation text-amber-500"
                                        : "fa-circle-check text-emerald-500"
                                }`}
                            ></i>
                        </div>
                        <h4 className="text-lg font-bold text-slate-900 mb-2">
                            Verify this payment?
                        </h4>
                        <p className="text-slate-500 text-[13px] mb-4">
                            {verifyWillBePartial ? (
                                <>
                                    This will mark the invoice as{" "}
                                    <strong className="text-amber-700">
                                        Partial
                                    </strong>{" "}
                                    and record the payment. The tenant will
                                    still have an outstanding balance of{" "}
                                    <strong>{formattedRemaining}</strong>.
                                </>
                            ) : (
                                <>
                                    This will mark the invoice as{" "}
                                    <strong>Paid</strong> and record the
                                    payment.
                                </>
                            )}
                        </p>
                        <div className="bg-slate-50 rounded-xl p-4 text-left flex flex-col gap-2.5 mb-4">
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">
                                    Transaction
                                </span>
                                <span className="font-bold text-slate-900">
                                    {invoice.tn}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">Tenant</span>
                                <span className="font-bold text-slate-900">
                                    {invoice.tenant}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">Total</span>
                                <span className="font-bold text-slate-900">
                                    {invoice.total}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">
                                    Amount Submitted
                                </span>
                                <span className="font-bold text-emerald-600">
                                    {invoice.submitted || invoice.paid}
                                </span>
                            </div>
                            {invoice.paid_after &&
                                invoice.paid_after !==
                                    (invoice.submitted || invoice.paid) && (
                                    <div className="flex justify-between text-xs">
                                        <span className="text-slate-500">
                                            Total Paid After Verification
                                        </span>
                                        <span className="font-bold text-slate-900">
                                            {invoice.paid_after}
                                        </span>
                                    </div>
                                )}
                            {verifyWillBePartial && (
                                <div className="flex justify-between text-xs border-t border-slate-200 pt-2 mt-1">
                                    <span className="text-slate-500">
                                        Remaining After Verification
                                    </span>
                                    <span className="font-bold text-amber-600">
                                        {formattedRemaining}
                                    </span>
                                </div>
                            )}
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">Method</span>
                                <span className="font-bold text-slate-900 uppercase">
                                    {invoice.payment_method || "-"}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div className="p-5 border-t border-slate-100 flex justify-end gap-3">
                        <button
                            onClick={() => setShowVerify(false)}
                            disabled={saving}
                            className="text-slate-600 text-[13.5px] font-semibold px-4 py-2 disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            onClick={confirmVerify}
                            disabled={saving}
                            className={`disabled:opacity-50 text-white px-5 py-2.5 rounded-lg text-[13.5px] font-semibold inline-flex items-center gap-2 transition ${
                                verifyWillBePartial
                                    ? "bg-amber-500 hover:bg-amber-600"
                                    : "bg-emerald-600 hover:bg-emerald-700"
                            }`}
                        >
                            {saving ? (
                                <>
                                    <i className="fa-solid fa-spinner fa-spin"></i>{" "}
                                    Verifying…
                                </>
                            ) : verifyWillBePartial ? (
                                <>
                                    <i className="fa-solid fa-circle-exclamation"></i>{" "}
                                    Yes, Verify as Partial
                                </>
                            ) : (
                                <>
                                    <i className="fa-solid fa-circle-check"></i>{" "}
                                    Yes, Verify
                                </>
                            )}
                        </button>
                    </div>
                </Modal>
            )}

            {showReject && invoice && (
                <Modal
                    onClose={() => !saving && setShowReject(false)}
                    maxWidth="max-w-[460px]"
                >
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100 shrink-0">
                        <h3 className="text-lg font-bold text-slate-900">
                            Reject Payment
                        </h3>
                        <button
                            onClick={() => !saving && setShowReject(false)}
                            disabled={saving}
                            className="text-slate-400 hover:text-slate-700 text-lg disabled:opacity-50"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div className="p-6 overflow-y-auto max-h-[60vh]">
                        <div className="text-center mb-4">
                            <div className="w-16 h-16 mx-auto rounded-full bg-rose-50 flex items-center justify-center mb-4">
                                <i className="fa-solid fa-circle-xmark text-rose-500 text-2xl"></i>
                            </div>
                            <h4 className="text-lg font-bold text-slate-900 mb-2">
                                Reject this payment?
                            </h4>
                            <p className="text-slate-500 text-[13px]">
                                This will revert the invoice to its previous
                                unpaid state and delete the uploaded proof.
                            </p>
                        </div>
                        <div className="bg-slate-50 rounded-xl p-4 text-left flex flex-col gap-2.5 mb-4">
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">
                                    Transaction
                                </span>
                                <span className="font-bold text-slate-900">
                                    {invoice.tn}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">Tenant</span>
                                <span className="font-bold text-slate-900">
                                    {invoice.tenant}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-slate-500">Amount</span>
                                <span className="font-bold text-slate-900">
                                    {invoice.submitted || invoice.paid}
                                </span>
                            </div>
                        </div>
                        <label className="block text-[13px] font-semibold text-slate-700 mb-1.5">
                            Reason for rejection{" "}
                            <span className="text-rose-500">*</span>
                        </label>
                        <textarea
                            maxLength={LIMITS.NOTES} value={rejectNotes}
                            onChange={(e) => setRejectNotes(e.target.value)}
                            placeholder="Explain why this payment proof is being rejected..."
                            className="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 text-[13px] outline-none resize-y min-h-[90px] focus:border-slate-400"
                        />
                    </div>
                    <div className="p-5 border-t border-slate-100 flex justify-end gap-3 shrink-0">
                        <button
                            onClick={() => setShowReject(false)}
                            disabled={saving}
                            className="text-slate-600 text-[13.5px] font-semibold px-4 py-2 disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            onClick={confirmReject}
                            disabled={saving || !rejectNotes.trim()}
                            className="bg-rose-500 hover:bg-rose-600 disabled:opacity-50 text-white px-5 py-2.5 rounded-lg text-[13.5px] font-semibold inline-flex items-center gap-2 transition"
                        >
                            {saving ? (
                                <>
                                    <i className="fa-solid fa-spinner fa-spin"></i>{" "}
                                    Rejecting…
                                </>
                            ) : (
                                <>
                                    <i className="fa-solid fa-circle-xmark"></i>{" "}
                                    Yes, Reject
                                </>
                            )}
                        </button>
                    </div>
                </Modal>
            )}
        </>
    );
}

function EditInvoiceModal({ data, onClose, onSave, saving }) {
    const isPending = data.status === "Pending";

    const toNumber = (str) => {
        if (str === null || str === undefined) return 0;
        const n = parseFloat(String(str).replace(/[^\d.]/g, ""));
        return Number.isFinite(n) ? n : 0;
    };

    const [form, setForm] = useState({
        tenant_name: data.tenant,
        room_number: data.room,
        description: data.description,
        check_in: data.check_in,
        check_out: data.check_out,
        rate_per_day: toNumber(data.rate),
        days: parseInt(String(data.days).replace(/\D/g, ""), 10) || 1,
        amount_paid: toNumber(data.paid),
        due_date: data.due,
        payment_method: data.payment_method || "Not Set",
        status: data.status,
    });

    const updateField = (key, value) =>
        setForm((f) => ({ ...f, [key]: value }));

    const handleSubmit = () => {
        onSave({
            ...form,
            rate_per_day: parseFloat(form.rate_per_day) || 0,
            days: parseInt(form.days, 10) || 1,
            amount_paid: parseFloat(form.amount_paid) || 0,
            due_date: form.due_date === "-" ? null : form.due_date,
            check_in: form.check_in === "-" ? null : form.check_in,
            check_out: form.check_out === "-" ? null : form.check_out,
        });
    };

    return (
        <Modal onClose={onClose} maxWidth="max-w-[520px]">
            <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                <h3 className="text-lg font-bold text-slate-900">
                    Edit Invoice
                </h3>
                <button
                    onClick={onClose}
                    className="text-slate-400 hover:text-slate-700 text-lg"
                >
                    <i className="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div className="p-6 overflow-y-auto">
                {isPending && (
                    <div className="bg-amber-50 border border-amber-200 rounded-xl p-3 mb-4 text-[12px] text-amber-800 leading-snug">
                        <i className="fa-solid fa-circle-info mr-1"></i>
                        This invoice is awaiting payment verification.{" "}
                        <strong>Use Verify or Reject</strong> to settle it —
                        editing here is for corrections only, and "Amount Paid"
                        is locked to the submitted amount.
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3.5">
                    {[
                        ["tenant_name", "Tenant Name", "text"],
                        ["room_number", "Room Number", "text"],
                        ["check_in", "Check In", "text"],
                        ["check_out", "Check Out", "text"],
                    ].map(([key, label, type]) => (
                        <div key={key}>
                            <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                                {label}
                            </label>
                            <input
                                type={type}
                                maxLength={key === "tenant_name" ? 120 : LIMITS.ROOM_LABEL} value={form[key] ?? ""}
                                onChange={(e) =>
                                    updateField(key, e.target.value)
                                }
                                className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none"
                            />
                        </div>
                    ))}
                    <div className="col-span-2">
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Description
                        </label>
                        <input
                            type="text"
                            maxLength={LIMITS.SHORT_TEXT} value={form.description}
                            onChange={(e) =>
                                updateField("description", e.target.value)
                            }
                            className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Rate Per Day (₱)
                        </label>
                        <input
                            type="text"
                            inputMode="decimal"
                            maxLength={9} value={form.rate_per_day}
                            onChange={(e) =>
                                updateField(
                                    "rate_per_day",
                                    onlyDecimal(e.target.value),
                                )
                            }
                            className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Days
                        </label>
                        <input
                            type="text"
                            inputMode="numeric"
                            maxLength={4} value={form.days}
                            onChange={(e) =>
                                updateField(
                                    "days",
                                    onlyDigits(e.target.value),
                                )
                            }
                            className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Amount Paid (₱)
                            {isPending && (
                                <span className="ml-1 text-[10px] text-amber-600 font-normal">
                                    (locked)
                                </span>
                            )}
                        </label>
                        <input
                            type="text"
                            inputMode="decimal"
                            maxLength={10} value={form.amount_paid}
                            disabled={isPending}
                            onChange={(e) =>
                                updateField(
                                    "amount_paid",
                                    onlyDecimal(e.target.value),
                                )
                            }
                            className={`w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none ${
                                isPending
                                    ? "bg-slate-100 text-slate-500 cursor-not-allowed"
                                    : ""
                            }`}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Due Date
                        </label>
                        <input
                            type="text"
                            value={form.due_date ?? ""}
                            onChange={(e) =>
                                updateField("due_date", e.target.value)
                            }
                            className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Payment Method
                        </label>
                        <select
                            value={form.payment_method}
                            onChange={(e) =>
                                updateField("payment_method", e.target.value)
                            }
                            className="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none bg-white"
                        >
                            <option>Not Set</option>
                            <option>GCash</option>
                            <option>Over The Counter</option>
                            <option>Bank Transfer</option>
                        </select>
                    </div>
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1.5">
                            Status
                        </label>
                        <select
                            value={form.status}
                            disabled={isPending}
                            onChange={(e) =>
                                updateField("status", e.target.value)
                            }
                            className={`w-full border border-slate-300 rounded-lg px-3 py-2.5 text-[13px] outline-none bg-white ${
                                isPending
                                    ? "bg-slate-100 text-slate-500 cursor-not-allowed"
                                    : ""
                            }`}
                        >
                            <option>Unpaid</option>
                            <option>Partial</option>
                            <option>Pending</option>
                            <option>Paid</option>
                        </select>
                    </div>
                </div>
            </div>
            <div className="p-5 border-t border-slate-100 flex justify-end gap-3">
                <button
                    onClick={onClose}
                    className="text-slate-600 text-[13px] font-semibold px-4 py-2"
                >
                    Cancel
                </button>
                <button
                    onClick={handleSubmit}
                    disabled={saving}
                    className="bg-[#02122b] text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold disabled:opacity-50"
                >
                    {saving ? "Saving…" : "Save Changes"}
                </button>
            </div>
        </Modal>
    );
}