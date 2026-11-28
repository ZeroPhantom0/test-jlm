// resources/js/Pages/Onboarding/IdentityVerification.jsx
import React, { useState, useEffect, useRef, useCallback } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { UploadChoiceModal } from './PersonalInformation';
import CameraCaptureModal from '../../components/CameraCaptureModal';
import PhilippineIdScanner from '../../components/PhilippineIdScanner';
import TermsModal from '../Auth/Modals/TermsModal';
import PrivacyModal from '../Auth/Modals/PrivacyModal';

const DRAFT_KEY = 'jlm_onboarding_identity_draft';

const isMobile = () =>
    typeof navigator !== 'undefined' &&
    /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);

export default function IdentityVerification({ identity, pendingSignup = false }) {
    let initialDraft = {};
    try {
        const raw = localStorage.getItem(DRAFT_KEY);
        if (raw) initialDraft = JSON.parse(raw) || {};
    } catch (_) {}

    const initial = {
        // Always starts at "Choose ID Type": the ID has to be scanned again on
        // every visit, so restoring an old choice would only confuse
        id_type:                '',
        id_front:               null,
        id_back:                null,
        verification_agreement: initialDraft.verification_agreement ?? false,
    };

    const { data, setData, post, processing, errors } = useForm(initial);

    const [scanResult, setScanResult] = useState(null);
    const [backPreview, setBackPreview] = useState(
        identity?.id_back ? `/storage/${identity.id_back}` : null
    );
    const [choiceTarget, setChoiceTarget] = useState(null);
    const [cameraTarget, setCameraTarget] = useState(null);
    const [showTerms, setShowTerms]     = useState(false);
    const [showPrivacy, setShowPrivacy] = useState(false);

    const backCameraRef   = useRef(null);
    const backGalleryRef  = useRef(null);

    useEffect(() => {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({ verification_agreement: data.verification_agreement }));
        } catch (_) {}
    }, [data.verification_agreement]);

    useEffect(() => {
        return () => {
            if (backPreview && backPreview.startsWith('blob:')) URL.revokeObjectURL(backPreview);
        };
    }, [backPreview]);

    // Only a verified ID can be submitted; any other result clears the photo
    const handleVerified = useCallback((result, file) => {
        setScanResult(result);
        setData('id_front', result?.status === 'verified' ? file : null);
    }, [setData]);

    const idVerified = scanResult?.status === 'verified' && !!data.id_front;
    // Selfie holding the ID is required: a new one, or the one already on file
    const hasSelfie = !!data.id_back || !!identity?.id_back;
    const canSubmit = idVerified && hasSelfie;
    const [selfieMissing, setSelfieMissing] = useState(false);

    const handleBackSelected = useCallback((file) => {
        if (!file) return;
        setData('id_back', file);
        setSelfieMissing(false);
        if (backPreview && backPreview.startsWith('blob:')) URL.revokeObjectURL(backPreview);
        setBackPreview(URL.createObjectURL(file));
    }, [backPreview, setData]);

    const removeBack = () => {
        setData('id_back', null);
        if (backPreview && backPreview.startsWith('blob:')) URL.revokeObjectURL(backPreview);
        setBackPreview(null);
    };

    const openChooser  = (target) => setChoiceTarget(target);
    const closeChooser = () => setChoiceTarget(null);

    const runCamera = () => {
        const target = choiceTarget;
        closeChooser();
        setTimeout(() => {
            if (target === 'back') {
                if (isMobile()) backCameraRef.current?.click();
                else setCameraTarget('back');
            }
        }, 60);
    };

    const runGallery = () => {
        const target = choiceTarget;
        closeChooser();
        setTimeout(() => {
            if (target === 'back') backGalleryRef.current?.click();
        }, 60);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!hasSelfie) setSelfieMissing(true);
        if (!canSubmit) return;
        post('/identity-verification', {
            forceFormData: true,
            onSuccess: () => {
                try { localStorage.removeItem(DRAFT_KEY); } catch (_) {}
            },
        });
    };

    const goBackToPersonal = (e) => {
        e.preventDefault();
        router.get('/personal-information');
    };

    const openTerms = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setShowTerms(true);
    };

    const openPrivacy = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setShowPrivacy(true);
    };

    return (
        <div className="identity-page">
            <Head title="Identity Verification | JLM Cozy Cabin" />

            {choiceTarget && (
                <UploadChoiceModal
                    title="Upload ID (Back / Selfie)"
                    onCamera={runCamera}
                    onGallery={runGallery}
                    onClose={closeChooser}
                />
            )}

            {cameraTarget && (
                <CameraCaptureModal
                    onCapture={(file) => {
                        const target = cameraTarget;
                        setCameraTarget(null);
                        if (target === 'back') handleBackSelected(file);
                    }}
                    onClose={() => setCameraTarget(null)}
                />
            )}

            <TermsModal
                isOpen={showTerms}
                onClose={() => setShowTerms(false)}
                onConfirm={() => {
                    setData('verification_agreement', true);
                    setShowTerms(false);
                }}
            />

            <PrivacyModal
                isOpen={showPrivacy}
                onClose={() => setShowPrivacy(false)}
            />

            <div className="identity-container">
                {/* LEFT */}
                <div className="identity-left">
                    <div className="identity-brand">
                        <div className="identity-logo">
                            <img src="/images/jlm-logo.png" alt="JLM Cozy Cabin Logo" />
                        </div>
                        <div>
                            <strong>JLM Cozy Cabin</strong>
                            <span>Complete Your Profile</span>
                        </div>
                    </div>

                    <div className="identity-intro">
                        <h1>Almost There!</h1>
                        <p>
                            Complete your profile to access your tenant
                            portal and start managing your rental
                            experience.
                        </p>

                        <div className="identity-step completed">
                            <div className="step-icon"><i className="bi bi-check"></i></div>
                            <div className="step-content">
                                <strong>Step 1</strong>
                                <span>Personal Information</span>
                            </div>
                        </div>

                        <div className="identity-step active">
                            <div className="step-icon"><i className="bi bi-file-earmark-text"></i></div>
                            <div className="step-content">
                                <strong>Step 2</strong>
                                <span>Identity Verification</span>
                            </div>
                        </div>
                    </div>

                    <div className="identity-help">
                        <div className="help-line"></div>
                        <p>Need help? Contact us at <strong>support@jlmcozycabin.ph</strong></p>
                    </div>
                </div>

                {/* RIGHT */}
                <div className="identity-right">
                    <form className="identity-form-container" onSubmit={handleSubmit}>
                        <h2>Identity Verification</h2>
                        <p className="identity-subtitle">
                            Upload a valid government-issued ID for verification
                        </p>

                        {/* ID TYPE */}
                        <div className="identity-form-group">
                            <label htmlFor="idType">
                                Valid ID Type *
                            </label>
                            <div className="identity-select-wrapper">
                                <select
                                    id="idType"
                                    name="id_type"
                                    value={data.id_type}
                                    onChange={(e) => setData('id_type', e.target.value)}
                                    required
                                >
                                    <option value="" disabled>Choose ID Type</option>
                                    <option value="passport">Passport</option>
                                    <option value="drivers-license">Driver's License</option>
                                    <option value="national-id">National ID</option>
                                    <option value="sss">SSS ID</option>
                                    <option value="philhealth">PhilHealth ID</option>
                                    <option value="umid">UMID</option>
                                    <option value="postal-id">Postal ID</option>
                                    <option value="student-id">Student ID</option>
                                    <option value="voter-id">Voter's ID</option>
                                </select>
                                <i className="bi bi-chevron-down"></i>
                            </div>
                            {errors.id_type && <p style={{ color: '#e11d48', fontSize: 12, marginTop: 6 }}>{errors.id_type}</p>}
                        </div>

                        {/* ID FRONT — scanned and checked on the spot */}
                        <div className="identity-form-group">
                            <label>Scan Your Valid ID (Front) *</label>
                            <PhilippineIdScanner idType={data.id_type} onVerified={handleVerified} />
                            {scanResult && !idVerified && (
                                <p style={{ fontSize: 12.5, color: '#e11d48', marginTop: 8 }}>
                                    Your ID must be verified before you can continue. Retake the photo, or choose a different ID.
                                </p>
                            )}
                            {errors.id_front && <p style={{ color: '#e11d48', fontSize: 12, marginTop: 6 }}>{errors.id_front}</p>}
                        </div>

                        {/* SELFIE WITH ID (required, kept for admins) */}
                        <div className="identity-form-group">
                            <label id="selfie-label">Upload a Selfie with the ID *</label>
                            <button
                                type="button"
                                className="upload-box"
                                onClick={() => openChooser('back')}
                                aria-labelledby="selfie-label"
                                aria-invalid={selfieMissing || !!errors.id_back}
                                aria-describedby={selfieMissing || errors.id_back ? 'selfie-error' : undefined}
                                style={selfieMissing || errors.id_back ? { borderColor: '#e11d48' } : undefined}
                            >
                                {backPreview ? (
                                    <img src={backPreview} alt="Selfie with ID preview" className="upload-preview-img" />
                                ) : (
                                    <>
                                        <i className="bi bi-person-bounding-box"></i>
                                        <strong>Take or upload a selfie holding your ID</strong>
                                        <span>Hold your ID next to your face, both clearly visible. PNG, JPG, JPEG up to 10MB</span>
                                    </>
                                )}
                            </button>

                            <input
                                ref={backCameraRef}
                                type="file"
                                accept="image/*"
                                capture="user"
                                hidden
                                onChange={(e) => { handleBackSelected(e.target.files?.[0]); e.target.value = ''; }}
                            />
                            <input
                                ref={backGalleryRef}
                                type="file"
                                accept=".png,.jpg,.jpeg,image/*"
                                hidden
                                onChange={(e) => { handleBackSelected(e.target.files?.[0]); e.target.value = ''; }}
                            />

                            {data.id_back && (
                                <p className="upload-filename" style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                                    <i className="bi bi-check-circle-fill"></i> Selfie added
                                    <button
                                        type="button"
                                        className="link-button"
                                        onClick={removeBack}
                                        style={{ marginLeft: 'auto', color: '#e11d48' }}
                                    >
                                        Remove
                                    </button>
                                </p>
                            )}
                            {(errors.id_back || selfieMissing) && (
                                <p id="selfie-error" style={{ color: '#e11d48', fontSize: 12, marginTop: 6 }}>
                                    {errors.id_back || 'Please upload a selfie of you holding your ID.'}
                                </p>
                            )}
                        </div>

                        {/* SECURITY NOTICE */}
                        <div className="security-notice">
                            <i className="bi bi-exclamation-circle"></i>
                            <p>
                                Your ID photo is read securely to check it. Once it is verified,
                                we keep only your encrypted ID number, not the ID photo.
                                Your selfie with the ID is kept securely so our staff can
                                confirm the ID is yours. We never share either with third parties.
                            </p>
                        </div>

                        {/* AGREEMENT */}
                        <label className="verification-agreement">
                            <input
                                type="checkbox"
                                name="verification_agreement"
                                checked={data.verification_agreement}
                                onChange={(e) => setData('verification_agreement', e.target.checked)}
                            />
                            <span>
                                I agree to the{' '}
                                <button
                                    type="button"
                                    className="link-button"
                                    onClick={openTerms}
                                >
                                    Terms and Conditions
                                </button>{' '}
                                and{' '}
                                <button
                                    type="button"
                                    className="link-button"
                                    onClick={openPrivacy}
                                >
                                    Privacy Policy
                                </button>
                                . I understand that my information will be used for
                                verification purposes only.
                            </span>
                        </label>
                        {errors.verification_agreement && <p style={{ color: '#e11d48', fontSize: 12, marginTop: 6 }}>{errors.verification_agreement}</p>}

                        {/* ACTIONS */}
                        {pendingSignup && (
                            <p style={{ fontSize: 12.5, color: '#64748b', margin: '0 0 12px', display: 'flex', gap: 8, alignItems: 'flex-start' }}>
                                <i className="bi bi-info-circle" style={{ marginTop: 1 }}></i>
                                <span>Last step — your account is created when you submit this form.</span>
                            </p>
                        )}

                        <div className="identity-actions">
                            <button
                                type="button"
                                className="previous-step-btn"
                                onClick={goBackToPersonal}
                            >
                                <i className="bi bi-chevron-left"></i>
                                Previous Step
                            </button>
                            <button
                                type="submit"
                                className="submit-finish-btn"
                                disabled={processing || !idVerified}
                                title={!idVerified ? 'Scan and verify your ID first' : !hasSelfie ? 'Upload a selfie with your ID first' : undefined}
                                style={{
                                    opacity: processing || !canSubmit ? 0.55 : 1,
                                    cursor: processing ? 'wait' : canSubmit ? 'pointer' : 'not-allowed',
                                }}
                            >
                                {processing
                                    ? (pendingSignup ? 'Creating your account...' : 'Uploading...')
                                    : (pendingSignup ? 'Create my account' : 'Submit & Finish')}
                                <i className="bi bi-check"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}