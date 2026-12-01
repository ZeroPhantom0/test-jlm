// resources/js/utils/liveNameInputs.js
//
// Blade forms: every <input data-name-input> only accepts a person's name
// (letters, spaces, dots, apostrophes, hyphens — no digits) and shows its
// error under the field while typing, before the form is submitted.
// Optional data-label="Full name" names the field in the message.
import { onlyName, validateName } from './validation';

const ERROR_CLASS = 'live-name-error';

function showError(input) {
    const label = input.dataset.label || 'Name';
    const msg = validateName(input.value, label, input.required || input.dataset.required === 'true');
    let el = input.parentElement.querySelector(`.${ERROR_CLASS}`);
    if (!msg) {
        el?.remove();
        input.removeAttribute('aria-invalid');
        return;
    }
    if (!el) {
        el = document.createElement('p');
        el.className = `${ERROR_CLASS} text-[11.5px] text-rose-600 mt-1`;
        el.setAttribute('role', 'alert');
        input.insertAdjacentElement('afterend', el);
    }
    el.textContent = msg;
    input.setAttribute('aria-invalid', 'true');
}

export default function initLiveNameInputs() {
    if (window.__liveNameInputs) return;
    window.__liveNameInputs = true;

    document.addEventListener('input', (e) => {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || !input.hasAttribute('data-name-input')) return;
        const clean = onlyName(input.value);
        if (clean !== input.value) {
            const pos = Math.max(0, (input.selectionStart ?? clean.length) - (input.value.length - clean.length));
            input.value = clean;
            try { input.setSelectionRange(pos, pos); } catch (_) {}
        }
        showError(input);
    });

    document.addEventListener('focusout', (e) => {
        const input = e.target;
        if (input instanceof HTMLInputElement && input.hasAttribute('data-name-input')) showError(input);
    });

    // Block submitting a form while a name field is invalid
    document.addEventListener('submit', (e) => {
        const bad = [...e.target.querySelectorAll('input[data-name-input]')].filter((input) => {
            showError(input);
            return input.getAttribute('aria-invalid') === 'true';
        });
        if (bad.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            bad[0].focus();
        }
    }, true);
}
