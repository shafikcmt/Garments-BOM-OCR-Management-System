/**
 * Form fields fill the width they are given.
 *
 * A Bootstrap `.row` wraps at twelve columns, so a form whose fields add up to
 * a little more leaves one field alone on a second line with empty space beside
 * it. For every form row that shows such a gap, this counts the fields and
 * shares the width between them: one line when they all fit comfortably,
 * otherwise the fewest lines, evenly filled.
 *
 *   - A row with no gap is not touched, so its own column classes still rule.
 *   - Order never changes, and a field never gets narrower than its label,
 *     date or number needs.
 *   - A From date and its To date stay on the same line.
 *   - A full-width field (col-12: remarks, notes, a sub-heading) keeps its own
 *     line; only the fields between two of them are shared out.
 *   - It runs again when the width changes, and when a field is shown or hidden
 *     (for example Independent Reason on Receiving).
 *
 * Without this script the plain Bootstrap layout shows. To leave a row alone,
 * put data-fit="off" on it.
 */

const CONTROL = 'input:not([type="hidden"]), select, textarea';
const SKIP = 'nav, .modal-footer, [data-fit="off"]';
const MAX_PER_LINE = 8;
const GAP = 0.06; // empty share of a line that counts as a gap
const SHARE_MAX = { filter: 420, form: 800 }; // widest a field grows when one line is shared out

const PHONE = 480;

const states = new WeakMap();
const columnRow = new WeakMap();

function columnsOf(row) {
    return [...row.children].filter((el) => /(^|\s)col(-|\s|$)/.test(el.className));
}

/** A row of plain fields, not a page layout holding cards, tables or more rows. */
function isFieldRow(row) {
    if (!row.matches('.row') || row.closest(SKIP)) return false;
    // A line grid keeps its own widths; a dialog opened from a table row does not.
    if (row.closest('table, .modal, .offcanvas')?.matches('table')) return false;
    const columns = columnsOf(row);

    return columns.some((col) => col.querySelector(CONTROL))
        && !columns.some((col) => col.querySelector('.row, .card, table, form'));
}

function labelWidth(col) {
    const label = col.querySelector('label, .form-label');
    if (!label) return 0;
    const range = document.createRange();
    range.selectNodeContents(label);
    const whiteSpace = label.style.whiteSpace;
    label.style.whiteSpace = 'nowrap';
    const width = range.getBoundingClientRect().width;
    label.style.whiteSpace = whiteSpace;

    return width;
}

/** What one column needs. `fixed` columns (buttons, ticks) keep their own size. */
function describe(col, rowWidth) {
    const box = col.getBoundingClientRect();
    const style = getComputedStyle(col);
    const gutter = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
    const controls = [...col.querySelectorAll(CONTROL)];
    const typed = controls.filter((el) => !['checkbox', 'radio'].includes(el.type));
    const item = {
        col,
        box,
        weight: box.width / rowWidth,
        full: box.width > rowWidth * 0.97,
        label: col.querySelector('label, .form-label')?.textContent ?? '',
    };

    if (!typed.length) {
        const width = col.style.width;
        col.style.width = 'max-content';
        item.min = Math.min(Math.ceil(col.getBoundingClientRect().width), 320);
        col.style.width = width;
        item.fixed = true;

        return item;
    }

    const need = Math.max(...typed.map((el) => {
        if (el.tagName === 'TEXTAREA') return 260;
        if (el.type === 'file') return 240;
        if (['date', 'month', 'time', 'datetime-local'].includes(el.type)) return 140;
        if (el.type === 'number' || el.readOnly) return 100;

        return 150;
    }));
    item.typing = typed.some((el) => el.tagName === 'TEXTAREA'
        || (['text', 'search'].includes(el.type) && !el.readOnly && !el.closest('.ts-wrapper')));
    // Two controls side by side in one column (an input group) need more room.
    const beside = typed.length > 1 ? 60 * (typed.length - 1) : 0;
    item.min = Math.ceil(Math.max(need + beside, Math.min(labelWidth(col), 240)) + gutter);

    return item;
}

function linesOf(items) {
    const lines = [];
    items.forEach((item) => {
        const line = lines[lines.length - 1];
        if (line && item.box.left > line[line.length - 1].box.left + 1) line.push(item);
        else lines.push([item]);
    });

    return lines;
}

const sum = (items, key) => items.reduce((total, item) => total + item[key], 0);

/** Splits the fields into `count` lines, in order, as evenly filled as possible. */
function balance(items, count, width) {
    const fits = (line) => line.length <= MAX_PER_LINE && sum(line, 'min') <= width;
    const target = sum(items, 'min') / count;
    const best = Array.from({ length: count + 1 }, () => Array(items.length + 1).fill(null));
    best[0][0] = { cost: 0, lines: [] };

    for (let used = 1; used <= count; used += 1) {
        for (let end = 1; end <= items.length; end += 1) {
            for (let start = 0; start < end; start += 1) {
                const before = best[used - 1][start];
                const line = items.slice(start, end);
                // Buttons stay beside a field rather than on a line of their own.
                if (!before || !fits(line) || line.every((item) => item.fixed)) continue;
                const next = items[end];
                const splitsRange = next && /\bfrom\b/i.test(items[end - 1].label) && /\bto\b/i.test(next.label);
                const cost = before.cost + (sum(line, 'min') - target) ** 2 + (splitsRange ? 1e9 : 0);
                if (!best[used][end] || cost < best[used][end].cost) {
                    best[used][end] = { cost, lines: [...before.lines, line] };
                }
            }
        }
    }

    return best[count][items.length]?.lines ?? null;
}

