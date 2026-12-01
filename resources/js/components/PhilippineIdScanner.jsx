// resources/js/components/PhilippineIdScanner.jsx
import React, { useCallback, useEffect, useId, useRef, useState } from 'react';
import axios from 'axios';

/**
 * Philippine ID scanner:
 *   • camera (getUserMedia) with a card-shaped guide, or a photo upload
 *   • National ID only: the PhilSys QR code, read with html5-qrcode
 *   • POSTs { id_type, qr_data, image } (image max 1600 px, under 1 MB); the
 *     server reads the card with OCR.space and checks the ID number format,
 *     issuer markings and name
 *   • only if OCR.space cannot be reached (answer's ocr_source !== 'server')
 *     is the text read here with tesseract.js and sent as raw_text
 *
 * Props:
 *  - idType                 one of the onboarding ID types ('passport', 'sss', …)
 *  - onVerified(result, file)  called after every check, whatever the outcome:
 *        result = { valid, status: 'verified'|'pending_review'|'failed',
 *                   extracted_id_number, extracted_name, message }
 *        file   = the captured card image; submit it as id_front so the
 *                 server can match it to this result (only a 'verified'
 *                 result is accepted by onboarding)
 *  - endpoint               defaults to /api/id-verification/verify
 *
 * The first scan downloads the OCR engine and English data (a few MB,
 * cached by the browser afterwards).
 */

const CARD_RATIO = 85.6 / 54;      // ISO ID-1 card: every PH ID except the passport page
const OCR_WIDTH  = 1800;           // tesseract reads small print best around this size
const MAX_UPLOAD_EDGE = 2400;      // working copy for the in-browser fallback OCR
const SEND_EDGE  = 1600;           // photo sent to the server (OCR.space)
const SEND_BYTES = 950 * 1024;     // OCR.space free plan: 1 MB per file

const STATUS_UI = {
    verified:       { icon: 'bi-patch-check-fill',       title: 'ID verified' },
    pending_review: { icon: 'bi-exclamation-circle-fill', title: 'Not verified yet' },
    failed:         { icon: 'bi-exclamation-triangle-fill', title: 'Could not verify' },
};

const OCR_STEPS = {
    'loading tesseract core':        'Loading text reader…',
    'loading language traineddata':  'Loading language data…',
    'initializing api':              'Starting text reader…',
    'recognizing text':              'Reading your ID…',
};

/** Guide box as fractions of the video frame, sized like an ID card. */
function guideFor(videoRatio) {
    let w = 0.86;
    let h = (w * videoRatio) / CARD_RATIO;
    if (h > 0.8) {
        h = 0.8;
        w = (h * CARD_RATIO) / videoRatio;
    }
    return { w, h };
}

function canvasToFile(canvas, name, quality = 0.92) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) => (blob ? resolve(new File([blob], name, { type: 'image/jpeg' })) : reject(new Error('capture'))),
            'image/jpeg',
            quality,
        );
    });
}

/**
 * The photo that is sent (and later submitted as id_front): max 1600 px and
 * under ~950 KB, so OCR.space's free plan accepts it and answers fast.
 */
async function uploadFile(canvas, name) {
    let edge = SEND_EDGE;
    let file = null;
    for (let attempt = 0; attempt < 4; attempt++) {
        const scale = Math.min(1, edge / Math.max(canvas.width, canvas.height));
        const out = document.createElement('canvas');
        out.width = Math.round(canvas.width * scale);
        out.height = Math.round(canvas.height * scale);
        out.getContext('2d').drawImage(canvas, 0, 0, out.width, out.height);
        file = await canvasToFile(out, name, 0.88);
        if (file.size <= SEND_BYTES) return file;
        edge = Math.round(edge * 0.8);
    }
    return file;
}

/** Larger, greyscale, higher-contrast copy for OCR. */
function prepareForOcr(source) {
    const scale = OCR_WIDTH / source.width;
    const canvas = document.createElement('canvas');
    canvas.width = OCR_WIDTH;
    canvas.height = Math.round(source.height * scale);
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);

    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const px = img.data;
    for (let i = 0; i < px.length; i += 4) {
        const lum = 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2];
        const v = Math.max(0, Math.min(255, (lum - 128) * 1.5 + 128));
        px[i] = px[i + 1] = px[i + 2] = v;
    }
    ctx.putImageData(img, 0, 0);
    return canvas;
}

