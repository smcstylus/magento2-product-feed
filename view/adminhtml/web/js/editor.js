/**
 * SMCstylus_ProductFeed - feed editor: tabs, the field table of the Content tab (with the live example),
 * schedule times, connection test and confirmed one-click actions. Plain ES5, no template strings.
 */
define(['jquery', 'Magento_Ui/js/modal/confirm'], function ($, confirm) {
    'use strict';

    var TYPES, KINDS, PARENT;

    function el(tag, props, kids) {
        var n = document.createElement(tag), k;

        props = props || {};
        for (k in props) {
            if (Object.prototype.hasOwnProperty.call(props, k)) {
                if (k === 'text') {
                    n.textContent = props[k];
                } else if (k === 'class') {
                    n.className = props[k];
                } else if (props[k] !== false && props[k] !== null && props[k] !== undefined) {
                    n.setAttribute(k, props[k] === true ? '' : props[k]);
                }
            }
        }
        (kids || []).forEach(function (c) {
            c && n.appendChild(c);
        });

        return n;
    }

    function select(options, value, label) {
        var s = el('select', {'class': 'admin__control-select', 'aria-label': label});

        options.forEach(function (o) {
            var opt = el('option', {value: o[0], text: o[1]});

            opt.selected = o[0] === value;
            s.appendChild(opt);
        });

        return s;
    }

    function blank(type) {
        var d = {type: type, tag: '', source: {kind: 'attribute', code: ''}, modifiers: [], parent: 'no', prefix: '', suffix: '',
            cdata: false, optional: false, children: [], repeat: {from: 'gallery', max: 5}, raw: ''};

        if (type === 'static') {
            d.source.kind = 'static';
        }

        return d;
    }

    return function (config, element) {
        var root = $(element),
            form = root.find('#smcpf-edit-form'),
            hidden = form.find('[data-fields-json]'),
            holder = form.find('[data-fields]'),
            fields = config.fields,
            all = [],
            dirty = false,
            timer = null,
            token = 0,
            T = config.text,
            examples = {};

        TYPES = [['field', T.tField], ['static', T.tStatic], ['group', T.tGroup], ['repeat', T.tRepeat], ['raw', T.tRaw]];
        KINDS = [['attribute', T.kAttribute], ['computed', T.kComputed], ['calculated', T.kCalculated]];
        PARENT = [['no', T.pNo], ['yes', T.pYes], ['if_empty', T.pIf]];

        ['attribute', 'computed', 'calculated'].forEach(function (kind) {
            (config.sources[kind] || []).forEach(function (s) {
                all.push({kind: kind, code: s.code, label: s.label, hay: (s.code + ' ' + s.label).toLowerCase()});
            });
        });

        // ---- tabs
        function showTab(id) {
            root.find('[data-pane]').each(function () {
                $(this).prop('hidden', $(this).data('pane') !== id);
            });
            root.find('[data-tab]').each(function () {
                var on = $(this).data('tab') === id;

                $(this).toggleClass('is-current', on).attr({'aria-selected': on ? 'true' : 'false', tabindex: on ? 0 : -1});
            });
            form.find('[data-current-tab]').val(id);
        }

        root.find('[data-tab]').on('click', function () {
            showTab($(this).data('tab'));
        }).on('keydown', function (ev) {
            var tabs = root.find('[data-tab]'), i = tabs.index(this), n = ev.which === 39 ? i + 1 : ev.which === 37 ? i - 1 : -1;

            if (n >= 0 && n < tabs.length) {
                ev.preventDefault();
                tabs.eq(n).focus().click();
            }
        });
        showTab(config.tab);

        // ---- field table
        function sync() {
            hidden.val(JSON.stringify(fields));
            dirty = true;
            clearTimeout(timer);
            timer = setTimeout(preview, 700);
        }

        function requiredTags() {
            var ch = form.find('[name="feed[channel]"]').val();

            return (config.requiredByChannel[ch] || []).map(function (t) {
                return t.toLowerCase();
            });
        }

        function bare(tag) {
            return tag.toLowerCase().replace(/^[^:]*:/, '');
        }

        function suggest(input, field, onPick) {
            var box = el('ul', {'class': 'smcpf-suggest', role: 'listbox', hidden: true}), at = -1;

            function items() {
                var q = input.value.toLowerCase().trim(), list = all.filter(function (s) {
                    return q === '' || s.hay.indexOf(q) !== -1;
                });

                list.sort(function (a, b) {
                    return (b.code.toLowerCase().indexOf(q) === 0) - (a.code.toLowerCase().indexOf(q) === 0);
                });

                return list.slice(0, 40);
            }

            function draw() {
                var list = items();

                box.innerHTML = '';
                at = -1;
                if (!list.length) {
                    box.appendChild(el('li', {'class': 'smcpf-suggest-none', text: T.noMatch}));
                }
                list.forEach(function (s) {
                    var li = el('li', {role: 'option', 'data-i': 1}, [el('span', {'class': 'smcpf-pill smcpf-grey', text: s.kind}),
                        el('b', {text: ' ' + s.code}), el('span', {'class': 'smcpf-muted', text: ' ' + s.label})]);

                    li.addEventListener('mousedown', function (ev) {
                        ev.preventDefault();
                        onPick(s);
                        box.hidden = true;
                    });
                    box.appendChild(li);
                });
                box.hidden = false;
            }

            input.addEventListener('focus', draw);
            input.addEventListener('input', draw);
            input.addEventListener('blur', function () {
                box.hidden = true;
            });
            input.addEventListener('keydown', function (ev) {
                var lis = box.querySelectorAll('li[data-i]');

                if (ev.which === 40 || ev.which === 38) {
                    ev.preventDefault();
                    at = Math.max(0, Math.min(lis.length - 1, at + (ev.which === 40 ? 1 : -1)));
                    Array.prototype.forEach.call(lis, function (li, i) {
                        li.classList.toggle('is-active', i === at);
                    });
                } else if (ev.which === 13 && at >= 0) {
                    ev.preventDefault();
                    lis[at].dispatchEvent(new MouseEvent('mousedown'));
                } else if (ev.which === 27) {
                    box.hidden = true;
                }
            });

            return box;
        }

        function chips(field) {
            var wrap = el('div', {'class': 'smcpf-chips'});

            function draw() {
                wrap.innerHTML = '';
                field.modifiers.forEach(function (m, i) {
                    var parts = String(m).split(':'), name = parts.shift(), arg = parts.join(':'),
                        names = config.sources.modifiers.map(function (x) {
                            return [x, x];
                        }),
                        sel = select(names, name, T.modifier),
                        inp = el('input', {type: 'text', 'class': 'smcpf-chip-arg', value: arg, 'aria-label': T.argument, size: Math.max(4, arg.length + 1), placeholder: T.arg}),
                        rm = el('button', {type: 'button', 'class': 'smcpf-chip-x', 'aria-label': T.removeModifier, text: '×'});

                    function write() {
                        field.modifiers[i] = sel.value + (inp.value !== '' ? ':' + inp.value : '');
                        sync();
                    }

                    sel.addEventListener('change', write);
                    inp.addEventListener('input', function () {
                        inp.size = Math.max(4, inp.value.length + 1);
                        write();
                    });
                    rm.addEventListener('click', function () {
                        field.modifiers.splice(i, 1);
                        draw();
                        sync();
                    });
                    wrap.appendChild(el('span', {'class': 'smcpf-chip'}, [sel, inp, rm]));
                });
                var add = el('button', {type: 'button', 'class': 'smcpf-chip-add', text: T.addModifier});

                add.addEventListener('click', function () {
                    field.modifiers.push(config.sources.modifiers[0]);
                    draw();
                    sync();
                });
                wrap.appendChild(add);
            }

            draw();

            return wrap;
        }

        function textInput(value, label, onInput, cls, ph) {
            var i = el('input', {type: 'text', 'class': 'admin__control-text ' + (cls || ''), value: value, 'aria-label': label, placeholder: ph || ''});

            i.addEventListener('input', function () {
                onInput(i.value);
                sync();
            });

            return i;
        }

        function check(label, value, onChange) {
            var c = el('input', {type: 'checkbox'});

            c.checked = !!value;
            c.addEventListener('change', function () {
                onChange(c.checked);
                sync();
            });

            return el('label', {'class': 'smcpf-check'}, [c, el('span', {text: ' ' + label})]);
        }

        function sourceCell(field) {
            var cell = el('div', {'class': 'smcpf-cell-source'});

            if (field.type === 'static') {
                cell.appendChild(textInput(field.source.code, T.tStatic, function (v) {
                    field.source = {kind: 'static', code: v};
                }, '', T.tStatic));
            } else if (field.type === 'repeat' && field.repeat.from === 'gallery') {
                cell.appendChild(el('span', {'class': 'smcpf-muted', text: T.galleryNote}));
            } else if (field.type === 'group') {
                cell.appendChild(el('span', {'class': 'smcpf-muted', text: T.subfields.replace('%1', field.children.length)}));
            } else if (field.type === 'raw') {
                var ta = el('textarea', {'class': 'admin__control-textarea smcpf-code', rows: 3, 'aria-label': T.tRaw, placeholder: '<g:x>{{sku}}</g:x>'});

                ta.value = field.raw;
                ta.addEventListener('input', function () {
                    field.raw = ta.value;
                    sync();
                });
                cell.appendChild(ta);
            } else {
                var kind = select(KINDS, field.source.kind === 'static' ? 'attribute' : field.source.kind, T.sourceKind),
                    code = el('input', {type: 'text', 'class': 'admin__control-text', value: field.source.code, 'aria-label': T.source, placeholder: T.searchPh, autocomplete: 'off'});

                kind.addEventListener('change', function () {
                    field.source.kind = kind.value;
                    sync();
                });
                code.addEventListener('input', function () {
                    field.source.code = code.value;
                    field.source.kind = field.source.kind === 'static' ? 'attribute' : field.source.kind;
                    sync();
                });
                field.source.kind = kind.value;
                cell.appendChild(el('div', {'class': 'smcpf-source'}, [kind, code,
                    suggest(code, field, function (s) {
                        code.value = s.code;
                        kind.value = s.kind;
                        field.source = {kind: s.kind, code: s.code};
                        sync();
                    })]));
            }

            return cell;
        }

        function details(field, again) {
            var box = el('div', {'class': 'smcpf-details', hidden: true}), pr;

            if (field.type === 'field' || field.type === 'repeat') {
                var parent = select(PARENT, field.parent, T.fromParent);

                parent.addEventListener('change', function () {
                    field.parent = parent.value;
                    sync();
                });
                box.appendChild(el('label', {'class': 'smcpf-mini'}, [el('span', {text: T.parentProduct}), parent]));
            }
            if (field.type !== 'group' && field.type !== 'raw') {
                box.appendChild(el('label', {'class': 'smcpf-mini'}, [el('span', {text: T.before}), textInput(field.prefix, T.before, function (v) {
                    field.prefix = v;
                })]));
                box.appendChild(el('label', {'class': 'smcpf-mini'}, [el('span', {text: T.after}), textInput(field.suffix, T.after, function (v) {
                    field.suffix = v;
                })]));
                box.appendChild(check(T.cdata, field.cdata, function (v) {
                    field.cdata = v;
                }));
                box.appendChild(check(T.optional, field.optional, function (v) {
                    field.optional = v;
                }));
            }
            if (field.type === 'repeat') {
                var from = select([['gallery', T.galleryImages], ['list', T.commaList]], field.repeat.from, T.repeatFrom),
                    max = el('input', {type: 'number', min: 1, max: 10, 'class': 'admin__control-text', value: field.repeat.max, 'aria-label': T.atMost});

                from.addEventListener('change', function () {
                    field.repeat.from = from.value;
                    again();
                });
                max.addEventListener('input', function () {
                    field.repeat.max = parseInt(max.value, 10) || 1;
                    sync();
                });
                box.appendChild(el('label', {'class': 'smcpf-mini'}, [el('span', {text: T.repeatFrom}), from]));
                box.appendChild(el('label', {'class': 'smcpf-mini'}, [el('span', {text: T.atMost}), max]));
            }
            if (field.type === 'group') {
                var sub = el('div', {'class': 'smcpf-fields smcpf-sub'}),
                    add = el('button', {type: 'button', 'class': 'action-default', text: T.addSub});

                render(sub, field.children);
                add.addEventListener('click', function () {
                    field.children.push(blank('field'));
                    render(sub, field.children);
                    sync();
                });
                pr = el('div', {'class': 'smcpf-group'}, [sub, add]);
                box.appendChild(pr);
            }

            return box;
        }

        var dragging = null;

        function render(container, list) {
            container.innerHTML = '';
            list.forEach(function (field, i) {
                container.appendChild(row(container, list, field, i));
            });
            paths();
        }

        // paths match the previewer: "2" for the third field, "2.1" for the second child of a group
        function paths() {
            Array.prototype.forEach.call(holder[0].children, function (r, i) {
                var subs = r.querySelector('.smcpf-sub');

                r.setAttribute('data-path', String(i));
                subs && Array.prototype.forEach.call(subs.children, function (c, j) {
                    c.setAttribute('data-path', i + '.' + j);
                });
            });
        }

        function row(container, list, field, i) {
            var r = el('div', {'class': 'smcpf-row', 'data-type': field.type}),
                handle = el('button', {type: 'button', 'class': 'smcpf-handle', 'aria-label': T.drag, title: T.drag, text: '⠇'}),
                up = el('button', {type: 'button', 'class': 'smcpf-mv', 'aria-label': T.up, text: '↑'}),
                down = el('button', {type: 'button', 'class': 'smcpf-mv', 'aria-label': T.down, text: '↓'}),
                type = select(TYPES, field.type, T.fieldType),
                more = el('button', {type: 'button', 'class': 'action-default smcpf-more', 'aria-expanded': 'false', text: T.more}),
                rm = el('button', {type: 'button', 'class': 'action-default smcpf-rm', 'aria-label': T.removeField, text: '×'}),
                ex = el('div', {'class': 'smcpf-ex'}),
                d = details(field, again),
                tag;

            function again() {
                render(container, list);
                sync();
            }

            tag = textInput(field.tag, T.tagName, function (v) {
                field.tag = v;
            }, 'smcpf-tag', field.type === 'raw' ? '' : T.tagName);
            if (field.type === 'raw') {
                tag.disabled = true;
                tag.value = '';
            }
            type.addEventListener('change', function () {
                var keep = blank(type.value);

                keep.tag = field.tag;
                keep.modifiers = field.modifiers;
                if (type.value === 'group') {
                    keep.children = field.children.length ? field.children : [blank('field')];
                }
                list[i] = keep;
                again();
            });
            up.addEventListener('click', function () {
                if (i > 0) {
                    list.splice(i - 1, 0, list.splice(i, 1)[0]);
                    again();
                }
            });
            down.addEventListener('click', function () {
                if (i < list.length - 1) {
                    list.splice(i + 1, 0, list.splice(i, 1)[0]);
                    again();
                }
            });
            rm.addEventListener('click', function () {
                if (window.confirm(T.remove)) {
                    list.splice(i, 1);
                    again();
                }
            });
            more.addEventListener('click', function () {
                d.hidden = !d.hidden;
                more.setAttribute('aria-expanded', d.hidden ? 'false' : 'true');
            });
            handle.addEventListener('mousedown', function () {
                r.draggable = true;
            });
            r.addEventListener('dragstart', function (ev) {
                dragging = {list: list, i: i};
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', String(i));
                r.classList.add('is-dragging');
                ev.stopPropagation();
            });
            r.addEventListener('dragend', function () {
                r.draggable = false;
                r.classList.remove('is-dragging');
                dragging = null;
            });
            r.addEventListener('dragover', function (ev) {
                if (dragging && dragging.list === list) {
                    ev.preventDefault();
                }
            });
            r.addEventListener('drop', function (ev) {
                if (dragging && dragging.list === list && dragging.i !== i) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    list.splice(i, 0, list.splice(dragging.i, 1)[0]);
                    again();
                }
            });

            r.appendChild(el('div', {'class': 'smcpf-c-move'}, [handle, up, down]));
            r.appendChild(el('div', {'class': 'smcpf-c-tag'}, [tag, type]));
            r.appendChild(sourceCell(field));
            r.appendChild(field.type === 'group' || field.type === 'raw' ? el('div') : chips(field));
            r.appendChild(ex);
            r.appendChild(el('div', {'class': 'smcpf-c-act'}, [more, rm]));
            r.appendChild(d);

            return r;
        }

        function fieldRows() {
            return holder.find('.smcpf-row');
        }

        // ---- the live example
        function showExamples(data) {
            var req = requiredTags();

            examples = {};
            (data.rows || []).forEach(function (x) {
                examples[x.path] = x;
            });
            fieldRows().each(function () {
                var path = String($(this).attr('data-path')), box = $(this).children('.smcpf-ex').empty(), x = examples[path],
                    tag = String((x && x.tag) || '').toLowerCase();

                if (!x) {
                    return;
                }
                box.append($('<div class="smcpf-val">').text(x.value === '' ? ($(this).attr('data-type') === 'group' ? '' : T.empty) : x.value)
                    .toggleClass('is-empty', x.value === '' && $(this).attr('data-type') !== 'group'));
                if (path.indexOf('.') === -1 && req.indexOf(bare(tag)) !== -1) {
                    box.append($('<span class="smcpf-pill">').addClass(x.value === '' ? 'smcpf-warn' : 'smcpf-ok')
                        .text(x.value === '' ? T.requiredEmpty : T.required));
                }
            });
            form.find('[data-sample]').text(data.error ? data.error : (data.sku ? data.sku + ' - ' + data.name : ''));
        }

        function preview() {
            var mine = ++token, sample = form.find('[data-sample]');

            if ((!config.canEdit && !config.previewUrl) || modeInput.val() === 'text') {
                return;
            }
            hidden.val(JSON.stringify(fields));
            sample.text(T.loading);
            $.ajax({url: config.previewUrl, type: 'POST', dataType: 'json', data: form.serialize() + '&isAjax=true'}).done(function (data) {
                mine === token && showExamples(data || {rows: [], error: T.noPreview});
            }).fail(function () {
                mine === token && sample.text(T.noPreview);
            });
        }

        function markFieldErrors() {
            var list = (config.errors && config.errors.fields) || [];

            [].concat(list).forEach(function (msg) {
                var m = /^#(\d+)/.exec(String(msg));

                m && fieldRows().filter('[data-path="' + (parseInt(m[1], 10) - 1) + '"]').addClass('has-error');
            });
        }

        render(holder[0], fields);
        hidden.val(JSON.stringify(fields));
        markFieldErrors();


        // ---- text view of the field list (Amasty-like placeholders); the server converts both ways
        var textArea = form.find('[data-fields-text]'),
            modeInput = form.find('[data-fields-mode]'),
            viewTabs = root.find('[data-view]'),
            textErrors = form.find('[data-text-errors]'),
            busy = false;

        function fileFormat() {
            return form.find('[name="feed[file_format]"]').val() === 'xml' ? 'xml' : 'csv';
        }

        function textView(on) {
            form.find('[data-text-view]').prop('hidden', !on);
            form.find('[data-table-view]').prop('hidden', on);
            form.find('.smcpf-content-tools').css('display', on ? 'none' : '');
            modeInput.val(on ? 'text' : 'table');
            viewTabs.each(function () {
                var cur = $(this).data('view') === (on ? 'text' : 'table');

                $(this).toggleClass('is-current', cur).attr({'aria-selected': cur ? 'true' : 'false', tabindex: cur ? 0 : -1});
            });
        }

        function showTextErrors(list) {
            textErrors.empty().prop('hidden', !list.length);
            list.forEach(function (msg) {
                textErrors.append($('<div>').text(msg));
            });
        }

        // the server converts in both directions; on an error the current tab stays and the errors are shown
        function switchView(view) {
            var toText = view === 'text';

            if (busy || toText === (modeInput.val() === 'text')) {
                return;
            }
            busy = true;
            viewTabs.attr('aria-busy', 'true');
            showTextErrors([]);
            $.ajax({
                url: config.textUrl, type: 'POST', dataType: 'json',
                data: toText ? {form_key: config.formKey, isAjax: true, direction: 'text', format: fileFormat(), fields_json: JSON.stringify(fields)}
                    : {form_key: config.formKey, isAjax: true, direction: 'fields', format: fileFormat(), text: textArea.val()}
            }).done(function (r) {
                if (r.errors) {
                    showTextErrors(r.errors);
                    return;
                }
                if (toText) {
                    textArea.val(r.text);
                } else {
                    fields = r.fields;
                    render(holder[0], fields);
                    sync();
                }
                textView(toText);
            }).fail(function () {
                showTextErrors([T.textFailed]);
            }).always(function () {
                busy = false;
                viewTabs.removeAttr('aria-busy');
            });
        }

        viewTabs.on('click', function () {
            switchView($(this).data('view'));
        }).on('keydown', function (ev) {
            var i = viewTabs.index(this), n = {39: i + 1, 40: i + 1, 37: i - 1, 38: i - 1, 36: 0, 35: viewTabs.length - 1}[ev.which];

            if (n !== undefined && n >= 0 && n < viewTabs.length) {
                ev.preventDefault();
                viewTabs.eq(n).trigger('focus');
                switchView(viewTabs.eq(n).data('view'));
            }
        });
        if (config.textMode) {
            textView(true);
        }

        root.find('[data-add-field]').on('click', function () {
            fields.push(blank('field'));
            render(holder[0], fields);
            sync();
            holder.find('.smcpf-row:last-child .smcpf-tag').trigger('focus');
        });
        form.find('[data-sku]').on('change', preview);
        form.find('[name="feed[channel]"]').on('change', function () {
            showExamples({rows: Object.keys(examples).map(function (k) {
                return examples[k];
            }), sku: '', name: ''});
        });

        // ---- format specific options
        function formatOptions() {
            var xml = form.find('[name="feed[file_format]"]').val() === 'xml';

            root.find('[data-opts-xml]').prop('hidden', !xml);
            root.find('[data-opts-csv]').prop('hidden', xml);
        }

        form.find('[name="feed[file_format]"]').on('change', formatOptions);
        formatOptions();

        // ---- schedule
        function modeView() {
            root.find('[data-schedule]').toggleClass('is-off', form.find('[data-mode]:checked').val() !== 'auto');
        }

        form.find('[data-mode]').on('change', modeView);
        modeView();
        root.find('[data-time-add]').on('click', function () {
            var t = root.find('[data-times] .smcpf-time').last().clone();

            t.find('input').val('');
            root.find('[data-times]').append(t);
        });
        root.on('click', '[data-time-remove]', function () {
            var rows = root.find('[data-times] .smcpf-time');

            rows.length > 1 ? $(this).closest('.smcpf-time').remove() : $(this).prev().val('');
        });

        // ---- delivery test and the link copy
        root.find('[data-test]').on('click', function () {
            var out = root.find('[data-test-result]').removeClass('is-ok is-err').text(T.testing), d = {};

            root.find('[data-d]').each(function () {
                var k = $(this).data('d');

                d[k] = $(this).is(':checkbox') ? ($(this).is(':checked') ? '1' : '0') : $(this).val();
            });
            $.ajax({url: config.testUrl, type: 'POST', dataType: 'json', data: $.param({form_key: config.formKey, isAjax: true, feed: {delivery: d}})})
                .done(function (r) {
                    out.addClass(r.ok ? 'is-ok' : 'is-err').text(r.message);
                }).fail(function () {
                    out.addClass('is-err').text(T.testFailed);
                });
        });
        root.find('[data-copy]').on('click', function () {
            var input = root.find('[data-link]')[0], btn = $(this);

            input.select();
            (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.resolve(document.execCommand('copy'))).then(function () {
                btn.text(T.copied);
                setTimeout(function () {
                    btn.text(T.copy);
                }, 1500);
            });
        });

        // ---- confirmed one-click actions (they post their own small forms)
        root.on('click', '[data-confirm]', function (ev) {
            var btn = this, target = btn.form, flag = $(btn).data('confirmField');

            ev.preventDefault();
            confirm({content: $(btn).data('confirm'), actions: {confirm: function () {
                dirty = false;
                flag && $(target).append($('<input type="hidden">').attr('name', flag).val('1'));
                target.submit();
            }}});
        });

        form.on('input change', 'input, select, textarea', function (ev) {
            if (!$(ev.target).closest('.smcpf-fields').length) {
                dirty = true;
            }
        });
        form.on('submit', function () {
            hidden.val(JSON.stringify(fields));
            dirty = false;
        });
        window.addEventListener('beforeunload', function (ev) {
            if (dirty) {
                ev.preventDefault();
                ev.returnValue = T.leave;
            }
        });

        setTimeout(preview, 300);
    };
});