/** Shares one line's width by the columns' own proportions, never below `min`. */
function shareWidth(line, width) {
    const fields = line.filter((item) => !item.fixed);
    const taken = sum(line.filter((item) => item.fixed), 'min');
    let room = width - taken;
    let open = [...fields];
    const sizes = new Map();

    for (;;) {
        const weight = sum(open, 'weight');
        const tight = open.filter((item) => (room * item.weight) / weight < item.min);
        if (!tight.length || tight.length === open.length) break;
        tight.forEach((item) => {
            sizes.set(item, item.min);
            room -= item.min;
        });
        open = open.filter((item) => !tight.includes(item));
    }
    const weight = sum(open, 'weight');
    open.forEach((item) => sizes.set(item, (room * item.weight) / weight));

    return { taken, sizes };
}

function applyLine(line, width) {
    const { taken, sizes } = shareWidth(line, width);
    line.forEach((item) => {
        item.col.style.flex = '0 0 auto';
        item.col.style.maxWidth = 'none';
        // Rounded down, so a line never overflows by a fraction and wraps.
        item.col.style.width = item.fixed
            ? `${item.min}px`
            : `calc((100% - ${taken}px) * ${Math.floor((sizes.get(item) / (width - taken)) * 1e5) / 1e5})`;
    });
}

function fitGroup(items, width, isFilter) {
    const fields = items.filter((item) => !item.fixed);
    if (!fields.length) return;

    const lines = linesOf(items);
    const gapOf = (line) => 1 - sum(line, 'weight');
    if (!lines.some((line) => gapOf(line) > GAP)) return;

    if (fields.length === 1) {
        // One long field that stops short of the edge; a short one stays short.
        if (items.length === 1 && gapOf(items) < 0.51) applyLine(items, width);

        return;
    }

    if (lines.length === 1) {
        const widest = (width - sum(items.filter((item) => item.fixed), 'min')) / fields.length;
        if (widest <= SHARE_MAX[isFilter ? 'filter' : 'form']) {
            applyLine(items, width);

            return;
        }
        // Too wide to share: the typing boxes (search, remarks) take the spare room.
        const typing = fields.filter((item) => item.typing);
        if (!typing.length) return;
        const spare = gapOf(items) / typing.length;
        typing.forEach((item) => { item.weight += spare; });
        applyLine(items, width);

        return;
    }

    // Phone: at most two fields side by side, so pairs stay and the odd one fills its line.
    if (width < PHONE) {
        lines.filter((line) => gapOf(line) > GAP && line.some((item) => !item.fixed))
            .forEach((line) => applyLine(line, width));

        return;
    }

    for (let count = 1; count <= lines.length; count += 1) {
        const fitted = balance(items, count, width);
        if (fitted) {
            fitted.forEach((line) => applyLine(line, width));

            return;
        }
    }
}

function fitRow(row) {
    const state = states.get(row);
    const style = getComputedStyle(row);
    const width = row.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    const visible = columnsOf(row).filter((col) => getComputedStyle(col).display !== 'none');
    const signature = `${width}|${visible.map((col) => state.ids.get(col)).join()}`;
    if (width <= 0 || signature === state.signature) return;
    state.signature = signature;

    columnsOf(row).forEach((col) => {
        ['flex', 'max-width', 'width'].forEach((name) => col.style.removeProperty(name));
    });
    // Anything else in the row (a divider, a heading) has its own place: leave it all.
    if ([...row.children].some((el) => !columnsOf(row).includes(el) && el.getClientRects().length)) return;

    const isFilter = (row.closest('form')?.method ?? 'get') === 'get';
    let group = [];
    visible.map((col) => describe(col, width)).forEach((item) => {
        if (!item.full) {
            group.push(item);

            return;
        }
        fitGroup(group, width, isFilter);
        group = [];
    });
    fitGroup(group, width, isFilter);
}

function watch(row, observer) {
    let state = states.get(row);
    if (!state) {
        state = { ids: new WeakMap(), next: 0, signature: null };
        states.set(row, state);
        observer.observe(row);
    }
    columnsOf(row).forEach((col) => {
        if (state.ids.has(col)) return;
        state.ids.set(col, (state.next += 1));
        columnRow.set(col, row);
        observer.observe(col);
    });
}

export function initFitFields() {
    if (!('ResizeObserver' in window)) return;

    // Fires before the browser paints, also when a modal opens or a field is shown.
    const sizes = new ResizeObserver((entries) => {
        new Set(entries.map(({ target }) => columnRow.get(target) ?? target)).forEach(fitRow);
    });
    const watched = new Set();
    const add = (row) => {
        watched.add(row);
        watch(row, sizes);
    };
    const scan = (root) => {
        if (root.matches?.('.row') && isFieldRow(root)) add(root);
        root.querySelectorAll('.row').forEach((row) => isFieldRow(row) && add(row));
    };

    scan(document.body);

    // Labels and buttons were measured in the fallback font until Inter arrived.
    document.fonts?.ready.then(() => watched.forEach((row) => {
        states.get(row).signature = null;
        fitRow(row);
    }));

    // Rows a page adds later: another line, a filtered list, a loaded panel.
    new MutationObserver((changes) => {
        changes.forEach(({ target, addedNodes }) => {
            if (states.has(target)) watch(target, sizes);
            addedNodes.forEach((node) => node.nodeType === 1 && node.isConnected && scan(node));
        });
    }).observe(document.body, { childList: true, subtree: true });
}
