// resources/js/utils/validation.js
//
// Live (as-you-type) validation shared by the forms. Mirrors
// App\Support\InputRules on the backend, which is still the real check.

/**
 * Person names: letters (any language), spaces, dots, apostrophes and
 * hyphens only. Digits and symbols are dropped as they are typed or pasted.
 *   <input value={v} onChange={(e) => set(onlyName(e.target.value))} />
 */
export const onlyName = (value) =>
    String(value ?? '').replace(/[^\p{L}\p{M}\s.'\-]/gu, '').replace(/^[\s.'\-]+/, '');

const NAME_RE  = /^[\p{L}\p{M}][\p{L}\p{M}\s.'\-]*$/u;
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
const PHONE_RE = /^09\d{9}$/;

/** Each returns an error message, or '' when the value is fine. */
export const validateName = (value, label = 'Name', required = true) => {
    const v = String(value ?? '').trim();
    if (!v) return required ? `${label} is required.` : '';
    if (!NAME_RE.test(v)) return `${label} can only contain letters, spaces, dots, apostrophes and hyphens.`;
    if (v.length < 2) return `${label} must be at least 2 characters.`;
    if (v.length > 100) return `${label} is too long (maximum 100 characters).`;
    return '';
};

export const validateEmail = (value, required = true) => {
    const v = String(value ?? '').trim();
    if (!v) return required ? 'Email address is required.' : '';
    if (!EMAIL_RE.test(v)) return 'Please enter a valid email (e.g. name@example.com).';
    return '';
};

export const validatePhone = (value, label = 'Phone number', required = true) => {
    const v = String(value ?? '').trim();
    if (!v) return required ? `${label} is required.` : '';
    if (!PHONE_RE.test(v)) return `${label} must be 11 digits starting with 09 (e.g. 09123456789).`;
    return '';
};

export const validatePassword = (value) => {
    const v = String(value ?? '');
    if (!v) return 'Password is required.';
    if (v.length < 8) return 'Password must be at least 8 characters.';
    if (!/[A-Z]/.test(v) || !/[a-z]/.test(v) || !/[0-9]/.test(v)) {
        return 'Use uppercase, lowercase, and a number for a strong password.';
    }
    return '';
};