/** The canvas turned by 90 or 270 degrees. */
function rotate(source, degrees) {
    const canvas = document.createElement('canvas');
    canvas.width = source.height;
    canvas.height = source.width;
    const ctx = canvas.getContext('2d');
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((degrees * Math.PI) / 180);
    ctx.drawImage(source, -source.width / 2, -source.height / 2);
    return canvas;
}

function errorMessage(err) {
    const status = err?.response?.status;
    if (status === 422) {
        const errors = err.response.data?.errors || {};
        return Object.values(errors).flat()[0] || 'Please check the photo and try again.';
    }
    if (status === 429) return 'Too many attempts. Please wait a minute and try again.';
    if (status === 419) return 'Your session expired. Please refresh the page.';
    return 'Could not check your ID right now. Please try again.';
}

/** No answer, a timeout or a 5xx: the server failed, not the photo. */
function isServerTrouble(err) {
    const status = err?.response?.status;
    return !status || status >= 500;
}

export default function PhilippineIdScanner({ idType, onVerified, endpoint = '/api/id-verification/verify' }) {
    const [view, setView]         = useState('idle');   // idle | camera | qr | working | result
    const [step, setStep]         = useState({ label: '', pct: 0 });
    const [result, setResult]     = useState(null);
    const [error, setError]       = useState(null);
    const [preview, setPreview]   = useState(null);
    const [qrData, setQrData]     = useState(null);
    const [videoRatio, setVideoRatio] = useState(16 / 9);
    const [torchSupported, setTorchSupported] = useState(false);
    const [torchOn, setTorchOn]   = useState(false);

    const videoRef    = useRef(null);
    const streamRef   = useRef(null);
    const uploadRef   = useRef(null);
    const workerRef   = useRef(null);
    const qrRef       = useRef(null);
    const lastScanRef = useRef(null);   // { file, text } of the latest photo
    const onVerifiedRef = useRef(onVerified);
    onVerifiedRef.current = onVerified;

    const uid       = useId().replace(/[^a-zA-Z0-9]/g, '');
    const qrLiveId  = `idqr-live-${uid}`;
    const qrFileId  = `idqr-file-${uid}`;
    const isNational = idType === 'national-id';
    const guide = guideFor(videoRatio);

    // ── camera ──────────────────────────────────────────────
    const stopCamera = useCallback(() => {
        streamRef.current?.getTracks().forEach((t) => t.stop());
        streamRef.current = null;
        setTorchSupported(false);
        setTorchOn(false);
    }, []);

    // Flash: only phones whose browser exposes the "torch" capability (Chrome on Android, recent iOS Safari)
    const toggleTorch = async () => {
        const track = streamRef.current?.getVideoTracks()[0];
        if (!track) return;
        const next = !torchOn;
        try {
            await track.applyConstraints({ advanced: [{ torch: next }] });
            setTorchOn(next);
        } catch (_) {
            setTorchSupported(false);
            setError('This camera\'s flash cannot be turned on from the browser.');
        }
    };

    const stopQr = useCallback(async () => {
        const scanner = qrRef.current;
        qrRef.current = null;
        if (scanner?.isScanning) {
            try { await scanner.stop(); } catch (_) {}
        }
    }, []);

    const startCamera = async () => {
        setError(null);
        await stopQr();
        if (!navigator.mediaDevices?.getUserMedia) {
            setError('This browser cannot open the camera. Upload a photo of your ID instead.');
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                audio: false,
            });
            streamRef.current = stream;
            const track = stream.getVideoTracks()[0];
            setTorchSupported(Boolean(track?.getCapabilities?.()?.torch));
            setTorchOn(false);
            setView('camera');
        } catch (err) {
            setError(
                err?.name === 'NotAllowedError' ? 'Camera permission was denied. Upload a photo of your ID instead.' :
                err?.name === 'NotFoundError'   ? 'No camera found. Upload a photo of your ID instead.' :
                'Could not open the camera. Upload a photo of your ID instead.',
            );
        }
    };

    // Attach the stream once the <video> exists
    useEffect(() => {
        if (view !== 'camera' || !videoRef.current || !streamRef.current) return;
        const video = videoRef.current;
        video.srcObject = streamRef.current;
        video.play().catch(() => {});
    }, [view]);

    // ── OCR + server check ─────────────────────────────────
    const getWorker = async () => {
        if (!workerRef.current) {
            workerRef.current = (async () => {
                const { createWorker } = await import('tesseract.js');
                return createWorker('eng', 1, {
                    logger: (m) => setStep({ label: OCR_STEPS[m.status] || 'Preparing…', pct: Math.round((m.progress || 0) * 100) }),
                });
            })();
            workerRef.current.catch(() => { workerRef.current = null; });
        }
        return workerRef.current;
    };

    const readQrFromImage = async (file) => {
        try {
            const { Html5Qrcode } = await import('html5-qrcode');
            return await new Html5Qrcode(qrFileId, false).scanFile(file, false);
        } catch (_) {
            return null; // no readable QR in the photo: fine, OCR still counts
        }
    };

    const check = useCallback(async (file, text, type, qr) => {
        const form = new FormData();
        form.append('id_type', type);
        form.append('raw_text', text || '');
        if (qr) form.append('qr_data', qr);
        form.append('image', file);
        const { data } = await axios.post(endpoint, form, { headers: { Accept: 'application/json' }, timeout: 45000 });
        return data;
    }, [endpoint]);

    /**
     * Check the scan; if it does not pass, read the photo again turned 90°
     * both ways (many IDs print the name or number sideways) and check
     * once more with all the text. The rotated text is kept for re-checks.
     */
    const verify = useCallback(async (scan, type, qr) => {
        setView('working');
        setStep({ label: 'Checking your ID…', pct: 100 });
        setError(null);

        try {
            let data = await check(scan.file, scan.text, type, qr);

            // The server already read the photo upright and sideways
            if (data.status !== 'verified' && scan.canvas && data.ocr_source !== 'server') {
                if (scan.rotatedText == null) {
                    const worker = await getWorker();
                    const parts = [];
                    for (const deg of [90, 270]) {
                        setStep({ label: 'Reading sideways text…', pct: 0 });
                        const { data: ocr } = await worker.recognize(prepareForOcr(rotate(scan.canvas, deg)));
                        parts.push(ocr.text);
                    }
                    scan.rotatedText = parts.join('\n');
                }
                setStep({ label: 'Checking your ID…', pct: 100 });
                data = await check(scan.file, `${scan.text}\n${scan.rotatedText}`, type, qr);
            }

            const file = scan.file;
            setResult(data);
            setView('result');
            onVerifiedRef.current?.(data, file);
        } catch (err) {
            setError(errorMessage(err));
            setView(lastScanRef.current ? 'result' : 'idle');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [check]);

    const processImage = async (canvas) => {
        setView('working');
        setResult(null);
        setError(null);
        setStep({ label: 'Preparing…', pct: 0 });

        try {
            const file = await uploadFile(canvas, `${idType}-front.jpg`);
            setPreview((old) => {
                if (old) URL.revokeObjectURL(old);
                return URL.createObjectURL(file);
            });

            let qr = qrData;
            if (isNational && !qr) {
                qr = await readQrFromImage(file);
                if (qr) setQrData(qr);
            }

            // 1. The server reads the photo with OCR.space
            setStep({ label: 'Reading your ID…', pct: 60 });
            let first = null;
            try {
                first = await check(file, '', idType, qr);
            } catch (err) {
                // 422 / 419 / 429 are real answers; a 5xx, timeout or network
                // error means the server could not read it: read it here instead
                if (!isServerTrouble(err)) {
                    setError(errorMessage(err));
                    setView(lastScanRef.current ? 'result' : 'idle');
                    return;
                }
            }
            if (first?.ocr_source === 'server') {
                lastScanRef.current = { file, canvas: null, text: '', rotatedText: null };
                setResult(first);
                setView('result');
                onVerifiedRef.current?.(first, file);
                return;
            }

            // 2. OCR.space unreachable: read the text here in the browser instead
            const worker = await getWorker();
            const { data } = await worker.recognize(prepareForOcr(canvas));

            lastScanRef.current = { file, canvas, text: data.text, rotatedText: null };
            await verify(lastScanRef.current, idType, qr);
        } catch (_) {
            setError('Could not read the photo. Please try again.');
            setView('idle');
        }
    };

    const capture = async () => {
        const video = videoRef.current;
        if (!video?.videoWidth) return;
        const vw = video.videoWidth;
        const vh = video.videoHeight;

        // Crop to the guide box, plus a small margin for a slightly-off card
        const cw = Math.min(vw, guide.w * vw * 1.06);
        const ch = Math.min(vh, guide.h * vh * 1.06);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(cw);
        canvas.height = Math.round(ch);
        canvas.getContext('2d').drawImage(video, (vw - cw) / 2, (vh - ch) / 2, cw, ch, 0, 0, cw, ch);

        stopCamera();
        await processImage(canvas);
    };

    const onUpload = async (e) => {
        const picked = e.target.files?.[0];
        e.target.value = '';
        if (!picked) return;
        if (!picked.type.startsWith('image/')) {
            setError('Please choose a photo (JPG or PNG).');
            return;
        }
        try {
            // Re-encode: smaller upload, and strips EXIF data such as GPS location
            const bitmap = await createImageBitmap(picked, { imageOrientation: 'from-image' });
            const scale = Math.min(1, MAX_UPLOAD_EDGE / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();
            await processImage(canvas);
        } catch (_) {
            setError('This photo could not be opened. Try a JPG or PNG.');
        }
    };

    // ── National ID: live QR scan ──────────────────────────
    const startQr = async () => {
        setError(null);
        stopCamera();
        setView('qr');
        try {
            const { Html5Qrcode } = await import('html5-qrcode');
            const scanner = new Html5Qrcode(qrLiveId, false);
            qrRef.current = scanner;
            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: (w, h) => { const s = Math.floor(Math.min(w, h) * 0.75); return { width: s, height: s }; } },
                async (decoded) => {
                    await stopQr();
                    setQrData(decoded);
                    if (lastScanRef.current) {
                        await verify(lastScanRef.current, idType, decoded);
                    } else {
                        setView('idle');
                    }
                },
                () => {}, // a frame without a QR code: keep looking
            );
        } catch (_) {
            await stopQr();
            setError('Could not open the camera for QR scanning.');
            setView(lastScanRef.current ? 'result' : 'idle');
        }
    };

    const cancelLive = async () => {
        stopCamera();
        await stopQr();
        setView(lastScanRef.current ? 'result' : 'idle');
    };

    // ID type changed after a scan: re-check the same photo, no retake needed
    const typeRef = useRef(idType);
    useEffect(() => {
        if (typeRef.current === idType) return;
        typeRef.current = idType;
        if (idType !== 'national-id') setQrData(null);
        if (idType && lastScanRef.current) {
            verify(lastScanRef.current, idType, idType === 'national-id' ? qrData : null);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [idType]);

    // Release camera, OCR worker and preview on unmount
    useEffect(() => () => {
        stopCamera();
        stopQr();
        workerRef.current?.then((w) => w.terminate()).catch(() => {});
    }, [stopCamera, stopQr]);
    useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

    // ── render ─────────────────────────────────────────────
    if (!idType) {
        return (
            <div className="id-scanner id-scanner--empty">
                <i className="bi bi-person-vcard"></i>
                <span>Choose your ID type above to start scanning.</span>
            </div>
        );
    }

    const ui = result ? STATUS_UI[result.status] : null;

    return (
        <div className="id-scanner">
            {/* html5-qrcode needs an element to decode uploaded files into */}
            <div id={qrFileId} hidden />

            {view === 'camera' && (
                <div className="id-scanner__stage" style={{ aspectRatio: videoRatio }}>
                    <video
                        ref={videoRef}
                        playsInline
                        muted
                        onLoadedMetadata={(e) => {
                            const v = e.currentTarget;
                            if (v.videoWidth && v.videoHeight) setVideoRatio(v.videoWidth / v.videoHeight);
                        }}
                    />
                    <div
                        className="id-scanner__guide"
                        style={{ width: `${guide.w * 100}%`, height: `${guide.h * 100}%` }}
                    >
                        <span>Fit the front of your ID inside the frame</span>
                    </div>
                </div>
            )}

            {view === 'qr' && (
                <div className="id-scanner__stage id-scanner__stage--qr">
                    <div id={qrLiveId} />
                    <p className="id-scanner__hint">Point the camera at the QR code of your National ID or ePhilID.</p>
                </div>
            )}

            {view === 'working' && (
                <div className="id-scanner__working">
                    {preview && <img src={preview} alt="Captured ID" />}
                    <div className="id-scanner__bar"><div style={{ width: `${step.pct}%` }} /></div>
                    <span>{step.label}</span>
                </div>
            )}

            {view === 'result' && result && (
                <div className={`id-scanner__result is-${result.status}`}>
                    {preview && <img src={preview} alt="Captured ID" />}
                    <div>
                        <strong><i className={`bi ${ui.icon}`}></i> {ui.title}</strong>
                        <p>{result.message}</p>
                        {(result.extracted_id_number || result.extracted_name) && (
                            <dl>
                                {result.extracted_name && (<><dt>Name</dt><dd>{result.extracted_name}</dd></>)}
                                {result.extracted_id_number && (<><dt>ID no.</dt><dd>{result.extracted_id_number}</dd></>)}
                            </dl>
                        )}
                    </div>
                </div>
            )}

            {view === 'idle' && (
                <div className="id-scanner__intro">
                    <i className="bi bi-person-vcard"></i>
                    <strong>Scan the front of your ID</strong>
                    <span>Place it on a plain, dark surface in good light, with the card filling the frame and no glare.</span>
                </div>
            )}

            {isNational && qrData && view !== 'qr' && (
                <p className="id-scanner__qr-ok"><i className="bi bi-qr-code"></i> QR code read</p>
            )}

            {error && <p className="id-scanner__error"><i className="bi bi-exclamation-circle"></i> {error}</p>}

            <div className="id-scanner__actions">
                {view === 'camera' && (
                    <>
                        <button type="button" className="id-scanner__btn is-primary" onClick={capture}>
                            <i className="bi bi-camera"></i> Capture
                        </button>
                        {torchSupported && (
                            <button
                                type="button"
                                className={`id-scanner__btn${torchOn ? ' is-active' : ''}`}
                                onClick={toggleTorch}
                                aria-pressed={torchOn}
                            >
                                <i className={`bi ${torchOn ? 'bi-lightning-charge-fill' : 'bi-lightning-charge'}`}></i> {torchOn ? 'Flash on' : 'Flash'}
                            </button>
                        )}
                        <button type="button" className="id-scanner__btn" onClick={cancelLive}>Cancel</button>
                    </>
                )}

                {view === 'qr' && (
                    <button type="button" className="id-scanner__btn" onClick={cancelLive}>Cancel</button>
                )}

                {(view === 'idle' || view === 'result') && (
                    <>
                        <button type="button" className="id-scanner__btn is-primary" onClick={startCamera}>
                            <i className="bi bi-camera"></i> {result ? 'Retake' : 'Use camera'}
                        </button>
                        <button type="button" className="id-scanner__btn" onClick={() => uploadRef.current?.click()}>
                            <i className="bi bi-upload"></i> Upload photo
                        </button>
                        {isNational && (
                            <button type="button" className="id-scanner__btn" onClick={startQr}>
                                <i className="bi bi-qr-code-scan"></i> {qrData ? 'Rescan QR' : 'Scan QR code'}
                            </button>
                        )}
                    </>
                )}
            </div>

            <input ref={uploadRef} type="file" accept="image/png,image/jpeg,image/webp" hidden onChange={onUpload} />
        </div>
    );
}
