/*
 * MartCode Advanced Search - panel behaviour.
 *
 * Deliberately self-contained. No jQuery, no module system, no globals read
 * from the page: a bundle that expects its host to have declared USER_ID or to
 * have loaded a particular library is a bundle that only works in one
 * application.
 *
 * Everything it needs comes off the panel root, and every query is scoped to
 * that root - which is why these attribute names can be fixed while CSS
 * classes and element ids carry the configurable prefix. Two panels with two
 * prefixes can sit on one page without knowing about each other.
 *
 * Load it once, anywhere. It binds on DOMContentLoaded and again whenever
 * mcasSearchInit() is called, so panels arriving over AJAX still work.
 */
(function (window, document) {
    'use strict';

    var PANEL = '[data-mcas-panel]';

    /*
     * Storage is a convenience, never a dependency. Safari in private mode
     * throws on write, some browsers throw on read, and an operator with
     * storage disabled must still get a working panel - just one that forgets
     * their column choices.
     */
    function read(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function write(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (e) {
            /* full, disabled or private: the panel works without it */
        }
    }

    /*
     * Listen for a change the way both worlds fire it.
     *
     * Widgets built on jQuery announce a change through jQuery's own event
     * system - $(el).trigger('change') - and that never reaches a listener
     * added with addEventListener. A select upgraded by the host skin would
     * therefore change under us in complete silence.
     *
     * Both are bound. A real change from the operator fires the native
     * listener and, because jQuery listens natively too, the jQuery one as
     * well; handlers here are written to survive running twice.
     */
    function onChange(element, handler) {
        element.addEventListener('change', handler);

        if (window.jQuery) {
            window.jQuery(element).on('change', handler);
        }
    }

    function column(panel, field) {
        var columns = panel.querySelectorAll('[data-mcas-column]');
        for (var i = 0; i < columns.length; i++) {
            if (columns[i].getAttribute('data-mcas-column') === field) {
                return columns[i];
            }
        }
        return null;
    }

    function init(panel) {
        if (panel.hasAttribute('data-mcas-ready')) {
            return;
        }
        panel.setAttribute('data-mcas-ready', '');

        bindCollapse(panel);
        bindCascade(panel);
        bindCopy(panel);
        bindKeep(panel);

        var prefix = panel.getAttribute('data-mcas-prefix') || 'mas';
        var scope = panel.getAttribute('data-mcas-scope') || '';

        var toggles = panel.querySelectorAll('[data-mcas-toggle]');

        for (var i = 0; i < toggles.length; i++) {
            (function (box) {
                var field = box.getAttribute('data-mcas-toggle');
                var col = column(panel, field);
                var key = prefix + ':' + scope + ':' + field;

                if (col === null) {
                    return;
                }

                /*
                 * A field carrying a value stays open whatever was stored. An
                 * active filter the operator cannot see is the worst state
                 * this screen can be in, so the server locks the column and
                 * the checkbox comes back disabled.
                 */
                if (col.hasAttribute('data-mcas-locked')) {
                    return;
                }

                var stored = read(key);
                if (stored !== null) {
                    box.checked = stored === '1';
                    col.hidden = !box.checked;

                    /*
                     * Tell whatever is drawing this checkbox that it moved.
                     *
                     * Admin skins replace checkboxes with their own markup and
                     * hide the real input; setting .checked in script leaves
                     * the drawn box showing the old state, so the column opens
                     * while its tick still looks empty. A change event is the
                     * one thing every such plugin listens to, and it costs
                     * nothing where there is no plugin at all.
                     *
                     * Dispatched before our own listener is attached, so this
                     * does not count as the operator changing anything.
                     */
                    box.dispatchEvent(new window.Event('change', { bubbles: true }));
                }

                onChange(box, function () {
                    col.hidden = !box.checked;
                    /*
                     * Both states are stored, not just the open one. Storing
                     * only "open" means closing a field that is open by
                     * default silently reopens on the next page load, and the
                     * operator closes it again, forever.
                     */
                    write(key, box.checked ? '1' : '0');
                });
            }(toggles[i]));
        }
    }

    /*
     * Copy: the address bar already holds the search. Putting it on the
     * clipboard beats teaching operators to select a URL by hand.
     */
    function bindCopy(panel) {
        var button = panel.querySelector('[data-mcas-copy]');
        if (button === null) {
            return;
        }

        button.addEventListener('click', function () {
            var url = window.location.href;
            var done = function () {
                var was = button.innerHTML;
                button.innerHTML = button.getAttribute('data-mcas-copied') || 'OK';
                window.setTimeout(function () { button.innerHTML = was; }, 1500);
            };

            if (window.navigator.clipboard && window.isSecureContext) {
                window.navigator.clipboard.writeText(url).then(done, function () { window.prompt('', url); });
                return;
            }

            // Plain HTTP, or a browser without the API: show it instead of
            // failing silently, which is the one thing a copy button must not
            // do.
            window.prompt('', url);
        });
    }

    /*
     * Keep: name the search you are looking at.
     *
     * The token is not changed, so the link already in the address bar becomes
     * the permanent one - nothing to copy across, nothing to re-open.
     */
    function bindKeep(panel) {
        var button = panel.querySelector('[data-mcas-keep]');
        if (button === null) {
            return;
        }

        button.addEventListener('click', function () {
            var title = window.prompt(button.getAttribute('data-mcas-prompt') || 'Name:');
            if (title === null || title.replace(/^\s+|\s+$/g, '') === '') {
                return;
            }

            var body = new window.FormData();
            body.append('schema', button.getAttribute('data-mcas-schema') || '');
            body.append('scope', panel.getAttribute('data-mcas-scope') || '');
            body.append('token', button.getAttribute('data-mcas-token') || '');
            body.append('title', title);

            /*
             * Whatever the application uses to prove the request is genuine
             * rides along. The bundle does not know or care what it is - it
             * only copies the hidden inputs the host put in the form, because
             * guessing a token mechanism is how a bundle ships a hole.
             */
            var form = panel.querySelector('[data-mcas-form]');
            if (form !== null) {
                var hidden = form.querySelectorAll('input[type="hidden"]');
                for (var i = 0; i < hidden.length; i++) {
                    body.append(hidden[i].name, hidden[i].value);
                }
            }

            button.disabled = true;

            window.fetch(button.getAttribute('data-mcas-save-url'), {
                method: 'POST',
                body: body,
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().catch(function () { return { ok: false }; });
            }).then(function (result) {
                button.disabled = false;
                if (result && result.ok) {
                    window.location.reload();
                } else {
                    window.alert((result && result.error) || 'Kaydedilemedi.');
                }
            }, function () {
                button.disabled = false;
                window.alert('Kaydedilemedi.');
            });
        });
    }

    /*
     * The panel opens and closes itself.
     *
     * Host skins bind their own collapse handler on the document, which means
     * two handlers would fight over one click. Ours runs on the element, so it
     * reaches the event first and stops it there - one toggle, deterministic,
     * and the same behaviour in a project whose skin has no portlet widget at
     * all.
     *
     * The class swap is kept because that is what draws the arrow.
     */
    function bindCollapse(panel) {
        var anchor = panel.querySelector('.portlet-title > .tools > a');
        var body = panel.querySelector('.portlet-body');

        if (anchor === null || body === null) {
            return;
        }

        var setOpen = function (open) {
            if (open) {
                body.removeAttribute('data-mcas-collapsed');
                body.style.display = '';
            } else {
                body.setAttribute('data-mcas-collapsed', '');
                body.style.display = 'none';
            }
            anchor.className = open ? 'collapse' : 'expand';
        };

        anchor.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setOpen(body.hasAttribute('data-mcas-collapsed'));
        });

        /*
         * Reaching for the field chooser while the panel is shut means wanting
         * it open: the legacy screen did this and operators expect it.
         */
        var chooser = panel.querySelector('[data-mcas-chooser] [data-toggle="dropdown"]');
        if (chooser !== null) {
            chooser.addEventListener('click', function () {
                if (body.hasAttribute('data-mcas-collapsed')) {
                    setOpen(true);
                }
            });
        }
    }

    /*
     * Cascading selects: pick a region and the branch list narrows to it.
     *
     * Done in the browser from data already on the page - every option
     * declares its parent - rather than over a request. A round trip per
     * keystroke needs an endpoint, and an endpoint that lists rows needs its
     * own authorisation story; filtering what the server already decided this
     * operator may see needs neither.
     */
    function bindCascade(panel) {
        var selects = panel.querySelectorAll('select[data-mcas-depends-on]');

        for (var i = 0; i < selects.length; i++) {
            (function (select) {
                /*
                 * A list may be narrowed by more than one thing at once: a
                 * group belongs to a branch AND to a season, and narrowing by
                 * only one of them still leaves two thousand entries to
                 * scroll past.
                 */
                var owners = [];
                var names = select.getAttribute('data-mcas-depends-on').split(',');

                for (var n = 0; n < names.length; n++) {
                    var owner = panel.querySelector('select[data-mcas-field="' + names[n] + '"]');
                    if (owner !== null) {
                        owners.push({ name: names[n], select: owner });
                    }
                }

                if (owners.length === 0) {
                    return;
                }

                /*
                 * The full list, kept aside once.
                 *
                 * Options are REMOVED from the select rather than hidden,
                 * because hiding only works on a plain select: admin skins
                 * routinely upgrade every select on the page into a widget
                 * that builds its own list from the option elements and has
                 * never heard of the hidden attribute - so a "hidden" option
                 * sits there in the dropdown, perfectly clickable.
                 *
                 * Taking them out of the document is the one move that works
                 * whether or not anything upgraded this select.
                 */
                var every = [];
                for (var j = 0; j < select.options.length; j++) {
                    every.push(select.options[j]);
                }

                var lastKey = null;

                var apply = function () {
                    var chosen = {};
                    var key = '';

                    for (var o = 0; o < owners.length; o++) {
                        chosen[owners[o].name] = owners[o].select.value;
                        key += owners[o].name + '=' + owners[o].select.value + ';';
                    }

                    // Both listeners fire for one real change, and rebuilding
                    // a two-thousand-option list twice is work for nothing.
                    if (key === lastKey) {
                        return;
                    }
                    lastKey = key;

                    var was = select.value;
                    var stillValid = false;

                    while (select.options.length > 0) {
                        select.remove(0);
                    }

                    /*
                     * The FIRST dependency is the one that fills this list;
                     * any others only narrow it further.
                     *
                     * Until it is chosen the list stays EMPTY rather than
                     * showing everything. Two thousand groups from every
                     * branch of every season is not a list anyone reads - it
                     * is a wall - and the screen this replaces emptied its
                     * downstream selects for exactly that reason.
                     */
                    var filled = chosen[owners[0].name] !== '';

                    for (var e = 0; e < every.length; e++) {
                        var belongs = true;

                        for (var c = 0; c < owners.length; c++) {
                            var name = owners[c].name;
                            var declared = every[e].getAttribute('data-mcas-parent-' + name);

                            // An option that declares no owner on an axis
                            // belongs under all of them - the empty
                            // placeholder, which is why it always survives.
                            if (declared === null) {
                                continue;
                            }

                            if (!filled || (chosen[name] !== '' && declared !== chosen[name])) {
                                belongs = false;
                                break;
                            }
                        }

                        if (belongs) {
                            select.appendChild(every[e]);

                            if (every[e].value === was) {
                                stillValid = true;
                            }
                        }
                    }

                    // The chosen value no longer belongs under the new parent.
                    // Keeping it would filter by something not on the list.
                    select.value = stillValid ? was : '';

                    /*
                     * Let whatever upgraded this select redraw, and carry the
                     * narrowing on down the chain: the same listener is what
                     * the next select downstream is waiting for.
                     */
                    select.dispatchEvent(new window.Event('change', { bubbles: true }));
                };

                for (var b = 0; b < owners.length; b++) {
                    onChange(owners[b].select, apply);
                }

                /*
                 * Always on load, because the starting state is now a
                 * decision rather than "leave it alone": empty when nothing
                 * above is chosen, narrowed when a restored search brought a
                 * parent back with it.
                 */
                apply();
            }(selects[i]));
        }
    }

    function initAll() {
        var panels = document.querySelectorAll(PANEL);
        for (var i = 0; i < panels.length; i++) {
            init(panels[i]);
        }
    }

    /*
     * Run NOW, not on DOMContentLoaded.
     *
     * This script is loaded after the panel, so the panel is already in the
     * document - and running immediately means running BEFORE the host skin's
     * jQuery ready handlers, which is the whole point. Those handlers replace
     * checkboxes with drawn ones and upgrade selects into widgets, reading the
     * current state as they go. Restoring the operator's open columns first
     * means the skin draws what is actually true; restoring them afterwards
     * leaves a ticked box drawn empty, with no event that would tell it
     * otherwise.
     *
     * DOMContentLoaded is still bound for a panel that was not parsed yet; the
     * ready flag keeps the two from doing the work twice.
     */
    initAll();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    }

    // Panels that arrive later - a modal, a replaced fragment - opt in.
    window.mcasSearchInit = initAll;
}(window, document));

