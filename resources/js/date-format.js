/**
 * One date style everywhere: 01-JAN-2026 (day-MONTH-year).
 *
 * - <input type="date"> keeps its ISO value (forms, validation and the calendar
 *   picker are untouched); the text the browser draws is hidden and replaced
 *   by a 01-JAN-2026 label laid over it.
 * - <option> labels such as "2027-04-08" are relabelled; their value is unchanged.
 */
const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
const ISO = /^(\d{4})-(\d{2})-(\d{2})$/;

export function formatDmy(iso) {
    const m = ISO.exec(String(iso || '').trim());
    if (!m) return '';
    const month = Number(m[2]);
    if (month < 1 || month > 12) return '';
    return `${m[3]}-${MONTHS[month - 1]}-${m[1]}`;
}

function refresh(input) {
    const label = input.__dfLabel;
    if (!label) return;
    const text = formatDmy(input.value);
    label.textContent = text || (input.placeholder || 'DD-MMM-YYYY');
    label.classList.toggle('df-empty', !text);
}

function enhance(input) {
    if (input.__dfLabel || input.dataset.nativeDate !== undefined) return;
    if (!input.parentNode) return;

    const wrap = document.createElement('span');
    wrap.className = 'df-wrap';
    const parentDisplay = input.parentNode instanceof Element ? getComputedStyle(input.parentNode).display : '';
    if (parentDisplay.includes('flex')) {
        wrap.classList.add('df-flex-item');
    }
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    const label = document.createElement('span');
    label.className = 'df-label';
    label.setAttribute('aria-hidden', 'true');
    wrap.appendChild(label);

    const cs = getComputedStyle(input);
    label.style.paddingLeft = cs.paddingLeft;
    label.style.fontSize = cs.fontSize;
    label.style.fontWeight = cs.fontWeight;
    label.style.fontFamily = cs.fontFamily;
    input.classList.add('df-input');
    input.__dfLabel = label;
    refresh(input);

    ['input', 'change', 'blur'].forEach((evt) => input.addEventListener(evt, () => refresh(input)));
    // The calendar opens from anywhere in the box, not just from its small icon.
    input.addEventListener('click', () => {
        if (!input.disabled && !input.readOnly && typeof input.showPicker === 'function') {
            try { input.showPicker(); } catch (e) { /* needs a user gesture; ignore */ }
        }
    });
    const syncState = () => {
        label.classList.toggle('df-disabled', input.disabled || input.readOnly);
    };
    syncState();
}

function relabelOptions(root) {
    root.querySelectorAll('option').forEach((opt) => {
        if (opt.dataset.dfDone) return;
        const text = (opt.textContent || '').trim();
        if (ISO.test(text)) {
            opt.textContent = formatDmy(text) || text;
        }
        opt.dataset.dfDone = '1';
    });
}

function scan(root) {
    if (!(root instanceof Element) && root !== document) return;
    const scope = root === document ? document : root;
    if (scope instanceof Element && scope.matches('input[type="date"]')) enhance(scope);
    scope.querySelectorAll('input[type="date"]').forEach(enhance);
    relabelOptions(scope);
}

// Scripts set `input.value = '2026-01-05'` without an event; keep the label in step.
(function patchValueSetter() {
    const desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    if (!desc || !desc.set || desc.set.__df) return;
    const set = function (v) {
        desc.set.call(this, v);
        if (this.__dfLabel) refresh(this);
    };
    set.__df = true;
    Object.defineProperty(HTMLInputElement.prototype, 'value', { get: desc.get, set, configurable: true, enumerable: desc.enumerable });
})();

window.__dfFormat = formatDmy;

export function initDateFormat() {
    scan(document);
    new MutationObserver((records) => {
        records.forEach((r) => r.addedNodes.forEach((n) => { if (n.nodeType === 1) scan(n); }));
    }).observe(document.body, { childList: true, subtree: true });
    // Forms that reset restore the old value without an event.
    document.addEventListener('reset', () => setTimeout(() => document.querySelectorAll('input.df-input').forEach(refresh), 0), true);
}
