// resources/js/pages/Services/StayExtensionModals.jsx
import React, { useState, useEffect, useRef } from "react";
import Modal from "../../components/Modal";
import { LIMITS } from "../../utils/inputLimits";
import ReceiptCheck from "../../components/ReceiptCheck";
import RefNoInput from "../../components/RefNoInput";
import { normalizeRef, receiptCheck, recheckReceipt, refError, scanReceipt } from "../../utils/receiptOcr";

const csrf = () =>
    document.querySelector('meta[name="csrf-token"]')?.content ||
    document.querySelector('input[name="_token"]')?.value;

const toKeyedMap = (input) => {
    if (!input) return {};
    if (Array.isArray(input)) {
        const map = {};
        input.forEach((r) => {
            if (r && r.id !== undefined && r.id !== null) map[String(r.id)] = r;
        });
        return map;
    }
    if (typeof input === "object") {
        const map = {};
        Object.entries(input).forEach(([k, v]) => {
            if (v && typeof v === "object") map[String(k)] = v;
        });
        return map;
    }
    return {};
};

const formatMoney = (n) =>
    '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function StayExtensionModals() {
    const [showSubmit, setShowSubmit] = useState(false);
    const [showDetails, setShowDetails] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [request, setRequest] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [saving, setSaving] = useState(false);
    const [requestsData, setRequestsData] = useState({});
    const [roomNumber, setRoomNumber] = useState("");
    const [currentLeaseEnd, setCurrentLeaseEnd] = useState("");
    const [minRequestedDate, setMinRequestedDate] = useState("");
    const [dailyRent, setDailyRent] = useState(0);
    // ISO date of the current check-out; extensions are billed from it
    const [leaseEndDate, setLeaseEndDate] = useState("");

    // OCR & Upload State
    const [ocrLoading, setOcrLoading] = useState(false);
    const [scan, setScan] = useState(null); // GCash receipt check (scanReceipt)
    const [receipt, setReceipt] = useState(null);
    const [referenceNo, setReferenceNo] = useState("");

    // Form state
    const [form, setForm] = useState({
        current_lease_end: "",
        requested_lease_end: "",
        reason: "",
    });

    // ============================================================
    // LIVE DATA
    // ============================================================
    const readFromDom = () => {
        const el = document.getElementById("services-stay-extension-root");
        if (!el) return;

        setRoomNumber(el.dataset.roomNumber || "");
        setCurrentLeaseEnd(el.dataset.currentLeaseEnd || "");
        setMinRequestedDate(el.dataset.minRequestedDate || "");
        setDailyRent(Number(el.dataset.dailyRent) || 0);
        setLeaseEndDate(el.dataset.currentLeaseEndDate || "");

        if (el.dataset.requests) {
            try {
                const parsed = JSON.parse(el.dataset.requests);
                setRequestsData(toKeyedMap(parsed));
            } catch (e) {
                console.error("Invalid requests JSON", e);
            }
        }
    };

    useEffect(() => {
        readFromDom();

        const handler = (e) => {
            const fresh = e?.detail;
            if (fresh) {
                setRequestsData(toKeyedMap(fresh));
            } else {
                readFromDom();
            }
        };

        window.addEventListener("stay-extension:data-updated", handler);
        return () =>
            window.removeEventListener("stay-extension:data-updated", handler);
    }, []);

    // Sync open request with fresh data
    useEffect(() => {
        if (!request) return;
        const fresh = requestsData[String(request.id)];
        if (!fresh) return;

        if (
            fresh.status !== request.status ||
            fresh.reason !== request.reason ||
            fresh.current_lease_end !== request.current_lease_end ||
            fresh.requested_lease_end !== request.requested_lease_end
        ) {
            setRequest(fresh);
        }
    }, [requestsData]); // eslint-disable-line react-hooks/exhaustive-deps

    // ============================================================
    // Event delegation
    // ============================================================
    useEffect(() => {
        const handler = (e) => {
            if (e.target.closest("#open-new-stay-extension")) {
                setForm({
                    current_lease_end: currentLeaseEnd,
                    requested_lease_end: "",
                    reason: "",
                });
                setReceipt(null);
                setReferenceNo('');
                setScan(null);
                setShowSubmit(true);
                return;
            }

            const viewBtn = e.target.closest(".view-stay-extension-details-btn");
            if (viewBtn) {
                const id = String(viewBtn.dataset.requestId);
                const data = requestsData[id];
                if (data) {
                    setRequest(data);
                    setShowDetails(true);
                }
                return;
            }

            const cancelBtn = e.target.closest(".cancel-stay-extension-btn");
            if (cancelBtn) {
                const id = String(cancelBtn.dataset.requestId);
                const data = requestsData[id];
                if (data) {
                    setDeleteTarget(data);
                    setShowDelete(true);
                }
                return;
            }
        };

        document.addEventListener("click", handler);
        return () => document.removeEventListener("click", handler);
    }, [requestsData, currentLeaseEnd]);

    // Deep link from the Home page ("Request extension" on your own room):
    // ?request=1 opens the request form, but only when the page's own
    // "new request" button is enabled (approved stay with a check-out date).
    const deepLinkPending = useRef(null);
    if (deepLinkPending.current === null) {
        const params = new URLSearchParams(window.location.search);
        deepLinkPending.current = params.has("request");
        if (deepLinkPending.current) {
            params.delete("request");
            const qs = params.toString();
            window.history.replaceState(window.history.state, "", window.location.pathname + (qs ? `?${qs}` : "") + window.location.hash);
        }
    }
    useEffect(() => {
        // Wait until the lease end is read, so the form opens prefilled
        if (!deepLinkPending.current || !currentLeaseEnd) return;
        deepLinkPending.current = false;
        const btn = document.getElementById("open-new-stay-extension");
        if (btn && !btn.disabled) btn.click();
    }, [currentLeaseEnd]);

    const updateField = (key, value) =>
        setForm((f) => ({ ...f, [key]: value }));

    // ============================================================
    // OCR Receipt Upload
    // ============================================================
    const handleReceiptUpload = async (file) => {
        if (!file) return;

        setReceipt(file);
        setReferenceNo("");
        setRefTouched(false);
        setScan(null);
        setOcrLoading(true);

        // Shared check: compresses the screenshot, reads + verifies it.
        // The compressed copy is what gets submitted (the server re-checks it).
        const result = await scanReceipt(file);
        setReceipt(result.file);
        if (result.reference) setReferenceNo(result.reference);
        setScan(result);
        setOcrLoading(false);
    };

    const handleCopyGCash = () => {
        navigator.clipboard?.writeText("0917-123-4567");
        alert("GCash number copied!");
    };

    // ============================================================
    // Submit
    // ============================================================
    const [refTouched, setRefTouched] = useState(false);

    // A typed Ref No. is checked against the receipt (cached on the server)
    const recheckRef = async (ref) => {
        if (ocrLoading) return scan;
        if (!scan || normalizeRef(ref) === scan.checkedRef) return scan;
        setOcrLoading(true);
        const next = await recheckReceipt(scan, receipt, ref);
        setScan(next);
        setOcrLoading(false);
        return next;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();

        if (!form.requested_lease_end.trim() || !form.reason.trim()) {
            alert("Please fill in all required fields.");
            return;
        }

        if (minRequestedDate && form.requested_lease_end < minRequestedDate) {
            alert("The requested lease end must be after your current check-out date.");
            return;
        }

        if (!receipt) {
            alert('Please upload your payment proof.');
            return;
        }
        setRefTouched(true);
        const ref = normalizeRef(referenceNo);
        if (!ref || refError(ref)) {
            alert(refError(ref) || 'Please enter the GCash Ref No. from your receipt.');
            return;
        }
        if (ocrLoading) {
            alert('Please wait while we check your GCash receipt.');
            return;
        }
        const receiptState = receiptCheck(await recheckRef(ref), estimate?.total);
        if (!receiptState.ok) {
            alert(receiptState.message || 'Upload a verified GCash receipt.');
            return;
        }

        setSaving(true);
        try {
            const formData = new FormData();
            formData.append('current_lease_end', form.current_lease_end);
            formData.append('requested_lease_end', form.requested_lease_end);
            formData.append('reason', form.reason);
            formData.append('reference_no', referenceNo);
            if (receipt) formData.append('receipt', receipt);

            const res = await fetch("/tenants/services/stay-extension", {
                method: "POST",
                headers: {
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: formData,
            });
            const data = await res.json();
            if (!res.ok)
                throw new Error(data.message || "Failed to submit request.");
            setShowSubmit(false);
            window.dispatchEvent(new CustomEvent("stay-extension:refresh"));
        } catch (err) {
            alert(err.message);
        } finally {
            setSaving(false);
        }
    };

    // ============================================================
    // Delete / Cancel
    // ============================================================
    const openDeleteModal = () => {
        if (!request) return;
        setDeleteTarget(request);
        setShowDelete(true);
    };

    const closeDeleteModal = () => {
        if (saving) return;
        setShowDelete(false);
        setDeleteTarget(null);
    };

    const confirmCancel = async () => {
        if (!deleteTarget) return;
        setSaving(true);
        try {
            const res = await fetch(
                `/tenants/services/stay-extension/${deleteTarget.id}/cancel`,
                {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf(),
                    },
                },
            );
            const data = await res.json().catch(() => ({}));
            if (!res.ok)
                throw new Error(data.message || "Failed to cancel request.");

            setShowDelete(false);
            setDeleteTarget(null);
            setShowDetails(false);
            window.dispatchEvent(new CustomEvent("stay-extension:refresh"));
        } catch (err) {
            alert(err.message);
        } finally {
            setSaving(false);
        }
    };

    // ── Billing Estimate Logic ──
    const computeEstimate = () => {
        if (!dailyRent || !form.requested_lease_end) return null;

        // Same count the server bills: current lease end → requested end.
        // Both are "YYYY-MM-DD"; compared as UTC days so timezones/DST can't shift it.
        const toUtcDay = (iso) => {
            const [y, m, d] = String(iso).split("-").map(Number);
            return y && m && d ? Date.UTC(y, m - 1, d) : NaN;
        };
        const from = toUtcDay(leaseEndDate);
        const to = toUtcDay(form.requested_lease_end);
        if (Number.isNaN(from) || Number.isNaN(to)) return null;

        const days = Math.round((to - from) / 86400000);

        if (days <= 0) return null;

        return {
            days,
            rate: dailyRent,
            total: days * dailyRent,
            requestedDateStr: form.requested_lease_end,
        };
    };

    const estimate = computeEstimate();

    const receiptUrl = request?.payment_proof_url
        ? (request.payment_proof_url.startsWith('http') 
            ? request.payment_proof_url 
            : `/storage/${request.payment_proof_url}`)
        : null;

    return (
        <>
            {/* ============================================================ */}
            {/* MODAL 1: Submit Stay Extension Request */}
            {/* ============================================================ */}
            {showSubmit && (
                <Modal
                    onClose={() => setShowSubmit(false)}
                    maxWidth="max-w-[480px]"
                >
                    <div className="flex flex-col max-h-[90vh]">
                        <div className="p-4 sm:p-5 pb-4 flex items-center justify-between border-b border-slate-100 shrink-0">
                            <h3 className="text-base sm:text-lg font-bold text-slate-900 pr-4">
                                Submit Stay Extension Request
                            </h3>
                            <button
                                onClick={() => setShowSubmit(false)}
                                className="text-slate-400 hover:text-slate-700 text-lg shrink-0"
                            >
                                <i className="fa-solid fa-xmark"></i>
                            </button>
                        </div>

                        <form
                            onSubmit={handleSubmit}
                            className="flex flex-col flex-1 min-h-0"
                        >
                            <div className="p-4 sm:p-6 overflow-y-auto flex flex-col gap-4 flex-1">
                                <div className="bg-emerald-50 rounded-lg p-3 flex gap-2.5 text-[13px] text-emerald-600 leading-snug">
                                    <i className="fa-regular fa-circle-info mt-0.5"></i>
                                    <span>
                                        Request to extend your lease by
                                        providing the new end date and reason.
                                    </span>
                                </div>

                                <div>
                                    <label className="block text-[12.5px] font-semibold text-slate-700 mb-1.5">
                                        Room Number
                                    </label>
                                    <input
                                        type="text"
                                        value={roomNumber}
                                        readOnly
                                        className="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2.5 text-[13px] text-slate-600 cursor-not-allowed"
                                    />
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label className="block text-[12.5px] font-semibold text-slate-700 mb-1.5">
                                            Current Lease End
                                        </label>
                                        <input
                                            type="text"
                                            value={currentLeaseEnd}
                                            readOnly
                                            className="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2.5 text-[13px] text-slate-600 cursor-not-allowed"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-[12.5px] font-semibold text-slate-700 mb-1.5">
                                            Requested Lease End{" "}
                                            <span className="text-rose-500">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            type="date"
                                            value={form.requested_lease_end}
                                            min={minRequestedDate}
                                            onChange={(e) =>
                                                updateField(
                                                    "requested_lease_end",
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2.5 text-[13px] outline-none focus:border-slate-400"
                                        />
                                        {minRequestedDate && (
                                            <p className="text-[11px] text-slate-400 mt-1">
                                                Must be after{" "}
                                                {currentLeaseEnd ||
                                                    "your current check-out"}
                                                .
                                            </p>
                                        )}
                                    </div>
                                </div>

                                {/* ── SUMMARY OF CHARGES ── */}
                                {estimate && (
                                    <div className="bg-[#f4f7fc] border border-blue-100 rounded-xl p-4 mt-2">
                                        <div className="flex items-center gap-2 text-[14px] font-bold text-slate-800 mb-3">
                                            <i className="fa-solid fa-peso-sign"></i>
                                            Summary of Charges
                                        </div>

                                        <div className="flex justify-between text-[12px] text-slate-700 mb-2">
                                            <span>Room Rate</span>
                                            <strong>{formatMoney(estimate.rate)} / day</strong>
                                        </div>
                                        
                                        <div className="flex justify-between text-[12px] text-slate-700 mb-2">
                                            <span>
                                                {formatMoney(estimate.rate)} × {estimate.days} day{estimate.days === 1 ? '' : 's'}
                                            </span>
                                            <strong>{formatMoney(estimate.total)}</strong>
                                        </div>

                                        <div className="flex justify-between text-[14px] font-extrabold text-slate-900 border-t border-slate-300 pt-2.5 mt-2.5">
                                            <span>Total Charges:</span>
                                            <strong>{formatMoney(estimate.total)}</strong>
                                        </div>
                                        
                                        <div className="flex justify-between text-[12px] text-slate-700 mt-2">
                                            <span>Full Payment:</span>
                                            <strong>{formatMoney(estimate.total)}</strong>
                                        </div>
                                        
                                        <div className="flex justify-between text-[14px] font-extrabold text-slate-900 mt-1.5">
                                            <span>Remaining Balance:</span>
                                            <strong>₱0.00</strong>
                                        </div>
                                    </div>
                                )}

                                {/* ── PAYMENT VERIFICATION REQUIRED ── */}
                                {estimate && (
                                    <div className="bg-amber-50 border border-amber-200 rounded-xl p-4 mt-2">
                                        <div className="flex items-center gap-2 text-[14px] font-bold text-amber-800 mb-2.5">
                                            <i className="fa-solid fa-mobile-screen-button"></i>
                                            Payment Verification Required
                                        </div>
                                        <p className="text-[12px] text-amber-700 mb-3">
                                            Pay via GCash to secure your stay extension
                                        </p>

                                        <div className="flex justify-between text-[12px] mb-1.5">
                                            <span className="text-amber-700">Account Name:</span>
                                            <strong className="text-amber-900">Leah Agujar</strong>
                                        </div>
                                        <div className="flex justify-between text-[12px] mb-3">
                                            <span className="text-amber-700">GCash Number:</span>
                                            <strong className="text-amber-900">0917-123-4567</strong>
                                        </div>

                                        <button
                                            type="button"
                                            onClick={handleCopyGCash}
                                            className="w-full bg-orange-500 hover:bg-orange-600 text-white rounded-lg py-2.5 text-[13px] font-bold flex items-center justify-center gap-2 mb-3 transition"
                                        >
                                            <i className="fa-regular fa-copy"></i>
                                            Copy GCash Number
                                        </button>

                                        <label className="border border-dashed border-amber-300 rounded-lg p-3 flex items-center gap-3 bg-white cursor-pointer mb-2">
                                            <span className="bg-white border border-amber-300 px-3 py-1.5 rounded-md text-[12px] font-bold text-amber-700">
                                                Choose File
                                            </span>
                                            <span className="text-[12px] text-slate-400">
                                                {receipt ? receipt.name : "No file chosen"}
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                onChange={(e) => {
                                                    const file = e.target.files[0] || null;
                                                    if (file) handleReceiptUpload(file);
                                                    else { setReceipt(null); setScan(null); }
                                                }}
                                                className="hidden"
                                            />
                                        </label>

                                        <div className="flex items-center gap-1.5 text-[11px] text-amber-700 mb-3">
                                            <i className="fa-solid fa-arrow-up-from-bracket"></i>
                                            Upload a screenshot of your GCash payment receipt
                                        </div>

                                        <div className="mb-3">
                                            <label className="block text-[12px] font-semibold text-amber-800 mb-1.5">
                                                GCash Reference Number <span className="text-rose-500">*</span>
                                            </label>
                                            <RefNoInput
                                                id="stay-extension-ref-no"
                                                value={referenceNo}
                                                onChange={setReferenceNo}
                                                onBlur={recheckRef}
                                                showRequired={refTouched}
                                                describedBy="stay-extension-receipt-check"
                                                className="border-amber-200"
                                            />
                                            <ReceiptCheck id="stay-extension-receipt-check" scan={scan} loading={ocrLoading} expected={estimate?.total} />
                                        </div>
                                        <div className="bg-amber-100 rounded-lg p-3 flex gap-2 text-[12px] text-amber-900 leading-relaxed">
                                            <i className="fa-solid fa-circle-info mt-0.5"></i>
                                            <span>
                                                <strong>Important:</strong> You must upload your payment proof before submitting your stay extension request. Your payment and request will be reviewed by the admin.
                                            </span>
                                        </div>
                                    </div>
                                )}

                                <div>
                                    <label className="block text-[12.5px] font-semibold text-slate-700 mb-1.5">
                                        Reason{" "}
                                        <span className="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        maxLength={LIMITS.LONG_TEXT} value={form.reason}
                                        onChange={(e) =>
                                            updateField(
                                                "reason",
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Explain why you need to extend your stay..."
                                        className="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2.5 text-[13px] outline-none resize-none h-[90px] focus:border-slate-400"
                                    ></textarea>
                                </div>
                            </div>

                            <div className="p-4 sm:p-5 border-t border-slate-100 flex justify-end items-center gap-3 shrink-0 flex-wrap">
                                <button
                                    type="button"
                                    onClick={() => setShowSubmit(false)}
                                    className="text-slate-600 text-[13px] font-medium px-4 py-2"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={saving}
                                    className="bg-[#001838] hover:bg-[#0d2347] disabled:opacity-50 text-white px-4 py-2.5 rounded-lg text-[13px] font-medium"
                                >
                                    {saving ? "Submitting…" : "Submit Request"}
                                </button>
                            </div>
                        </form>
                    </div>
                </Modal>
            )}

            {/* ============================================================ */}
            {/* MODAL 2: Details */}
            {/* ============================================================ */}
            {showDetails && request && (
                <Modal
                    onClose={() => setShowDetails(false)}
                    maxWidth="max-w-[480px]"
                >
                    <div className="flex flex-col max-h-[90vh]">
                        <div className="p-4 sm:p-5 pb-4 flex items-center justify-between border-b border-slate-100 shrink-0">
                            <div className="flex items-center gap-3 min-w-0 flex-wrap">
                                <h3 className="text-base sm:text-lg font-bold text-slate-900 truncate">
                                    Stay Extension Request
                                </h3>
                                <span
                                    className={`text-[11px] font-semibold px-2.5 py-0.5 rounded-full inline-flex items-center gap-1 shrink-0 ${
                                        request.status === "Pending"
                                            ? "bg-amber-100 text-amber-700"
                                            : request.status === "Approved"
                                              ? "bg-emerald-100 text-emerald-600"
                                              : "bg-rose-100 text-rose-600"
                                    }`}
                                >
                                    <i className="fa-regular fa-clock"></i>{" "}
                                    {request.status}
                                </span>
                            </div>
                            <button
                                onClick={() => setShowDetails(false)}
                                className="text-slate-400 hover:text-slate-700 text-lg shrink-0"
                            >
                                <i className="fa-solid fa-xmark"></i>
                            </button>
                        </div>

                        <div className="p-4 sm:p-6 overflow-y-auto flex flex-col gap-4 flex-1">
                            <div className="text-xs text-slate-400 -mt-1 break-words">
                                {request.ref}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="bg-slate-50 rounded-lg p-3">
                                    <div className="text-[11px] text-slate-400 mb-1">
                                        Tenant
                                    </div>
                                    <div className="text-[13px] font-semibold text-slate-900 break-words">
                                        {request.tenant}
                                    </div>
                                </div>
                                <div className="bg-slate-50 rounded-lg p-3">
                                    <div className="text-[11px] text-slate-400 mb-1">
                                        Room / Bed ID
                                    </div>
                                    <div className="text-[13px] font-semibold text-slate-900 break-words">
                                        {request.room}
                                    </div>
                                </div>
                                <div className="bg-slate-50 rounded-lg p-3">
                                    <div className="text-[11px] text-slate-400 mb-1">
                                        Current Lease End
                                    </div>
                                    <div className="text-[13px] font-semibold text-slate-900 break-words">
                                        {request.current_lease_end}
                                    </div>
                                </div>
                                <div className="bg-slate-50 rounded-lg p-3">
                                    <div className="text-[11px] text-slate-400 mb-1">
                                        Requested Lease End
                                    </div>
                                    <div className="text-[13px] font-semibold text-slate-900 break-words">
                                        {request.requested_lease_end}
                                    </div>
                                </div>
                            </div>

                            <div className="bg-slate-50 rounded-lg p-3 sm:w-1/2">
                                <div className="text-[11px] text-slate-400 mb-1">
                                    Submitted
                                </div>
                                <div className="text-[13px] font-semibold text-slate-900">
                                    {request.submitted}
                                </div>
                            </div>

                            <div className="bg-slate-50 rounded-lg p-3">
                                <div className="text-[11px] text-slate-400 mb-1">
                                    Reason:
                                </div>
                                <div className="text-[13px] text-slate-700 break-words whitespace-pre-wrap">
                                    {request.reason}
                                </div>
                            </div>

                            {/* PAYMENT DETAILS SECTION */}
                            <div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                                <div className="flex items-center justify-between mb-3 border-b border-slate-100 pb-2">
                                    <h4 className="text-[12px] font-bold text-slate-800 flex items-center gap-1.5">
                                        <i className="fa-solid fa-receipt text-slate-400"></i>
                                        Payment Details
                                    </h4>
                                    <span className="text-[11px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-md">
                                        ₱{Number(request.payment_amount || 0).toLocaleString()}
                                    </span>
                                </div>
                                <div className="grid grid-cols-2 gap-3 mb-3">
                                    <div>
                                        <div className="text-[10px] text-slate-400 uppercase font-semibold mb-0.5">GCash Ref No.</div>
                                        <div className="text-[13px] font-bold text-slate-800">{request.payment_reference || "—"}</div>
                                    </div>
                                    <div>
                                        <div className="text-[10px] text-slate-400 uppercase font-semibold mb-0.5">Status</div>
                                        <div className="text-[13px] font-bold text-slate-800">{request.status}</div>
                                    </div>
                                </div>
                                
                                {/* Receipt Image Viewer */}
                                {receiptUrl ? (
                                    <div>
                                        <div className="text-[10px] text-slate-400 uppercase font-semibold mb-1.5">Attached Receipt</div>
                                        <a 
                                            href={receiptUrl} 
                                            target="_blank" 
                                            rel="noopener noreferrer"
                                            className="block relative rounded-lg overflow-hidden border border-slate-200 group"
                                        >
                                            <img 
                                                src={receiptUrl} 
                                                alt="Payment Receipt" 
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

                            {/* Rejection Reason */}
                            {request.status === "Rejected" && request.admin_notes && (
                                <div className="bg-rose-50 border border-rose-200 rounded-xl p-4">
                                    <div className="flex items-center gap-2 text-[13px] font-bold text-rose-800 mb-2">
                                        <i className="fa-regular fa-circle-xmark"></i>
                                        Rejection Reason
                                    </div>
                                    <p className="text-[12px] text-rose-700 leading-relaxed whitespace-pre-wrap">
                                        {request.admin_notes}
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="p-4 sm:p-5 border-t border-slate-100 flex justify-end items-center gap-2 shrink-0 flex-wrap">
                            {request.status === "Pending" && (
                                <button
                                    onClick={openDeleteModal}
                                    disabled={saving}
                                    className="border border-red-300 text-red-500 hover:bg-red-50 disabled:opacity-50 rounded-lg px-3.5 py-2 text-[12.5px] font-medium inline-flex items-center gap-1.5"
                                >
                                    <i className="fa-regular fa-circle-xmark"></i>
                                    Cancel Request
                                </button>
                            )}
                            <button
                                onClick={() => setShowDetails(false)}
                                className="bg-[#001838] hover:bg-[#0d2347] text-white px-4 py-2 rounded-lg text-[12.5px] font-medium"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </Modal>
            )}

            {/* ============================================================ */}
            {/* MODAL 3: Delete / Cancel Confirmation */}
            {/* ============================================================ */}
            {showDelete && deleteTarget && (
                <Modal onClose={closeDeleteModal} maxWidth="max-w-[460px]">
                    <div className="flex flex-col max-h-[90vh]">
                        <div className="p-4 sm:p-5 pb-4 flex items-center justify-between border-b border-slate-100 shrink-0">
                            <h3 className="text-base sm:text-lg font-bold text-slate-900 pr-4">
                                Cancel Stay Extension
                            </h3>
                            <button
                                onClick={closeDeleteModal}
                                disabled={saving}
                                className="text-slate-400 hover:text-slate-700 text-lg disabled:opacity-50 shrink-0"
                            >
                                <i className="fa-solid fa-xmark"></i>
                            </button>
                        </div>

                        <div className="p-4 sm:p-6 text-center overflow-y-auto flex-1">
                            <div className="w-16 h-16 mx-auto rounded-full bg-rose-50 flex items-center justify-center mb-4">
                                <i className="fa-solid fa-trash-can text-rose-500 text-2xl"></i>
                            </div>
                            <h4 className="text-lg font-bold text-slate-900 mb-2">
                                Are you sure?
                            </h4>
                            <p className="text-slate-500 text-[13px] mb-2">
                                You are about to cancel this stay extension
                                request:
                            </p>
                            <p className="text-[13px] text-slate-600 mb-4 break-words">
                                <span className="font-semibold">
                                    {deleteTarget.current_lease_end}
                                </span>
                                <i className="fa-solid fa-arrow-right text-slate-400 text-[10px] mx-2"></i>
                                <span className="font-semibold text-purple-700">
                                    {deleteTarget.requested_lease_end}
                                </span>
                                <span className="text-slate-400 ml-2">
                                    ({deleteTarget.ref})
                                </span>
                            </p>
                            <div className="bg-amber-50 border border-amber-200 rounded-xl p-3 text-left">
                                <p className="text-[12px] text-amber-800 leading-snug">
                                    <i className="fa-solid fa-circle-info mr-1"></i>
                                    This will permanently remove the request.
                                    You will need to submit a new one if you
                                    change your mind.{" "}
                                    <strong>
                                        This action cannot be undone.
                                    </strong>
                                </p>
                            </div>
                        </div>

                        <div className="p-4 sm:p-5 border-t border-slate-100 flex justify-end gap-3 shrink-0 flex-wrap">
                            <button
                                onClick={closeDeleteModal}
                                disabled={saving}
                                className="text-slate-600 text-[13.5px] font-semibold px-4 py-2 disabled:opacity-50"
                            >
                                Keep Request
                            </button>
                            <button
                                onClick={confirmCancel}
                                disabled={saving}
                                className="bg-rose-500 hover:bg-rose-600 disabled:opacity-50 text-white px-5 py-2.5 rounded-lg text-[13.5px] font-semibold inline-flex items-center gap-2 transition"
                            >
                                {saving ? (
                                    <>
                                        <i className="fa-solid fa-spinner fa-spin"></i>
                                        Cancelling…
                                    </>
                                ) : (
                                    <>
                                        <i className="fa-solid fa-ban"></i>
                                        Yes, Cancel
                                    </>
                                )}
                            </button>
                        </div>
                    </div>
                </Modal>
            )}
        </>
    );
}