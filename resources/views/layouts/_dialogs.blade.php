{{--
    Every confirmation, message box and pop-up note in the app, in one place.
    The browser's own alert() / confirm() boxes are not used anywhere
    (tests/Feature/AppDialogsTest.php keeps it that way).

    1. A form, or one of its submit buttons, that must ask first:

        data-confirm-message   "Delete this file? It cannot be undone."
                               The question becomes the title, the rest the text.
        data-confirm-title     optional, when the question is not in the message
        data-confirm-label     optional, text of the confirm button
        data-confirm-tone      optional: danger | warning | primary
        data-confirm-unless    optional: do not ask while this checkbox is ticked
        data-confirm-count     optional: field name; {count} in the message becomes
                               the number of ticked boxes with that name

    2. From a script (all return at once; the first two are awaited):

        if (!await appConfirm('Delete this draft?')) return;
        appAlert('Select a PO first.');
        appToast('Draft saved.', 'success');     // success | info | warning | danger

    Included first in <body>, so a click made while a long page is still
    loading is already asked about. <dialog> sits above every modal and panel.
--}}
<dialog class="app-dialog" id="appDialog" role="alertdialog" aria-labelledby="appDialogTitle" aria-describedby="appDialogText">
    <div class="app-dialog-body">
        <span class="app-dialog-icon"><i class="bi" id="appDialogIcon" aria-hidden="true"></i></span>
        <div class="app-dialog-copy">
            <h2 class="app-dialog-title" id="appDialogTitle"></h2>
            <p class="app-dialog-text" id="appDialogText"></p>
        </div>
    </div>
    <div class="app-dialog-actions">
        <button type="button" class="btn btn-light border" id="appDialogCancel"></button>
        <button type="button" class="btn btn-light border" id="appDialogAlt"></button>
        <button type="button" class="btn" id="appDialogOk"></button>
    </div>
