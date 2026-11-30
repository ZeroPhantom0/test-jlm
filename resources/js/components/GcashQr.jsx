// resources/js/components/GcashQr.jsx
//
// The GCash / InstaPay QR on every tenant payment screen (reservation,
// bill payment, room change, stay extension). Shown at a scannable size on
// a white card, with "Enlarge" (full-screen, for scanning from another phone)
// and "Save QR" (to scan it from the GCash app's gallery on the same phone).
import React, { useEffect, useState } from "react";
import { createPortal } from "react-dom";

export const GCASH_QR_SRC = "/images/gcash-qr.png";

export default function GcashQr({ amount = null, className = "" }) {
    const [zoom, setZoom] = useState(false);

    useEffect(() => {
        if (!zoom) return;
        const onKey = (e) => {
            if (e.key === "Escape") {
                e.stopPropagation(); // close the QR, not the payment modal under it
                setZoom(false);
            }
        };
        window.addEventListener("keydown", onKey, true);
        return () => window.removeEventListener("keydown", onKey, true);
    }, [zoom]);

    const amountLabel =
        amount != null && amount !== "" && !Number.isNaN(Number(String(amount).replace(/,/g, "")))
            ? "₱" + Number(String(amount).replace(/,/g, "")).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : null;

    return (
        <div className={`rounded-xl border border-slate-200 bg-white p-3 sm:p-4 ${className}`}>
            <div className="flex flex-col sm:flex-row items-center gap-3 sm:gap-4">
                <button
                    type="button"
                    onClick={() => setZoom(true)}
                    className="shrink-0 rounded-xl overflow-hidden ring-1 ring-slate-200 hover:ring-blue-300 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                    aria-label="Enlarge GCash QR code"
                >
                    <img
                        src={GCASH_QR_SRC}
                        alt="GCash / InstaPay QR code for Leah A."
                        width="436"
                        height="543"
                        className="block w-[180px] sm:w-[160px] h-auto"
                        style={{ imageRendering: "crisp-edges" }}
                    />
                </button>

                <div className="min-w-0 flex-1 text-center sm:text-left">
                    <p className="text-[13px] font-bold text-slate-900 flex items-center justify-center sm:justify-start gap-1.5">
                        <i className="fa-solid fa-qrcode text-blue-600" aria-hidden="true"></i>
                        Scan to pay
                    </p>
                    <ol className="mt-1.5 space-y-1 text-[12px] text-slate-600 leading-snug text-left inline-block sm:block">
                        <li>1. Open GCash and tap <strong className="text-slate-800">QR</strong>.</li>
                        <li>
                            2. Scan this code and send{" "}
                            {amountLabel ? <strong className="text-slate-900 tabular-nums">exactly {amountLabel}</strong> : "the exact amount due"}.
                        </li>
                        <li>3. Screenshot the receipt and upload it below.</li>
                    </ol>
                    <div className="mt-2.5 flex flex-wrap justify-center sm:justify-start gap-2">
                        <button
                            type="button"
                            onClick={() => setZoom(true)}
                            className="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[12px] font-semibold text-slate-700 transition"
                        >
                            <i className="fa-solid fa-up-right-and-down-left-from-center text-[11px]" aria-hidden="true"></i>
                            Enlarge
                        </button>
                        <a
                            href={GCASH_QR_SRC}
                            download="JLM-Cozy-Cabin-GCash-QR.png"
                            className="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[12px] font-semibold text-slate-700 transition"
                        >
                            <i className="fa-solid fa-download text-[11px]" aria-hidden="true"></i>
                            Save QR
                        </a>
                    </div>
                </div>
            </div>

            {zoom &&
                createPortal(
                    <div
                        className="fixed inset-0 z-[4000] bg-slate-900/80 backdrop-blur-sm flex items-center justify-center p-4"
                        role="dialog"
                        aria-modal="true"
                        aria-label="GCash QR code"
                        onClick={() => setZoom(false)}
                    >
                        <div className="relative flex flex-col items-center" onClick={(e) => e.stopPropagation()}>
                            <button
                                type="button"
                                onClick={() => setZoom(false)}
                                autoFocus
                                aria-label="Close"
                                className="absolute -top-3 -right-3 w-9 h-9 rounded-full bg-white text-slate-700 shadow-lg flex items-center justify-center hover:bg-slate-100"
                            >
                                <i className="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                            <img
                                src={GCASH_QR_SRC}
                                alt="GCash / InstaPay QR code for Leah A."
                                className="block w-auto h-auto max-w-[min(92vw,436px)] max-h-[78vh] rounded-2xl shadow-2xl bg-white"
                            />
                            {amountLabel && (
                                <p className="mt-3 px-4 py-1.5 rounded-full bg-white text-[13px] font-bold text-slate-900 shadow">
                                    Send exactly <span className="tabular-nums">{amountLabel}</span>
                                </p>
                            )}
                        </div>
                    </div>,
                    document.body,
                )}
        </div>
    );
}
