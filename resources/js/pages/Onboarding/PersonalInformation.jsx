// resources/js/Pages/Onboarding/PersonalInformation.jsx
import React, { useState, useEffect, useRef, useCallback } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import CameraCaptureModal from '../../components/CameraCaptureModal';
import { LIMITS } from "../../utils/inputLimits";
import { onlyPhone } from '../../utils/numericInput';
import { onlyName, validateName, validateEmail, validatePhone } from '../../utils/validation';

const DRAFT_KEY = 'jlm_onboarding_personal_draft';

const isMobile = () =>
    typeof navigator !== 'undefined' &&
    /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);

export default function PersonalInformation({ user, personalInfo, profilePreviewUrl = null, pendingSignup = false }) {
    // Local form draft is per email, so a shared computer never pre-fills
    // someone else's details.
    const draftKey = `${DRAFT_KEY}:${(user?.email || '').toLowerCase()}`;
    let initialDraft = {};
    try {
        const raw = localStorage.getItem(draftKey);
        if (raw) initialDraft = JSON.parse(raw) || {};
    } catch (_) {}

    const initial = {
        fullname:         initialDraft.fullname         ?? personalInfo?.full_name        ?? user?.name  ?? '',
        email:            initialDraft.email            ?? personalInfo?.email            ?? user?.email ?? '',
        contact_number:   initialDraft.contact_number   ?? personalInfo?.contact_number   ?? user?.phone ?? '',
        current_address:  initialDraft.current_address  ?? personalInfo?.current_address  ?? '',
        emergency_name:   initialDraft.emergency_name   ?? personalInfo?.emergency_name   ?? '',
        emergency_number: initialDraft.emergency_number ?? personalInfo?.emergency_number ?? '',
        profile_picture:  null,
    };

    const { data, setData, post, processing, errors, clearErrors } = useForm(initial);

    // Live validation: a field shows its error as soon as it is typed in or
    // left, not only after pressing Next Step.
    const [touched, setTouched] = useState({});
    const [submitAttempted, setSubmitAttempted] = useState(false);
    const clientErrors = {
        fullname:         validateName(data.fullname, 'Full name'),
        email:            validateEmail(data.email),
        contact_number:   validatePhone(data.contact_number, 'Contact number'),
        emergency_name:   validateName(data.emergency_name, 'Contact name'),
        emergency_number: validatePhone(data.emergency_number, 'Contact number'),
    };
    const hasClientErrors = Object.values(clientErrors).some(Boolean);
    const change = (field, value) => {
        setData(field, value);
        setTouched((t) => (t[field] ? t : { ...t, [field]: true }));
        if (errors[field]) clearErrors(field);
    };
    const blur = (field) => setTouched((t) => ({ ...t, [field]: true }));
    const errorFor = (field) =>
        errors[field] || ((touched[field] || submitAttempted) ? clientErrors[field] : '');
    const errorText = (field) => {
        const msg = errorFor(field);
        return msg ? <p role="alert" style={{ color: '#e11d48', fontSize: 12, marginTop: 6 }}>{msg}</p> : null;
    };

    const [previewUrl, setPreviewUrl] = useState(
        profilePreviewUrl
            || (personalInfo?.profile_picture ? `/storage/${personalInfo.profile_picture}` : null)
    );

    // Leaving an unfinished sign-up: nothing has been saved, so just drop the draft
    const cancelSignup = () => {
        if (!window.confirm('Cancel sign-up? Nothing has been saved and no account will be created.')) return;
        try { localStorage.removeItem(draftKey); } catch (_) {}
        router.post('/signup/cancel');
    };
    const [choiceTarget, setChoiceTarget] = useState(null);
    const [showCamera, setShowCamera]     = useState(false);

    const cameraInputRef  = useRef(null);
    const galleryInputRef = useRef(null);

    useEffect(() => {
        const payload = {
            fullname:         data.fullname,
            email:            data.email,
            contact_number:   data.contact_number,
            current_address:  data.current_address,
            emergency_name:   data.emergency_name,
            emergency_number: data.emergency_number,
        };
        try {
            localStorage.setItem(draftKey, JSON.stringify(payload));
        } catch (_) {}
    }, [
        data.fullname,
        data.email,
        data.contact_number,
        data.current_address,
        data.emergency_name,
        data.emergency_number,
    ]);

    useEffect(() => {
        return () => {
            if (previewUrl && previewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(previewUrl);
            }
        };
    }, [previewUrl]);

    const handleFileSelected = useCallback((file) => {
        if (!file) return;
        setData('profile_picture', file);
        if (previewUrl && previewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(previewUrl);
        }
        setPreviewUrl(URL.createObjectURL(file));
    }, [previewUrl, setData]);

    const openChooser  = () => setChoiceTarget('profile');
    const closeChooser = () => setChoiceTarget(null);

    const pickCamera = () => {
        closeChooser();
        setTimeout(() => {
            if (isMobile()) cameraInputRef.current?.click();
            else setShowCamera(true);
        }, 60);
    };

    const pickGallery = () => {
        closeChooser();
        setTimeout(() => galleryInputRef.current?.click(), 60);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setSubmitAttempted(true);
        if (hasClientErrors) return;
        post('/personal-information', {
            forceFormData: true,
            onSuccess: () => {
                try { localStorage.removeItem(draftKey); } catch (_) {}
            },
        });
    };

    return (
        <div className="personal-page">
            <Head title="Personal Information | JLM Cozy Cabin" />

            {choiceTarget && (
                <UploadChoiceModal
                    title="Profile Picture"
                    onCamera={pickCamera}
                    onGallery={pickGallery}
                    onClose={closeChooser}
                />
            )}

            {showCamera && (
                <CameraCaptureModal
                    onCapture={(file) => {
                        setShowCamera(false);
                        handleFileSelected(file);
                    }}
                    onClose={() => setShowCamera(false)}
                />
            )}

            <div className="personal-container">
                {/* LEFT */}
                <div className="personal-left">
                    <div className="personal-brand">
                        <div className="personal-logo">
                            <img src="/images/jlm-logo.png" alt="JLM Cozy Cabin Logo" />
                        </div>
                        <div>
                            <strong>JLM Cozy Cabin</strong>
                            <span>Complete Your Profile</span>
                        </div>
                    </div>

                    <div className="personal-intro">
                        <h1>Almost There!</h1>
                        <p>
                            Complete your profile to access your tenant
                            portal and start managing your rental
                            experience.
                        </p>

                        <div className="personal-step active">
                            <div className="step-icon"><i className="bi bi-person"></i></div>
                            <div className="step-content">
                                <strong>Step 1</strong>
                                <span>Personal Information</span>
                            </div>
                        </div>

                        <div className="personal-step">
                            <div className="step-icon"><i className="bi bi-file-earmark-text"></i></div>
                            <div className="step-content">
                                <strong>Step 2</strong>
                                <span>Identity Verification</span>
                            </div>
                        </div>
                    </div>

                    <div className="personal-help">
                        <div className="help-line"></div>
                        <p>Need help? Contact us at <strong>support@jlmcozycabin.ph</strong></p>
                    </div>
                </div>

                {/* RIGHT */}
                <div className="personal-right">
                    <form className="personal-form-container" onSubmit={handleSubmit} noValidate>
                        <h2>Personal Information</h2>
                        <p className="personal-subtitle">Tell us about yourself to get started</p>

                        {/* PROFILE PICTURE */}
                        <div className="profile-picture-section">
                            <div className="profile-picture-wrapper">
                                <div className="profile-picture-placeholder">
                                    {previewUrl ? (
                                        <img src={previewUrl} alt="Profile preview" className="profile-picture-preview" />
                                    ) : (
                                        <i className="bi bi-person"></i>
                                    )}
                                </div>
                                <button
                                    type="button"
                                    className="profile-camera-btn"
                                    aria-label="Upload profile picture"
                                    onClick={openChooser}
                                >
                                    <i className="bi bi-camera"></i>
                                </button>

                                <input
                                    ref={cameraInputRef}
                                    type="file"
                                    accept="image/*"
                                    capture="user"
                                    hidden
                                    onChange={(e) => handleFileSelected(e.target.files?.[0])}
                                />
                                <input
                                    ref={galleryInputRef}
                                    type="file"
                                    accept="image/*"
                                    hidden
                                    onChange={(e) => handleFileSelected(e.target.files?.[0])}
                                />
                            </div>
                            <div className="profile-picture-info">
                                <h3>Profile Picture</h3>
                                <p>Upload a clear photo of yourself (optional)</p>
                            </div>
                        </div>

                        <div className="personal-divider"></div>

                        {/* FULL NAME */}
                        <div className="personal-form-group">
                            <label htmlFor="fullName">Full Name *</label>
                            <div className="personal-input-wrapper">
                                <span className="personal-input-icon"><i className="bi bi-person"></i></span>
                                <input
                                    type="text"
                                    id="fullName"
                                    name="fullname"
                                    placeholder="Juan Dela Cruz"
                                    maxLength={LIMITS.NAME} value={data.fullname}
                                    onChange={(e) => change('fullname', onlyName(e.target.value))}
                                    onBlur={() => blur('fullname')}
                                    aria-invalid={!!errorFor('fullname')}
                                />
                            </div>
                            {errorText('fullname')}
                        </div>

                        {/* EMAIL + CONTACT */}
                        <div className="personal-form-row">
                            <div className="personal-form-group">
                                <label htmlFor="email">Email Address *</label>
                                <div className="personal-input-wrapper">
                                    <span className="personal-input-icon"><i className="bi bi-envelope"></i></span>
                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        placeholder="juan@example.com"
                                        maxLength={LIMITS.EMAIL} value={data.email}
                                        onChange={(e) => change('email', e.target.value)}
                                        onBlur={() => blur('email')}
                                        aria-invalid={!!errorFor('email')}
                                    />
                                </div>
                                {errorText('email')}
                            </div>
                            <div className="personal-form-group">
                                <label htmlFor="contactNumber">Contact Number *</label>
                                <div className="personal-input-wrapper">
                                    <span className="personal-input-icon"><i className="bi bi-telephone"></i></span>
                                    <input
                                        type="tel"
                                        id="contactNumber"
                                        name="contact_number"
                                        placeholder="09123456789"
                                        maxLength={LIMITS.PHONE} value={data.contact_number}
                                        inputMode="tel"
                                        onChange={(e) => change('contact_number', onlyPhone(e.target.value))}
                                        onBlur={() => blur('contact_number')}
                                        aria-invalid={!!errorFor('contact_number')}
                                    />
                                </div>
                                {errorText('contact_number')}
                            </div>
                        </div>

                        {/* ADDRESS */}
                        <div className="personal-form-group">
                            <label htmlFor="currentAddress">Current Address</label>
                            <div className="personal-input-wrapper">
                                <span className="personal-input-icon"><i className="bi bi-geo-alt"></i></span>
                                <textarea
                                    id="currentAddress"
                                    name="current_address"
                                    placeholder="123 Street Name, Barangay, City, Province"
                                    maxLength={LIMITS.ADDRESS} value={data.current_address}
                                    onChange={(e) => setData('current_address', e.target.value)}
                                />
                            </div>
                        </div>

                        {/* EMERGENCY */}
                        <div className="emergency-contact-box">
                            <h3><i className="bi bi-exclamation-circle"></i> Emergency Contact Information</h3>
                            <div className="emergency-form-row">
                                <div className="personal-form-group">
                                    <label htmlFor="emergencyName">Contact Name *</label>
                                    <div className="personal-input-wrapper">
                                        <input
                                            type="text"
                                            id="emergencyName"
                                            name="emergency_name"
                                            placeholder="Maria Dela Cruz"
                                            maxLength={LIMITS.NAME} value={data.emergency_name}
                                            onChange={(e) => change('emergency_name', onlyName(e.target.value))}
                                            onBlur={() => blur('emergency_name')}
                                            aria-invalid={!!errorFor('emergency_name')}
                                        />
                                    </div>
                                    {errorText('emergency_name')}
                                </div>
                                <div className="personal-form-group">
                                    <label htmlFor="emergencyNumber">Contact Number *</label>
                                    <div className="personal-input-wrapper">
                                        <input
                                            type="tel"
                                            id="emergencyNumber"
                                            name="emergency_number"
                                            placeholder="09987654321"
                                            maxLength={LIMITS.PHONE} value={data.emergency_number}
                                            inputMode="tel"
                                            onChange={(e) => change('emergency_number', onlyPhone(e.target.value))}
                                            onBlur={() => blur('emergency_number')}
                                            aria-invalid={!!errorFor('emergency_number')}
                                        />
                                    </div>
                                    {errorText('emergency_number')}
                                </div>
                            </div>
                        </div>

                        {pendingSignup && (
                            <p style={{ fontSize: 12.5, color: '#64748b', margin: '0 0 12px', display: 'flex', gap: 8, alignItems: 'flex-start' }}>
                                <i className="bi bi-info-circle" style={{ marginTop: 1 }}></i>
                                <span>Your account isn't created yet — it will be once you finish the next step (ID verification). If you leave now, nothing is saved.</span>
                            </p>
                        )}

                        {/* ACTIONS */}
                        <div className="personal-actions">
                            {pendingSignup ? (
                                <button type="button" onClick={cancelSignup} className="back-login-btn">
                                    <i className="bi bi-x-lg"></i>
                                    Cancel sign-up
                                </button>
                            ) : (
                                <Link href="/login" className="back-login-btn">
                                    <i className="bi bi-chevron-left"></i>
                                    Back to Login
                                </Link>
                            )}
                            <button
                                type="submit"
                                className="next-step-btn"
                                disabled={processing}
                                style={{ opacity: processing ? 0.7 : 1, cursor: processing ? 'wait' : 'pointer' }}
                            >
                                {processing ? 'Saving...' : 'Next Step'}
                                <i className="bi bi-chevron-right"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}

export function UploadChoiceModal({ title = 'Upload Photo', onCamera, onGallery, onClose }) {
    useEffect(() => {
        const onKey = (e) => { if (e.key === 'Escape') onClose(); };
        document.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = '';
        };
    }, [onClose]);

    return (
        <div className="upload-modal-overlay" onClick={onClose} role="dialog" aria-modal="true">
            <div className="upload-modal" onClick={(e) => e.stopPropagation()}>
                <button type="button" className="upload-modal-close" onClick={onClose} aria-label="Close">
                    <i className="bi bi-x-lg"></i>
                </button>

                <h3 className="upload-modal-title">{title}</h3>
                <p className="upload-modal-subtitle">Choose how you'd like to add your photo</p>

                <div className="upload-modal-options">
                    <button type="button" className="upload-modal-option" onClick={onCamera}>
                        <span className="upload-modal-option-icon"><i className="bi bi-camera-fill"></i></span>
                        <span className="upload-modal-option-text">
                            <strong>Take a Photo</strong>
                            <small>Use your camera</small>
                        </span>
                    </button>
                    <button type="button" className="upload-modal-option" onClick={onGallery}>
                        <span className="upload-modal-option-icon"><i className="bi bi-image-fill"></i></span>
                        <span className="upload-modal-option-text">
                            <strong>Upload Photo</strong>
                            <small>Choose from your device</small>
                        </span>
                    </button>
                </div>
            </div>
        </div>
    );
}