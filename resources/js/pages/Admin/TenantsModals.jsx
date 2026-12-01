// resources/js/pages/Admin/TenantsModals.jsx
import React, { useState, useEffect } from 'react';
import Modal from '../../components/Modal';
import { LIMITS } from "../../utils/inputLimits";
import { onlyDecimal, onlyPhone } from '../../utils/numericInput';
import { onlyName, validateName, validateEmail, validatePhone } from '../../utils/validation';
import TimeInput12 from '../../components/TimeInput12';

// ---------- helpers ----------

// Convert "HH:mm" or "HH:mm:ss" (24hr) to "h:mm AM/PM" (12hr) for display
function formatTime12h(time) {
    if (!time) return '';
    const str = String(time).trim();
    const match = str.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
    if (!match) return str;
    let hours = parseInt(match[1], 10);
    const minutes = match[2];
    const meridiem = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    if (hours === 0) hours = 12;
    return `${hours}:${minutes} ${meridiem}`;
}

// Convert "June 1, 2026" (or ISO date) → "YYYY-MM-DD" for <input type="date">
function toDateInput(str) {
    if (!str || str === 'Open-ended' || str === '—') return '';
    const d = new Date(str);
    if (isNaN(d.getTime())) return '';
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

// Convert any time string → "HH:mm" for <input type="time">
function toTimeInput(str) {
    if (!str) return '';
    const m = String(str).match(/^(\d{1,2}):(\d{2})/);
    if (!m) return '';
    return `${m[1].padStart(2, '0')}:${m[2]}`;
}

// Read the CSRF token from the layout meta tag
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

// ---------- component ----------

export default function TenantsModals() {
    const [showView, setShowView] = useState(false);
    const [showEdit, setShowEdit] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [tenant, setTenant] = useState(null);

    // Delete target
    const [deleteTarget, setDeleteTarget] = useState(null);

    // Edit form state
    const [form, setForm] = useState(null);
    const [saving, setSaving] = useState(false);
    const [deleteError, setDeleteError] = useState('');
    const [error, setError] = useState('');

    // -------- open modals via delegated clicks --------
    useEffect(() => {
        const handleClick = (e) => {
            const viewBtn   = e.target.closest('.view-tenant-btn');
            const editBtn   = e.target.closest('.edit-tenant-btn');
            const deleteBtn = e.target.closest('.delete-tenant-btn');
            if (!viewBtn && !editBtn && !deleteBtn) return;

            const row = e.target.closest('tr[data-tenant]');
            if (!row) return;

            let parsed = null;
            try {
                parsed = JSON.parse(row.dataset.tenant);
            } catch {
                parsed = null;
            }

            if (deleteBtn) {
                // Delete: only needs the ID + name for the confirmation modal
                setDeleteTarget(parsed);
                setShowDelete(true);
                return;
            }

            setTenant(parsed);
            setError('');
            setForm(null);

            if (viewBtn) setShowView(true);
            if (editBtn) setShowEdit(true);
        };

        document.addEventListener('click', handleClick);
        return () => document.removeEventListener('click', handleClick);
    }, []);

    // -------- seed the edit form when opening --------
    useEffect(() => {
        if (showEdit && tenant) {
            const isOpenEnded = tenant.check_out === 'Open-ended';
            setForm({
                name:           tenant.name  ?? '',
                email:          tenant.email ?? '',
                phone:          tenant.phone ?? '',
                check_in:       toDateInput(tenant.check_in),
                check_in_time:  toTimeInput(tenant.check_in_time),
                check_out:      isOpenEnded ? '' : toDateInput(tenant.check_out),
                check_out_time: isOpenEnded ? '' : toTimeInput(tenant.check_out_time),
                rent_rate:      Number(tenant.rent_rate ?? 0),
                status:         tenant.status ?? 'active',
            });
        }
    }, [showEdit, tenant]);

    // -------- save --------
    const handleSave = async () => {
        if (!tenant || !form) return;
        setSaving(true);
        setError('');

        // Basic client-side check
        if (form.check_out && form.check_in && form.check_out < form.check_in) {
            setError('Check-out date must be on or after check-in date.');
            setSaving(false);
            return;
        }

        try {
            const res = await fetch(`/admin/tenants/${tenant.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type':  'application/json',
                    'Accept':        'application/json',
                    'X-CSRF-TOKEN':  csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    name:           form.name,
                    email:          form.email,
                    phone:          form.phone,
                    check_in:       form.check_in || null,
                    check_in_time:  form.check_in_time || null,
                    check_out:      form.check_out || null,
                    check_out_time: form.check_out_time || null,
                    rent_rate:      Number(form.rent_rate) || 0,
                    status:         form.status,
                }),
            });

            const json = await res.json().catch(() => ({}));

            if (!res.ok) {
                if (json.errors) {
                    const first = Object.values(json.errors)[0];
                    throw new Error(
                        Array.isArray(first) ? first[0] : (json.message || 'Validation failed.')
                    );
                }
                throw new Error(json.message || 'Save failed.');
            }

            setShowEdit(false);
            window.dispatchEvent(new Event("tenants:refresh")); // live re-render (keeps search / filters)
        } catch (err) {
            setError(err.message || 'Something went wrong.');
        } finally {
            setSaving(false);
        }
    };

    // -------- delete --------
    const confirmDelete = async () => {
        if (!deleteTarget) return;
        setSaving(true);
        setDeleteError('');
        try {
            const res = await fetch(`/admin/tenants/${deleteTarget.id}`, {
                method: 'DELETE',
                headers: {
                    'Accept':           'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN':     csrfToken(),
                },
                credentials: 'same-origin',
            });

            const json = await res.json().catch(() => ({}));

            if (res.status === 401 && json.redirect) {
                window.location.href = json.redirect;
                return;
            }
            if (!res.ok) {
                throw new Error(json.message || 'Failed to remove tenant.');
            }

            setShowDelete(false);
            setDeleteTarget(null);
            window.dispatchEvent(new Event("tenants:refresh")); // live re-render (keeps search / filters)
        } catch (err) {
            // Shown inside the dialog (e.g. "can't be removed while they have an ongoing stay")
            setDeleteError(err.message || 'Something went wrong.');
        } finally {
            setSaving(false);
        }
    };

    const closeDeleteModal = () => {
        if (saving) return;
        setShowDelete(false);
        setDeleteTarget(null);
        setDeleteError('');
    };

    // -------- derived --------
    const isActive = tenant?.status === 'active';
    const isOpenEnded = tenant?.check_out === 'Open-ended';

    // Generic setter for the form
    const set = (key) => (e) =>
        setForm((f) => ({ ...f, [key]: e.target.value }));

    return (
        <>
            {showView && tenant && (
                <Modal onClose={() => setShowView(false)} maxWidth="max-w-[540px]">
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">Tenant Details</h3>
                        <button onClick={() => setShowView(false)} className="text-slate-400 hover:text-slate-700 text-lg">
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div className="p-6 overflow-y-auto flex flex-col gap-4 max-h-[70vh]">
                        {/* Profile card */}
                        <div className="bg-slate-50 rounded-xl p-4 flex items-center justify-between">
                            <div className="flex items-center gap-3.5">
                                <div className={`w-12 h-12 rounded-full flex items-center justify-center text-lg font-bold
                                    ${isActive ? 'bg-green-100 text-green-600' : 'bg-slate-200 text-slate-500'}`}>
                                    {tenant.initial}
                                </div>
                                <div>
                                    <h4 className="text-[15px] font-bold text-slate-900">{tenant.name}</h4>
                                    <p className="text-xs text-slate-500 mt-0.5 flex items-center gap-1.5">
                                        <i className="fa-regular fa-envelope"></i> {tenant.email}
                                    </p>
                                    <p className="text-xs text-slate-500 mt-0.5 flex items-center gap-1.5">
                                        <i className="fa-solid fa-phone"></i> {tenant.phone}
                                    </p>
                                </div>
                            </div>
                            <span className={`inline-block px-2.5 py-1 rounded-xl text-[11px] font-bold
                                ${isActive ? 'bg-green-100 text-green-600' : 'bg-slate-100 text-slate-500'}`}>
                                {isActive ? 'Active' : 'Inactive'}
                            </span>
                        </div>

                        {/* Basic lease info */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Room</div>
                                <div className="text-[13px] font-bold text-slate-900 mt-1">{tenant.room}</div>
                            </div>
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Status</div>
                                <div className={`text-[13px] font-bold mt-1 ${tenant.status === 'active' ? 'text-green-700' : 'text-slate-500'}`}>
                                    {tenant.status === 'active' ? 'Active' : 'Inactive'}
                                    <span className="block text-[10.5px] font-medium text-slate-400 mt-0.5">
                                        {tenant.status === 'active'
                                            ? 'Reserved within the last 6 months'
                                            : 'No reservation in 6 months'}
                                    </span>
                                </div>
                            </div>
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Check In</div>
                                <div className="text-[13px] font-bold text-slate-900 mt-1">
                                    {tenant.check_in}{tenant.check_in_time ? ` · ${formatTime12h(tenant.check_in_time)}` : ''}
                                </div>
                            </div>
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Check Out</div>
                                <div className={`text-[13px] font-bold mt-1 ${isOpenEnded ? 'text-slate-400 italic' : 'text-slate-900'}`}>
                                    {tenant.check_out}{!isOpenEnded && tenant.check_out_time ? ` · ${formatTime12h(tenant.check_out_time)}` : ''}
                                </div>
                            </div>
                        </div>

                        {/* Valid ID info */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Valid ID Type</div>
                                <div className="text-[13px] font-bold text-slate-900 mt-1">
                                    {tenant.id_type || 'Not uploaded'}
                                </div>
                            </div>
                            <div className="bg-slate-50 rounded-xl p-3.5">
                                <div className="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Uploaded Date</div>
                                <div className="text-[13px] font-bold text-slate-900 mt-1">
                                    {tenant.id_uploaded_at || '—'}
                                </div>
                            </div>
                        </div>

                        <div className="text-[13px] font-bold text-slate-900">Valid ID</div>

                        {tenant.id_front_url || tenant.id_back_url ? (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="flex flex-col gap-1.5">
                                        <div className="text-[10px] font-bold text-slate-500 flex items-center gap-1.5">
                                            <i className="fa-regular fa-address-card"></i> FRONT SIDE
                                        </div>
                                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white h-[120px] flex items-center justify-center">
                                            {tenant.id_front_url ? (
                                                <a href={tenant.id_front_url} target="_blank" rel="noopener noreferrer" className="w-full h-full block">
                                                    <img src={tenant.id_front_url} alt="Valid ID (Front)" className="w-full h-full object-cover hover:scale-105 transition" />
                                                </a>
                                            ) : tenant.id_scan_status === 'verified' ? (
                                                <div className="w-full h-full bg-emerald-50 flex flex-col items-center justify-center text-center px-2">
                                                    <i className="fa-solid fa-circle-check text-emerald-500 text-lg"></i>
                                                    <span className="text-[11px] font-bold text-emerald-800 mt-1">Verified by ID scan</span>
                                                    {tenant.id_number_masked && (
                                                        <span className="text-[10.5px] text-emerald-700">ID {tenant.id_number_masked}</span>
                                                    )}
                                                    <span className="text-[10px] text-emerald-600/80 mt-0.5">No photo on file</span>
                                                </div>
                                            ) : (
                                                <span className="text-xs text-slate-400">Not uploaded</span>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex flex-col gap-1.5">
                                        <div className="text-[10px] font-bold text-slate-500 flex items-center gap-1.5">
                                            <i className="fa-regular fa-address-card"></i> SELFIE WITH ID
                                        </div>
                                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white h-[120px] flex items-center justify-center">
                                            {tenant.id_back_url ? (
                                                <a href={tenant.id_back_url} target="_blank" rel="noopener noreferrer" className="w-full h-full block">
                                                    <img src={tenant.id_back_url} alt="Selfie with ID" className="w-full h-full object-cover hover:scale-105 transition" />
                                                </a>
                                            ) : (
                                                <span className="text-xs text-slate-400">Not provided (optional)</span>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <p className="text-center text-[11px] text-slate-400">Click an image to view full size</p>
                            </>
                        ) : tenant.id_scan_status === 'verified' ? (
                            <div className="bg-emerald-50 border border-emerald-200 rounded-xl p-5 text-center">
                                <i className="fa-solid fa-circle-check text-emerald-500 text-2xl"></i>
                                <p className="text-[13px] font-bold text-emerald-800 mt-2">
                                    Verified by ID scan{tenant.id_verified_at ? ` on ${tenant.id_verified_at}` : ''}
                                </p>
                                {tenant.id_number_masked && (
                                    <p className="text-xs text-emerald-700 mt-1">ID number {tenant.id_number_masked}</p>
                                )}
                                <p className="text-[11px] text-emerald-600/80 mt-2">
                                    No ID photo on file for this tenant (verified before photos were saved).
                                </p>
                            </div>
                        ) : (
                            <div className="bg-slate-50 border border-dashed border-slate-200 rounded-xl p-6 text-center">
                                <i className="fa-regular fa-id-card text-slate-300 text-2xl"></i>
                                <p className="text-xs text-slate-400 mt-2">No valid ID uploaded by this tenant yet.</p>
                            </div>
                        )}
                    </div>
                </Modal>
            )}

            {showEdit && tenant && form && (
                <Modal onClose={() => !saving && setShowEdit(false)} maxWidth="max-w-[540px]">
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">Edit Tenant</h3>
                        <button
                            onClick={() => !saving && setShowEdit(false)}
                            className="text-slate-400 hover:text-slate-700 text-lg"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div className="p-6 overflow-y-auto flex flex-col gap-4 max-h-[70vh]">
                        {error && (
                            <div className="bg-rose-50 border border-rose-200 text-rose-700 text-[12px] rounded-lg px-3 py-2">
                                {error}
                            </div>
                        )}

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 mb-1.5">Tenant Full Name</label>
                            <input
                                type="text"
                                maxLength={LIMITS.NAME} value={form.name}
                                onChange={(e) => setForm((f) => ({ ...f, name: onlyName(e.target.value) }))}
                                aria-invalid={!!validateName(form.name, 'Full name')}
                                className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                            />
                            {validateName(form.name, 'Full name') && (
                                <p role="alert" className="text-[11.5px] text-rose-600 mt-1">{validateName(form.name, 'Full name')}</p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Email Address</label>
                                <input
                                    type="email"
                                    maxLength={LIMITS.EMAIL} value={form.email}
                                    onChange={set('email')}
                                    aria-invalid={!!validateEmail(form.email)}
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                                />
                                {validateEmail(form.email) && (
                                    <p role="alert" className="text-[11.5px] text-rose-600 mt-1">{validateEmail(form.email)}</p>
                                )}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Mobile Number</label>
                                <input
                                    type="text"
                                    inputMode="tel"
                                    maxLength={LIMITS.PHONE} value={form.phone ?? ''}
                                    onChange={(e) => setForm((f) => ({ ...f, phone: onlyPhone(e.target.value) }))}
                                    aria-invalid={!!validatePhone(form.phone, 'Mobile number', false)}
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                                />
                                {validatePhone(form.phone, 'Mobile number', false) && (
                                    <p role="alert" className="text-[11.5px] text-rose-600 mt-1">{validatePhone(form.phone, 'Mobile number', false)}</p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Check-In Date</label>
                                <input
                                    type="date"
                                    value={form.check_in}
                                    onChange={set('check_in')}
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Time-In</label>
                                <TimeInput12
                                    ariaLabel="Time-in"
                                    value={form.check_in_time}
                                    onChange={(v) => setForm((f) => ({ ...f, check_in_time: v }))}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Check-Out Date</label>
                                <input
                                    type="date"
                                    value={form.check_out}
                                    onChange={set('check_out')}
                                    placeholder="Open-ended"
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Time-Out</label>
                                <TimeInput12
                                    ariaLabel="Time-out"
                                    value={form.check_out_time}
                                    onChange={(v) => setForm((f) => ({ ...f, check_out_time: v }))}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Rent Rate (₱)</label>
                                <input
                                    type="text"
                                    inputMode="decimal"
                                    maxLength={9} value={form.rent_rate ?? ''}
                                    onChange={(e) => {
                                        const v = onlyDecimal(e.target.value);
                                        if (v === '' || Number(v) <= LIMITS.RENT_MAX) setForm((f) => ({ ...f, rent_rate: v }));
                                    }}
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Status</label>
                                <select
                                    value={form.status}
                                    onChange={set('status')}
                                    className="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-[13px] outline-none bg-white"
                                >
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div className="p-5 border-t border-slate-100 flex justify-end gap-3">
                        <button
                            onClick={() => !saving && setShowEdit(false)}
                            disabled={saving}
                            className="text-slate-600 text-[13px] font-semibold px-4 py-2 disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            onClick={handleSave}
                            disabled={saving}
                            className="bg-[#02122c] text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold disabled:opacity-60 inline-flex items-center gap-2"
                        >
                            {saving && <i className="fa-solid fa-spinner fa-spin"></i>}
                            {saving ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </Modal>
            )}

            {/* ============================================================ */}
            {/* DELETE CONFIRMATION MODAL */}
            {/* ============================================================ */}
            {showDelete && deleteTarget && (
                <Modal onClose={closeDeleteModal} maxWidth="max-w-[460px]">
                    <div className="p-5 pb-4 flex items-center justify-between border-b border-slate-100">
                        <h3 className="text-lg font-bold text-slate-900">Remove Tenant</h3>
                        <button
                            onClick={closeDeleteModal}
                            disabled={saving}
                            className="text-slate-400 hover:text-slate-700 text-lg disabled:opacity-50"
                        >
                            <i className="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div className="p-6 text-center">
                        <div className="w-16 h-16 mx-auto rounded-full bg-rose-50 flex items-center justify-center mb-4">
                            <i className="fa-solid fa-trash-can text-rose-500 text-2xl"></i>
                        </div>
                        <h4 className="text-lg font-bold text-slate-900 mb-2">Are you sure?</h4>
                        <p className="text-slate-500 text-[13px] mb-2">
                            You are about to remove this tenant from the list:
                        </p>
                        <p className="font-bold text-slate-900 text-[15px] mb-4">
                            {deleteTarget.name}
                            {deleteTarget.room && deleteTarget.room !== '—' ? ` (${deleteTarget.room})` : ''}
                        </p>
                        <div className="bg-amber-50 border border-amber-200 rounded-xl p-3 text-left">
                            <p className="text-[12px] text-amber-800 leading-snug">
                                <i className="fa-solid fa-circle-info mr-1"></i>
                                They will be unassigned from their room, set to Inactive and hidden from the Tenants list.
                                Their account, reservations, billing, service requests and messages are kept.
                                If they make a new reservation that gets approved, they will appear here again.
                            </p>
                        </div>
                        {deleteError && (
                            <div className="bg-rose-50 border border-rose-200 rounded-xl p-3 text-left mt-3" role="alert">
                                <p className="text-[12.5px] text-rose-700 leading-snug flex items-start gap-2">
                                    <i className="fa-solid fa-circle-exclamation mt-0.5"></i>
                                    <span>{deleteError}</span>
                                </p>
                            </div>
                        )}
                    </div>

                    <div className="p-5 border-t border-slate-100 flex justify-end gap-3">
                        <button
                            onClick={closeDeleteModal}
                            disabled={saving}
                            className="text-slate-600 text-[13.5px] font-semibold px-4 py-2 disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            onClick={confirmDelete}
                            disabled={saving}
                            className="bg-rose-500 hover:bg-rose-600 disabled:opacity-50 text-white px-5 py-2.5 rounded-lg text-[13.5px] font-semibold inline-flex items-center gap-2 transition"
                        >
                            {saving ? (
                                <>
                                    <i className="fa-solid fa-spinner fa-spin"></i>
                                    Removing…
                                </>
                            ) : (
                                <>
                                    <i className="fa-solid fa-trash-can"></i>
                                    Yes, Remove
                                </>
                            )}
                        </button>
                    </div>
                </Modal>
            )}
        </>
    );
}