{{--
    The script that drives Edit PO and Re-generate PO on a generated PO's page: fetches the
    edit / re-generate preview, runs the edit panel (add and remove instructions, delivery
    destination) and sends the confirmed edit. Shared by Admin's PO Control page and the
    Supply Chain PO page (for the users Admin authorized to re-generate that PO).

    Expects on the page: #bookingShowAlert, #bookingShowPreviewContent, a button
    .booking-show-regenerate-start (and .booking-show-edit-start on Admin's) with data-url.
--}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const previewContent = document.getElementById('bookingShowPreviewContent');
    const alertBox = document.getElementById('bookingShowAlert');

    function showAlert(message, type = 'success') {
        if (!alertBox) return;
        alertBox.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show rounded-4" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
    }

    async function postJson(url, payload = {}) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        });
        const data = await response.json();
        if (!response.ok || data.success === false) throw new Error(data.message || 'Request failed.');
        return data;
    }

    function formDataToObject(formEl) {
        const payload = {};
        if (!formEl) return payload;
        const assign = (name, value) => {
            const parts = [];
            name.replace(/([^\[\]]+)|\[([^\]]*)\]/g, function (_, first, second) { parts.push(first ?? second); });
            let cursor = payload;
            parts.forEach(function (part, index) {
                const last = index === parts.length - 1;
                const nextPart = parts[index + 1];
                if (last) {
                    if (part === '') {
                        if (Array.isArray(cursor)) cursor.push(value);
                    } else if (Object.prototype.hasOwnProperty.call(cursor, part)) {
                        if (!Array.isArray(cursor[part])) cursor[part] = [cursor[part]];
                        cursor[part].push(value);
                    } else {
                        cursor[part] = value;
                    }
                    return;
                }
                if (part === '') return;
                if (!Object.prototype.hasOwnProperty.call(cursor, part)) cursor[part] = nextPart === '' ? [] : {};
                cursor = cursor[part];
            });
        };
        new FormData(formEl).forEach((value, name) => assign(name, value));
        return payload;
    }

    function setGenerateLoading(btn, loading) {
        if (!btn) return;
        if (loading) {
            btn.disabled = true;
            btn.classList.add('is-loading');
            const label = btn.dataset.loadingLabel || 'Saving...';
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>' + label;
        } else {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            const label = btn.getAttribute('aria-label') || 'Generate PO';
            const icon = btn.dataset.regenerate === '1' ? 'bi-arrow-repeat' : 'bi-check2-circle';
            btn.innerHTML = '<span class="bf-btn-generate-content"><i class="bi ' + icon + ' me-1"></i>' + label + '</span>';
        }
    }

    document.querySelector('.booking-show-edit-start')?.addEventListener('click', async function () {
        this.disabled = true;
        try {
            const data = await postJson(this.dataset.url, {});
            showAlert(data.message || 'PO edit panel ready.');
            if (data.preview_html && previewContent) previewContent.innerHTML = data.preview_html;
            previewContent?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            showAlert(error.message, 'danger');
        } finally {
            this.disabled = false;
        }
    });

    document.querySelector('.booking-show-regenerate-start')?.addEventListener('click', async function () {
        this.disabled = true;
        try {
            const data = await postJson(this.dataset.url, {});
            showAlert(data.message || 'Re-generate preview ready.');
            if (data.preview_html && previewContent) previewContent.innerHTML = data.preview_html;
            previewContent?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            showAlert(error.message, 'danger');
        } finally {
            this.disabled = false;
        }
    });

    previewContent?.addEventListener('click', async function (event) {
        const editToggle = event.target.closest('.booking-preview-edit-toggle');
        if (editToggle) {
            const box = editToggle.closest('.booking-format-preview-box');
            const panel = box?.querySelector('.booking-preview-edit-panel');
            panel?.classList.toggle('d-none');
            editToggle.innerHTML = panel && !panel.classList.contains('d-none')
                ? '<i class="bi bi-eye me-1" aria-hidden="true"></i>Hide Edit'
                : '<i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit Preview';
            return;
        }

        // The chips are positional, so they are rewritten after every add and
        // remove — otherwise deleting instruction 2 leaves the list reading
        // 1, 3, 4. Same helper as the Supply Chain screen.
        function renumberNotes(list) {
            list.querySelectorAll('.booking-preview-note-row').forEach(function (row, i) {
                const chip = row.querySelector('.bp-note-index');
                if (chip) chip.textContent = i + 1;
            });
        }

        // A new line carries its own "save as suggestion" tick — the one thing
        // the removed separate "New Instruction" box could do that an inline row
        // could not. The name index comes from a counter rather than the row
        // position, so removing a row never re-points a tick at another line.
        function buildNoteRow(list) {
            const i = Number(list.dataset.nextIndex || 0);
            list.dataset.nextIndex = i + 1;
            const row = document.createElement('div');
            row.className = 'booking-preview-note-row';
            // Must match the server-rendered row in preview.blade.php.
            row.innerHTML =
                '<span class="bp-note-index" aria-hidden="true"></span>'
                + '<div class="bp-note-body">'
                + '<textarea name="notes[' + i + ']" rows="2" class="form-control" placeholder="Instruction text"></textarea>'
                + '<label class="bp-note-save"><input type="checkbox" class="form-check-input" name="save_suggestion[' + i + ']" value="1"> Save as suggestion for future bookings</label>'
                + '</div>'
                + '<button type="button" class="bp-remove booking-preview-remove-note"><i class="bi bi-x-lg" aria-hidden="true"></i>Remove</button>';
            return row;
        }

        const addNoteBtn = event.target.closest('.booking-preview-add-note');
        if (addNoteBtn) {
            const panel = addNoteBtn.closest('.booking-preview-edit-panel');
            const list = panel?.querySelector('.booking-preview-notes-list');
            if (list) {
                list.appendChild(buildNoteRow(list));
                renumberNotes(list);
            }
            return;
        }

        const removeNoteBtn = event.target.closest('.booking-preview-remove-note');
        if (removeNoteBtn) {
            const list = removeNoteBtn.closest('.booking-preview-notes-list');
            const row = removeNoteBtn.closest('.booking-preview-note-row');
            if (row && list && list.querySelectorAll('.booking-preview-note-row').length > 1) {
                row.remove();
                renumberNotes(list);
            } else if (row) {
                row.querySelector('textarea').value = '';
                const save = row.querySelector('.bp-note-save input');
                if (save) save.checked = false;
            }
            return;
        }

        const cancelBtn = event.target.closest('.booking-preview-cancel');
        if (cancelBtn) {
            window.location.reload();
            return;
        }

        const generateBtn = event.target.closest('.preview-generate-po-btn');
        if (!generateBtn || generateBtn.classList.contains('is-loading')) return;
        const editForm = generateBtn.closest('.booking-preview-edit-form');
        const payload = editForm ? formDataToObject(editForm) : {};
        const isEdit = generateBtn.dataset.edit === '1';
        const isRegenerate = generateBtn.dataset.regenerate === '1';
        const confirmText = isEdit
            ? 'Save this PO edit? The PO number will stay the same.'
            : (isRegenerate ? 'Re-generate this PO? The PO number will stay the same and the revision count will increase.' : 'Generate this PO?');
        if (!window.confirm(confirmText)) return;

        setGenerateLoading(generateBtn, true);
        try {
            const data = await postJson(generateBtn.dataset.url, payload);
            showAlert(data.message || (isEdit ? 'PO edited successfully.' : 'PO re-generated successfully.'));
            if (data.preview_html && previewContent) previewContent.innerHTML = data.preview_html;
            setTimeout(function () { window.location.reload(); }, 1200);
        } catch (error) {
            showAlert('Unable to complete the request. Please try again or contact admin.', 'danger');
            setGenerateLoading(generateBtn, false);
        }
    });

    previewContent?.addEventListener('change', function (event) {
        const select = event.target.closest('.booking-delivery-destination-select');
        if (!select) return;
        const selected = select.options[select.selectedIndex];
        const panel = select.closest('.booking-preview-edit-panel');
        const nameInput = panel?.querySelector('.booking-delivery-destination-name');
        const detailsInput = panel?.querySelector('.booking-delivery-destination-details');
        if (nameInput) nameInput.value = selected?.dataset?.title || '';
        if (detailsInput && selected?.dataset?.details) detailsInput.value = selected.dataset.details;
        if (detailsInput && !select.value) detailsInput.value = '';
    });
});
</script>