</dialog>
<script>
(function () {
    const dialog = document.getElementById('appDialog');
    const part = (name) => document.getElementById('appDialog' + name);

    // First word of the question -> button text, icon and colour.
    const VERBS = {
        delete:   ['Delete', 'bi-trash3', 'danger'],
        remove:   ['Remove', 'bi-trash3', 'danger'],
        reject:   ['Reject', 'bi-x-octagon', 'danger'],
        discard:  ['Discard', 'bi-trash3', 'danger'],
        cancel:   ['Yes, cancel', 'bi-x-octagon', 'danger'],
        clear:    ['Clear', 'bi-eraser', 'warning'],
        change:   ['Change', 'bi-arrow-left-right', 'warning'],
        edit:     ['Edit', 'bi-pencil-square', 'warning'],
        undo:     ['Undo', 'bi-arrow-counterclockwise', 'warning'],
        finalize: ['Finalize', 'bi-lock', 'warning'],
        send:     ['Send', 'bi-send', 'primary'],
        save:     ['Save', 'bi-check2-circle', 'primary'],
        duplicate: ['Duplicate', 'bi-copy', 'primary'],
        generate: ['Generate', 'bi-file-earmark-check', 'primary'],
        're-generate': ['Re-generate', 'bi-arrow-repeat', 'primary'],
    };
    const TONE_ICONS = { danger: 'bi-exclamation-triangle', warning: 'bi-exclamation-triangle', primary: 'bi-question-circle' };

    // "Delete this file? It cannot be undone." -> title + text.
    function split(options) {
        let title = options.title || '';
        let text = options.message || '';
        if (!title) {
            const match = text.match(/^((?:(?![.!]\s)[^?])+\?)\s*([\s\S]*)$/);
            if (match && match[1].length <= 140) { title = match[1]; text = match[2]; }
        }
        return { title: title, text: text };
    }

    let finish = null;

    function open(options) {
        if (finish) finish('cancel');

        const copy = split(options);
        const verb = VERBS[(copy.title.match(/^[\w-]+/) || [''])[0].toLowerCase()] || [];
        const tone = options.tone || verb[2] || 'primary';
        const isCancelling = verb === VERBS.cancel;

        part('Title').textContent = copy.title || 'Are you sure?';
        part('Text').textContent = copy.text;
        part('Text').hidden = !copy.text;
        part('Icon').className = 'bi ' + (options.icon || verb[1] || TONE_ICONS[tone]);
        dialog.dataset.tone = tone;

        part('Ok').textContent = options.label || verb[0] || 'Yes, continue';
        part('Ok').className = 'btn btn-' + (tone === 'danger' ? 'danger' : 'primary');
        part('Alt').textContent = options.altLabel || '';
        part('Alt').hidden = !options.altLabel;
        part('Cancel').textContent = options.cancelLabel || (isCancelling ? 'No, keep it' : 'Cancel');
        part('Cancel').hidden = !!options.alert;

        return new Promise(function (resolve) {
            finish = function (answer) {
                finish = null;
                if (dialog.open) dialog.close();
                resolve(answer);
            };
            dialog.showModal();
            // On something that cannot be undone, a stray Enter must not do it.
            (tone === 'danger' && !options.alert ? part('Cancel') : part('Ok')).focus();
        });
    }

    const answer = (value) => () => { if (finish) finish(value); };
    part('Ok').addEventListener('click', answer('ok'));
    part('Alt').addEventListener('click', answer('alt'));
    part('Cancel').addEventListener('click', answer('cancel'));
    // Esc. The event arrives late: by then a follow-up question may already be
    // open in this same box, and that one must not be answered by it.
    dialog.addEventListener('close', function () { if (!dialog.open) answer('cancel')(); });
    // A click on the dim area outside the box closes it.
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) answer('cancel')();
    });
    // Escape here closes this box only, not the panel or selection behind it,
    // and a click here is not a "click outside" for the menus on the page.
    ['keydown', 'mousedown', 'click'].forEach(function (type) {
        dialog.addEventListener(type, (event) => event.stopPropagation());
    });

    const asOptions = (message, options) => Object.assign({}, typeof message === 'string' ? { message: message } : message, options);

    /** Resolves to 'ok', 'alt' (the extra button) or 'cancel'. */
    window.appChoose = (options) => open(options);

    /** Resolves to true only when the person confirms. */
    window.appConfirm = (message, options) => open(asOptions(message, options)).then((result) => result === 'ok');

    /** A message with one OK button, for something that stops the person. */
    window.appAlert = (message, options) => open(Object.assign(
        { title: 'Please check', tone: 'warning', icon: 'bi-exclamation-triangle', label: 'OK, got it', alert: true },
        asOptions(message, options)
    )).then(() => undefined);

    // --- Forms that ask before they submit ---------------------------------
    // Caught on the way down, before the form's own listeners: those then run
    // once, after the answer, and never for a form the person backed out of.
    let confirmedForm = null;

    document.addEventListener('submit', function (event) {
        const form = event.target;
        const submitter = event.submitter;
        const source = submitter && submitter.hasAttribute('data-confirm-message') ? submitter : form;

        if (!source.hasAttribute('data-confirm-message') || confirmedForm === form) return;

        const data = source.dataset;
        const unless = data.confirmUnless && document.querySelector(data.confirmUnless);
        if (data.confirmUnless && (!unless || unless.checked)) return;

        event.preventDefault();
        event.stopImmediatePropagation();

        let message = data.confirmMessage;
        if (data.confirmCount) {
            const ticked = Array.from(form.elements).filter((field) => field.name === data.confirmCount && field.checked);
            message = message.replace('{count}', ticked.length);
        }

        window.appConfirm({
            title: data.confirmTitle, message: message, label: data.confirmLabel, tone: data.confirmTone,
        }).then(function (confirmed) {
            if (!confirmed || !form.isConnected) return;
            confirmedForm = form;
            try {
                form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            } finally {
                confirmedForm = null;
            }
        });
    }, true);

    // --- Pop-up notes, top right -------------------------------------------
    const TOASTS = {
        success: ['Success', 'bi-check-lg'],
        info: ['Note', 'bi-info-lg'],
        warning: ['Please check', 'bi-exclamation-lg'],
        error: ['Error', 'bi-x-lg'],
    };

    function stack() {
        let wrapper = document.querySelector('.app-flash-wrapper');
        if (!wrapper) {
            wrapper = document.createElement('div');
            wrapper.className = 'app-flash-wrapper';
            document.body.appendChild(wrapper);
        }
        return wrapper;
    }

    /** Close button, and a timer (when it has one) that waits while the mouse is on it. */
    function arm(toast, duration) {
        let timer = null;
        const hide = function () {
            clearTimeout(timer);
            toast.classList.add('is-leaving');
            setTimeout(() => toast.remove(), 220);
        };

        toast.querySelector('.app-flash-close').addEventListener('click', hide);
        if (!duration) return;

        const bar = document.createElement('div');
        bar.className = 'app-flash-progress';
        bar.style.animationDuration = duration + 'ms';
        toast.appendChild(bar);

        timer = setTimeout(hide, duration);
        toast.addEventListener('mouseenter', function () { clearTimeout(timer); bar.remove(); });
        toast.addEventListener('mouseleave', function () { timer = setTimeout(hide, 2500); });
    }

    // Long enough to read: a longer message stays longer.
    const readingTime = (text, least) => Math.max(least, 2000 + text.length * 60);

    window.appToast = function (message, type) {
        const kind = type === 'danger' ? 'error' : (TOASTS[type] ? type : 'info');
        const toast = document.createElement('div');
        toast.className = 'app-flash-alert app-flash-' + kind;
        toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        toast.innerHTML = '<div class="app-flash-icon"><i class="bi ' + TOASTS[kind][1] + '" aria-hidden="true"></i></div>'
            + '<div class="app-flash-content"><h6 class="app-flash-title">' + TOASTS[kind][0] + '</h6><p class="app-flash-text"></p></div>'
            + '<button type="button" class="app-flash-close" aria-label="Close message">&times;</button>';
        toast.querySelector('.app-flash-text').textContent = message;

        const wrapper = stack();
        wrapper.appendChild(toast);
        while (wrapper.children.length > 4) wrapper.firstElementChild.remove();
        arm(toast, readingTime(String(message), kind === 'success' || kind === 'info' ? 5000 : 9000));
    };

    // Messages that came with the page. Many screens also print the same text in
    // the page itself; it is shown once: good news as the note, a problem in the
    // page, where it stays. A problem shown as a note stays until it is closed.
    document.addEventListener('DOMContentLoaded', function () {
        const textOf = function (el) {
            const copy = el.cloneNode(true);
            copy.querySelectorAll('.visually-hidden').forEach((hidden) => hidden.remove());
            return copy.textContent.replace(/\s+/g, ' ').trim();
        };
        const printed = Array.from(document.querySelectorAll('.content .alert'));

        document.querySelectorAll('.app-flash-wrapper .app-flash-alert').forEach(function (toast) {
            const text = textOf(toast.querySelector('.app-flash-text'));
            const same = printed.filter((alert) => textOf(alert) === text);
            const passing = toast.matches('.app-flash-success, .app-flash-info');

            if (same.length && !passing) { toast.remove(); return; }
            same.forEach((alert) => alert.remove());
            arm(toast, passing ? readingTime(text, 5000) : 0);
        });
    });
})();
</script>
