/**
 * The Back button in the top bar (layouts/_back-button.blade.php).
 *
 * Goes to the page the person came from, the way the browser's own Back does,
 * with two differences that suit this application:
 *   - filtering, sorting or saving on a page is not a "page": Back leaves the
 *     page in one press instead of undoing each filter;
 *   - pages with nothing to return to are passed over: a create / edit form
 *     that was already saved, a record that was deleted, and a page that
 *     answered a POST (the browser would ask to send the form again).
 *
 * With no earlier page (opened in a new tab, or from an email) the button is a
 * plain link to the page's parent.
 *
 * It also reloads a page that is returned to after something was saved, so a
 * list never shows the status from before the save.
 */

const PASSED_OVER = 'back.passedOver';
const LOADED_AT = 'back.loadedAt';
const SAVED_AT = 'back.savedAt';

const isEntryForm = (path) => /\/(create|edit)$/.test(path);

function read(key, fallback) {
    try {
        return JSON.parse(sessionStorage.getItem(key)) ?? fallback;
    } catch (e) {
        return fallback;
    }
}

function write(key, value) {
    try {
        sessionStorage.setItem(key, JSON.stringify(value));
    } catch (e) {
        // Storage is full or switched off: Back still works, only less tidily.
    }
}

/** Marks a page of this tab's history as one Back skips, or clears the mark. */
function passOver(key, skip) {
    const others = read(PASSED_OVER, []).filter((entry) => entry !== key);
    write(PASSED_OVER, (skip ? [...others, key] : others).slice(-50));
}

/** Runs the way back, or null when there is no earlier page in this tab. */
function wayBack() {
    const nav = window.navigation;

    if (nav?.currentEntry) {
        const passedOver = read(PASSED_OVER, []);
        const entry = nav.entries().slice(0, nav.currentEntry.index).reverse().find(function (item) {
            if (!item.url) return false;
            const path = new URL(item.url).pathname;
            return path !== location.pathname && path !== '/login' && !passedOver.includes(item.key);
        });
        return entry ? () => nav.traverseTo(entry.key) : null;
    }

    // Older browsers: one step back, when that step is a page of ours.
    if (history.length > 1 && document.referrer) {
        const from = new URL(document.referrer);
        if (from.origin === location.origin && from.pathname !== location.pathname && from.pathname !== '/login') {
            return () => history.back();
        }
    }
    return null;
}

export function initBackButton() {
    const key = () => window.navigation?.currentEntry?.key ?? location.href;

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'post') return;
        write(SAVED_AT, Date.now());
        const deletes = form.elements.namedItem('_method')?.value?.toUpperCase() === 'DELETE';
        if (deletes || isEntryForm(location.pathname)) passOver(key(), true);
    });

    window.addEventListener('pageshow', function (event) {
        const button = document.getElementById('appBack');
        if (!button) return;

        const loadedAt = read(LOADED_AT, {});
        const returned = event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward';

        // A half-filled form is left as it is, and a page that answered a POST
        // cannot be reloaded without the browser asking to send it again.
        if (returned && 'canRefresh' in button.dataset && !isEntryForm(location.pathname)
            && loadedAt[key()] && read(SAVED_AT, 0) > loadedAt[key()]) {
            location.reload();
            return;
        }
        if (!returned || !loadedAt[key()]) {
            const others = Object.entries(loadedAt).filter(([entry]) => entry !== key()).slice(-49);
            write(LOADED_AT, Object.fromEntries([...others, [key(), Date.now()]]));
        }

        // On screen again (say, a mistake to correct in the form): a page to return to.
        passOver(key(), !('canRefresh' in button.dataset));

        if (wayBack()) button.hidden = false;
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest?.('#appBack');
        if (!button || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        const goBack = wayBack();
        if (!goBack) return;
        event.preventDefault();
        goBack();
    });
}
