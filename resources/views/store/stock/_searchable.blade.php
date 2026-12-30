{{--
    Type-to-search dropdowns for the General Stock screens.

    <select class="js-searchable"> becomes a searchable list.
    <select class="js-creatable"> is searchable AND lets the user type a value
        that is not in the list yet. A typed value is submitted as "new:<name>";
        the controller resolves it against the master table and creates the row
        if it is genuinely new (see ResolvesIssueSetupMasters), so it appears as
        an ordinary suggestion next time.

    The item master runs to well over a thousand consumables and the Indent
    Person master to a couple of hundred names, so a plain <select> is not
    usable for store staff.

    TomSelect is already a project dependency (used by Bulk Issue and Bookings);
    this loads the same version from the CDN those screens use.
--}}
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">

<style>
    /* ------------------------------------------------------------------
     * TomSelect copies the original <select>'s class list onto the wrapper
     * it builds, so .ts-wrapper ends up carrying .form-select / .form-control.
     * The TomSelect bootstrap5 theme already tries to neutralise that, but
     * this app's components.css declares border-radius and border-color on
     * .form-select with !important, which wins — leaving the wrapper drawing
     * a box while .ts-control inside draws a second one. The text then sits
     * squeezed between two borders with Bootstrap's caret image over it.
     *
     * Strip the chrome off the wrapper and let .ts-control own it.
     * ------------------------------------------------------------------ */
    .ts-wrapper.form-select,
    .ts-wrapper.form-control {
        /* Keep the border, radius and background so the field still looks like
           every other input in the app — only remove the two things that cause
           the overlap: Bootstrap's caret image, painted on top of the text
           TomSelect draws itself, and the padding it reserves for that caret
           (.ts-control does its own padding). */
        background-image: none !important;
        padding: 0 !important;
        height: auto !important;
        display: flex;
        align-items: center;
    }

    /* The wrapper owns the box, so the inner control must not draw a second. */
    .ts-wrapper.form-select .ts-control,
    .ts-wrapper.form-control .ts-control {
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        min-height: 0 !important;
        width: 100%;
        padding: .3rem .65rem !important;
    }

    .ts-wrapper.form-select-sm .ts-control,
    .ts-wrapper.form-control-sm .ts-control {
        padding: .2rem .55rem !important;
        font-size: 12.5px;
    }

    .ts-wrapper.focus,
    .ts-wrapper.dropdown-active {
        border-color: #60a5fa !important;
        box-shadow: 0 0 0 .2rem rgba(37, 99, 235, .10);
    }

    .ts-wrapper.disabled { background-color: #f1f5f9 !important; }

    /* Single-select: while the user is typing, the previously selected label
       must get out of the way or the two overlap in the same box. */
    .ts-wrapper.single.input-active .ts-control > .item { display: none; }
    .ts-wrapper.single .ts-control > .item { line-height: 1.35; }

    /* Item lists that carry a SKU (data-sku-labels): the SKU is a quiet badge in
       front of the name, the same width on every row so the names line up. */
    .gx-sku-option { display: flex; align-items: baseline; gap: .65rem; }
    .gx-sku-badge {
        flex: 0 0 6.2rem; font-size: .72rem; font-weight: 700; letter-spacing: .02em;
        color: #64748b; font-variant-numeric: tabular-nums; white-space: nowrap;
    }
    .gx-sku-name { min-width: 0; }
    .ts-wrapper .ts-control > .item { max-width: 100%; }

    /* Focused but not yet typing: keep showing what is selected. Without this the box went blank the moment it was clicked or
       tabbed into while the SKU and Uom beside it were still filled, and the
       name only came back on leaving the field — it looked as though nothing
       had been chosen. The label is hidden again as soon as something is typed
       (gx-typing, set below), and is back the moment an option is picked. */
    .ts-wrapper.single.input-active:not(.gx-typing) .ts-control { position: relative; }
    .ts-wrapper.single.input-active:not(.gx-typing) .ts-control > .item {
        display: block;
        position: absolute;
        top: 50%;
        left: .75rem;
        right: 1.6rem;
        transform: translateY(-50%);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        pointer-events: none;
    }
    /* Only the empty choice ("Select supplier…") reads as a placeholder. A real
       choice keeps the normal text colour, so it is plainly chosen right away. */
    .ts-wrapper.single.input-active:not(.gx-typing) .ts-control > .item[data-value=""] { color: #64748b; }

    /* The dropdown is rendered on <body> (see dropdownParent below) so it can
       never be clipped by a scrolling ancestor. It therefore needs to sit
       above cards, sticky headers and modals. */
    .ts-dropdown {
        z-index: 1080;
        border: 1px solid #dbe4f0;
        border-radius: 12px;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .14);
        font-size: 13px;
        margin-top: 4px;
        overflow: hidden;
    }
    /* Item lists with a SKU: the list opens wider than the (often narrow) box it
       hangs from, so the SKU and the whole item name read on one line. */
    .ts-dropdown.gx-wide { min-width: min(560px, calc(100vw - 24px)); max-width: calc(100vw - 24px); }
    .ts-dropdown.gx-wide .gx-sku-name { overflow-wrap: anywhere; }
    .ts-dropdown .option { padding: .4rem .7rem; }
    .ts-dropdown .active { background: #dbeafe; color: #1d4ed8; }
    .ts-dropdown .create { padding: .4rem .7rem; }
    .ts-dropdown .no-results { padding: .5rem .7rem; color: #64748b; }
</style>

<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
    (function () {
        // Must match ResolvesIssueSetupMasters::NEW_VALUE_PREFIX.
        var NEW_PREFIX = 'new:';

        var KEY_TAB = 9;
        var KEY_RETURN = 13;
        var KEY_UP = 38;
        var KEY_DOWN = 40;

        /**
         * Tab picks the highlighted option, then moves on to the next field.
         *
         * Store staff enter a requisition from the keyboard: type a few letters,
         * see the name they want, Tab to the next box. Without this, Tab left the
         * field with nothing chosen and the typing was thrown away.
         *
         * TomSelect ships `selectOnTab`, but it calls preventDefault() so focus
         * stays put — the operator then has to press Tab a second time. We want
         * both halves: select, and carry on to the next field. So the key is
         * handled here and the event is deliberately left alone afterwards, which
         * lets the browser do its own Tab navigation.
         *
         * Hooked by replacing the instance's onKeyDown rather than by adding a
         * listener to a particular element: TomSelect calls `self.onKeyDown(e)`
         * through the instance at event time, and which element it listens on
         * differs between its two control layouts. Going through the method is
         * correct for both. Enter, arrows, Escape and every other key fall
         * through to the original untouched.
         */
        function enableTabToSelect(self, userDrove, markUserDrove) {
            var parentKeyDown = self.onKeyDown;

            self.onKeyDown = function (e) {
                if (e.keyCode === KEY_UP || e.keyCode === KEY_DOWN) {
                    markUserDrove();
                    return parentKeyDown.call(self, e);
                }

                // Ctrl/Alt/Meta+Tab belongs to the browser, not to us.
                if (e.keyCode !== KEY_TAB || e.ctrlKey || e.altKey || e.metaKey) {
                    return parentKeyDown.call(self, e);
                }

                var option = self.activeOption;

                // canSelect() checks the list is open and the option is really
                // in it. Guarded because the CDN build is pinned a few minor
                // versions behind the one this was read from.
                var selectable = typeof self.canSelect === 'function'
                    ? self.canSelect(option)
                    : !!(self.isOpen && option && self.dropdown_content.contains(option));

                if (!userDrove() || !selectable) {
                    // Nothing the user highlighted — plain Tab, no forced pick.
                    return parentKeyDown.call(self, e);
                }

                // Handles the "Add <name> to the list" row too: onOptionSelect
                // routes a .create option into createItem() itself, so a typed
                // new master name is kept on Tab exactly as it is on Enter.
                self.onOptionSelect(e, option);
                self.close();

                // No preventDefault, on purpose — the browser moves focus.
            };
        }

        function build(el, creatable) {
            if (el.tomselect) { return; }

            // Did the user drive the highlight on this field, by typing a search
            // or walking the list with the arrow keys?
            //
            // TomSelect highlights an option every time the list is refreshed,
            // including the moment it opens, so there is always an "active"
            // option whether the user asked for one or not. Selecting that on
            // Tab unconditionally would mean clicking into an empty field and
            // tabbing straight out silently picks whatever happened to be first.
            // The flag is what separates a highlight the user aimed at from one
            // the widget put there. Reset every time the list opens.
            var userDroveHighlight = false;

            var options = {
                maxOptions: null,
                allowEmptyOption: true,
                // Render the dropdown on <body> rather than inside the wrapper.
                // A select inside a .table-responsive is otherwise clipped:
                // Bootstrap sets overflow-x:auto there, and CSS then computes
                // overflow-y to auto as well, so the list is cut off at the
                // bottom of the table instead of overflowing past it.
                dropdownParent: 'body',
                // Blank the search box on open so the list is not filtered by
                // whatever is already selected.
                onFocus: function () {
                    this.setTextboxValue('');
                    // Nothing typed yet: the selected label stays visible.
                    this.wrapper.classList.remove('gx-typing');
                },
                // With the dropdown rendered on <body> it is no longer a child
                // of the control, so TomSelect's own outside-click handling can
                // leave a previous one open — two lists float over the page at
                // once. Closing the others on open keeps it to one.
                onDropdownOpen: function () {
                    userDroveHighlight = false;

                    if (this.input.hasAttribute('data-sku-labels')) {
                        var dd = this.dropdown;
                        dd.classList.add('gx-wide');

                        // Keep the wider list on screen: TomSelect anchors it to
                        // the box's left edge, which may be near the right side.
                        window.requestAnimationFrame(function () {
                            var box = dd.getBoundingClientRect();
                            var over = box.right - (window.innerWidth - 12);

                            if (over > 0) {
                                dd.style.left = Math.max(8, box.left - over) + 'px';
                            }
                        });
                    }

                    var self = this;
                    document.querySelectorAll('select.tomselected').forEach(function (el) {
                        if (el.tomselect && el.tomselect !== self) { el.tomselect.close(); }
                    });
                },
                // Typing a search counts as aiming at the highlight.
                onType: function () { userDroveHighlight = true; },
                onInitialize: function () {
                    var self = this;

                    enableTabToSelect(this, function () { return userDroveHighlight; }, function () { userDroveHighlight = true; });

                    // The selected label gives way once the user types, and comes
                    // back if they clear what they typed.
                    var syncTyping = function () {
                        self.wrapper.classList.toggle('gx-typing', self.control_input.value !== '');
                    };
                    this.control_input.addEventListener('input', syncTyping);

                    // Picking an option empties the search box from code, which
                    // fires no "input" event. Without this the box stayed marked
                    // as typing, and the choice was hidden until the user moved
                    // on to the next field.
                    var parentSetTextboxValue = this.setTextboxValue;
                    this.setTextboxValue = function () {
                        parentSetTextboxValue.apply(self, arguments);
                        syncTyping();
                    };
                },
            };

            if (creatable) {
                options.create = function (input) {
                    var name = input.trim();
                    if (!name) { return false; }

                    // The value carries the marker; the label stays clean so
                    // the user sees exactly what they typed.
                    return { value: NEW_PREFIX + name, text: name };
                };
                options.createFilter = function (input) {
                    var wanted = input.trim().toLowerCase();
                    if (!wanted) { return false; }

                    // Do not offer "add new" for something already in the list —
                    // that is how duplicate spellings get in.
                    return !Object.keys(this.options).some(function (key) {
                        return (this.options[key].text || '').trim().toLowerCase() === wanted;
                    }, this);
                };
                options.render = {
                    option_create: function (data, escape) {
                        return '<div class="create">Add <strong>' + escape(data.input) + '</strong> to the list</div>';
                    },
                };
            }

            // A <select multiple> becomes a chip list: each chosen value is
            // drawn as a tag with its own "×", so the user removes one
            // without reopening the list. (Admin > Departments role picker.)
            if (el.multiple) {
                options.plugins = ['remove_button'];
                options.hideSelected = true;
                options.closeAfterSelect = false;

                // Enter while the list is closed would otherwise reach the
                // browser as an implicit form submit — a user typing a name
                // that matches nothing must not save the whole form.
                options.onInitialize = (function (inherited) {
                    return function () {
                        if (inherited) { inherited.call(this); }
                        var parentKeyDown = this.onKeyDown;
                        var self = this;
                        this.onKeyDown = function (e) {
                            if (e.keyCode === KEY_RETURN && !self.isOpen) { e.preventDefault(); return; }
                            return parentKeyDown.call(self, e);
                        };
                    };
                })(options.onInitialize);

                // data-chip-separator="…": the option text before it is the
                // chip; the rest is a note that belongs only in the list
                // ("Cutting — now in Production" → chip "Cutting").
                var separator = el.getAttribute('data-chip-separator');
                if (separator) {
                    options.render = options.render || {};
                    options.render.item = function (data, escape) {
                        return '<div>' + escape(String(data.text).split(separator)[0].trim()) + '</div>';
                    };
                }

                // OPT-IN: data-checkboxes on the <select multiple> draws a
                // checkbox beside every option, keeps chosen options in the
                // list (so they can be un-ticked there), and adds a
                // "Select all · Clear" row at the top. Without the attribute
                // nothing here runs, so every existing chip select is
                // unchanged.
                if (el.hasAttribute('data-checkboxes')) {
                    options.plugins = {
                        remove_button: {},
                        checkbox_options: {},
                        dropdown_header: {
                            html: function () {
                                return '<div class="ts-select-all d-flex justify-content-between px-2 py-1 border-bottom small">'
                                    + '<a href="#" data-ts-select="all">Select all</a>'
                                    + '<a href="#" data-ts-select="none">Clear</a></div>';
                            },
                        },
                    };
                    options.hideSelected = false;

                    options.onInitialize = (function (inherited) {
                        return function () {
                            if (inherited) { inherited.call(this); }
                            var self = this;
                            // mousedown, not click: a click would blur the
                            // control and close the list first.
                            self.dropdown.addEventListener('mousedown', function (e) {
                                var link = e.target.closest('[data-ts-select]');
                                if (!link) { return; }
                                e.preventDefault();
                                if (link.getAttribute('data-ts-select') === 'all') {
                                    self.setValue(Object.keys(self.options));
                                } else {
                                    self.clear();
                                }
                                self.refreshOptions(false);
                            });
                        };
                    })(options.onInitialize);
                }
            }

            // OPT-IN: data-sku-labels on an item select whose option text reads
            // "SKU — Item name". The SKU already has a column of its own beside
            // the select, so the CHOSEN item shows its name only (one line, no
            // repeat), while the list keeps the SKU as a quiet badge in front of
            // each name. Search still matches the whole text, SKU included.
            if (el.hasAttribute('data-sku-labels')) {
                var splitSku = function (text) {
                    var match = /^(\S+) \u2014 ([\s\S]*)$/.exec(String(text));

                    return match ? { sku: match[1], name: match[2] } : { sku: '', name: String(text) };
                };

                options.render = options.render || {};
                options.render.item = function (data, escape) {
                    return '<div>' + escape(splitSku(data.text).name) + '</div>';
                };
                options.render.option = function (data, escape) {
                    var parts = splitSku(data.text);

                    return '<div class="gx-sku-option">'
                        + '<span class="gx-sku-badge">' + escape(parts.sku || '\u2014') + '</span>'
                        + '<span class="gx-sku-name">' + escape(parts.name) + '</span></div>';
                };
            }

            new TomSelect(el, options);
        }

        function init(root) {
            if (!window.TomSelect) { return; }

            root = root || document;
            // data-lazy-items: the screen builds this select itself, on first use
            // (the requisition form, whose lines would otherwise each build a widget
            // over the whole item list up front).
            root.querySelectorAll('select.js-searchable:not([data-lazy-items])').forEach(function (el) { build(el, false); });
            root.querySelectorAll('select.js-creatable:not([data-lazy-items])').forEach(function (el) { build(el, true); });
        }

        // Exposed so a screen that adds rows after load (the multi-item Record
        // Issue form) can wire up the selects it just created.
        window.gxInitSearchable = init;

        // Build one select now: for a data-lazy-items select, once its options are in.
        window.gxBuildSearchable = function (el) {
            if (window.TomSelect) { build(el, el.classList.contains('js-creatable')); }
        };

        function start() {
            // Fields outside a modal, built once up front.
            document.querySelectorAll('select.js-searchable:not([data-lazy-items]), select.js-creatable:not([data-lazy-items])').forEach(function (el) {
                if (!el.closest('.modal')) { build(el, el.classList.contains('js-creatable')); }
            });

            // Fields inside a modal are built when that modal is first opened.
            // A page listing 25 items carries 25 hidden edit forms; building
            // them all up front is wasted work, and TomSelect measures a hidden
            // element badly, which leaves the dropdown mis-positioned.
            document.addEventListener('shown.bs.modal', function (event) { init(event.target); });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start);
        } else {
            start();
        }
    })();
</script>
