// resources/js/utils/numericInput.js
//
// Filters for number-only inputs: the user simply cannot type (or paste)
// a character the field does not accept. Run them in onChange:
//
//   <input inputMode="numeric" value={v} onChange={(e) => set(onlyDigits(e.target.value))} />
//
// Use type="text" + inputMode, not type="number": a number input lets the
// user type "e", "+", "-" and "." and hides them from onChange, so they
// cannot be filtered. Matches App\Support\InputRules on the backend.

/** Whole numbers: OTP codes, counts, days, floors, beds. */
export const onlyDigits = (value) => String(value ?? '').replace(/\D/g, '');

/**
 * Phone numbers: PH mobile, always starting with 09, at most 11 digits
 * (e.g. 09123456789). Typing "9…" becomes "09…", a pasted "+63 9…" becomes
 * "09…", and a first digit that can't start "09" is not accepted.
 */
export const onlyPhone = (value) => {
    let d = String(value ?? '').replace(/\D/g, '');
    if (d.startsWith('639')) d = '0' + d.slice(2);
    else if (d.startsWith('9')) d = '0' + d;
    if (d && d[0] !== '0') d = '';
    if (d.length > 1 && d[1] !== '9') d = '0';
    return d.slice(0, 11);
};

/**
 * Money / decimals: digits and one ".", at most `decimals` places after it
 * ("1.2.3" → "1.23", "5.999" → "5.99").
 */
export const onlyDecimal = (value, decimals = 2) => {
    const [whole, ...rest] = String(value ?? '').replace(/[^\d.]/g, '').split('.');
    if (!rest.length) return whole;
    return `${whole}.${rest.join('').slice(0, decimals)}`;
};

/** Signed decimals (e.g. angles): an optional leading "-", then onlyDecimal. */
export const onlySignedDecimal = (value, decimals = 2) => {
    const s = String(value ?? '').trim();
    return (s.startsWith('-') ? '-' : '') + onlyDecimal(s, decimals);
};