/*
 * Light and Tailwind themes: the "More filters" panel, the chips that drop one filter, and the button that folds a
 * Tailwind panel (the default theme folds through its portlet instead). The date boxes take the
 * host application's own picker through the classes of the date_picker configuration, not from here.
 */
(function (window, document) {
    'use strict';

    function submit(form) {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function clearColumn(form, name) {
        form.querySelectorAll('[data-mcas-column="' + name + '"] input, [data-mcas-column="' + name + '"] select').forEach(function (input) {
            if (input.tagName === 'SELECT') {
                Array.prototype.forEach.call(input.options, function (option) {
                    option.selected = false;
                });
                input.value = '';
            } else if (input.type === 'checkbox' || input.type === 'radio') {
                input.checked = false;
            } else {
                input.value = '';
            }
        });
    }

    document.addEventListener('click', function (event) {
        var chip = event.target.closest('[data-mcas-chip-clear]');
        if (chip) {
            var form = chip.closest('form');
            if (form) {
                clearColumn(form, chip.getAttribute('data-mcas-chip-clear'));
                submit(form);
            }
            return;
        }
        var fold = event.target.closest('[data-mcas-collapse-toggle]');
        if (fold) {
            var body = document.getElementById(fold.getAttribute('aria-controls'));
            var expand = fold.getAttribute('aria-expanded') !== 'true';
            fold.setAttribute('aria-expanded', expand ? 'true' : 'false');
            if (body) {
                body.hidden = !expand;
            }
            return;
        }
        /*
         * Reaching for the field chooser while the panel is folded means wanting it open. No return: the native
         * <details> still opens its menu.
         */
        var chooser = event.target.closest('[data-mcas-chooser] > summary');
        if (chooser) {
            var root = chooser.closest('[data-mcas-panel]');
            var folder = root ? root.querySelector('[data-mcas-collapse-toggle]') : null;
            var folded = folder ? document.getElementById(folder.getAttribute('aria-controls')) : null;
            if (folded && folded.hidden) {
                folded.hidden = false;
                folder.setAttribute('aria-expanded', 'true');
            }
        }
        var toggle = event.target.closest('[data-mcas-more-toggle]');
        if (toggle) {
            var panel = document.getElementById(toggle.getAttribute('aria-controls'));
            var open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (panel) {
                panel.hidden = !open;
                var first = open ? panel.querySelector('input, select') : null;
                if (first) {
                    first.focus();
                }
            }
            return;
        }
        var close = event.target.closest('[data-mcas-more-close]');
        if (close) {
            var more = close.closest('[data-mcas-more]');
            var opener = more ? document.querySelector('[aria-controls="' + more.id + '"]') : null;
            if (more) {
                more.hidden = true;
            }
            if (opener) {
                opener.setAttribute('aria-expanded', 'false');
                opener.focus();
            }
            return;
        }
    });
}(window, document));
