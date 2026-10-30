/**
 * SMCstylus_ProductFeed - Categories Mapping: taxonomy search per row, changed rows only, unsaved counter.
 */
define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var root = $(element),
            form = root.find('[data-save-form]'),
            saveBtn = root.find('[data-save]'),
            count = root.find('[data-count]'),
            t = config.text,
            dirty = {},
            timer = null,
            xhr = null;

        function fmt(s, v) {
            return s.replace('%1', v);
        }

        function stateOf(row) {
            var pill = row.find('.smcpf-cat-state'), id = row.data('id'), val = $.trim(row.find('.smcpf-cat-input').val());

            if (id) {
                pill.text(fmt(t.google, id)).attr('class', 'smcpf-pill smcpf-cat-state smcpf-ok');
            } else if (val) {
                pill.text(t.own).attr('class', 'smcpf-pill smcpf-cat-state smcpf-grey');
            } else {
                pill.text('').attr('class', 'smcpf-pill smcpf-cat-state');
            }
        }

        // rows get form names only once changed, so a big tree never reaches max_input_vars
        function touch(row) {
            var cid = row.data('cid'), id = row.data('id'), val = $.trim(row.find('.smcpf-cat-input').val()),
                path = id ? val.replace(/^\d+ - /, '') : val, n;

            row.find('input[type=hidden]').remove();
            ['path', 'id'].forEach(function (k) {
                $('<input type="hidden">').attr('name', 'rows[' + cid + '][' + k + ']').val(k === 'id' ? id : path).appendTo(row);
            });
            row.find('.smcpf-cat-skipbox').attr('name', 'rows[' + cid + '][skip]').val('1');
            if (!row.find('.smcpf-cat-skipbox').is(':checked')) {
                $('<input type="hidden">').attr('name', 'rows[' + cid + '][skip]').val('0').appendTo(row);
            }
            row.addClass('is-dirty').toggleClass('is-skipped', row.find('.smcpf-cat-skipbox').is(':checked'));
            dirty[cid] = true;
            n = Object.keys(dirty).length;
            count.text(fmt(t.changes, n));
            saveBtn.prop('disabled', false);
        }

        function close(row) {
            row.find('.smcpf-cat-menu').prop('hidden', true).empty();
            row.find('.smcpf-cat-input').attr('aria-expanded', 'false');
        }

        function render(row, items, q) {
            var menu = row.find('.smcpf-cat-menu').empty();

            if (!items.length) {
                menu.append($('<li class="is-empty">').text(t.none));
            }
            items.forEach(function (it, i) {
                var li = $('<li role="option">').attr('id', 'smcpf-o-' + row.data('cid') + '-' + i).data('item', it).toggleClass('is-active', i === 0);

                li.append($('<small>').text(it.id)).append(document.createTextNode(it.path));
                menu.append(li);
            });
            menu.prop('hidden', false);
            row.find('.smcpf-cat-input').attr('aria-expanded', 'true');
        }

        function search(row, q) {
            xhr && xhr.abort();
            xhr = $.getJSON(config.searchUrl, {locale: config.locale, q: q}).done(function (res) {
                render(row, res.items || [], q);
            }).fail(function (x, s) {
                s !== 'abort' && row.find('.smcpf-cat-menu').empty().append($('<li class="is-empty">').text(t.failed)).prop('hidden', false);
            });
        }

        function choose(row, it) {
            row.data('id', String(it.id));
            row.find('.smcpf-cat-input').val(it.id + ' - ' + it.path);
            close(row);
            stateOf(row);
            touch(row);
        }

        root.find('.smcpf-cat-row[data-cid]').each(function () {
            stateOf($(this));
        });
        if (!config.canEdit) {
            return;
        }

        root.on('input', '.smcpf-cat-input', function () {
            var row = $(this).closest('.smcpf-cat-row'), q = $.trim($(this).val());

            row.data('id', '');
            stateOf(row);
            touch(row);
            clearTimeout(timer);
            if (q.length < 2) {
                close(row);
                return;
            }
            timer = setTimeout(function () {
                search(row, q);
            }, 180);
        }).on('keydown', '.smcpf-cat-input', function (ev) {
            var row = $(this).closest('.smcpf-cat-row'), items = row.find('.smcpf-cat-menu li[role=option]'),
                cur = items.filter('.is-active'), i = items.index(cur), next;

            if (ev.key === 'Escape') {
                close(row);
            } else if ((ev.key === 'ArrowDown' || ev.key === 'ArrowUp') && items.length) {
                ev.preventDefault();
                next = items.eq(Math.max(0, Math.min(items.length - 1, i + (ev.key === 'ArrowDown' ? 1 : -1))));
                items.removeClass('is-active');
                next.addClass('is-active')[0].scrollIntoView({block: 'nearest'});
                $(this).attr('aria-activedescendant', next.attr('id'));
            } else if (ev.key === 'Enter') {
                ev.preventDefault();
                cur.length && choose(row, cur.data('item'));
            }
        }).on('mousedown', '.smcpf-cat-menu li[role=option]', function (ev) {
            ev.preventDefault();
            choose($(this).closest('.smcpf-cat-row'), $(this).data('item'));
        }).on('blur', '.smcpf-cat-input', function () {
            close($(this).closest('.smcpf-cat-row'));
        }).on('change', '.smcpf-cat-skipbox', function () {
            touch($(this).closest('.smcpf-cat-row'));
        });

        root.find('[data-filters] select').on('change', function () {
            if (!Object.keys(dirty).length || window.confirm(t.leave)) {
                window.onbeforeunload = null;
                this.form.submit();
            }
        });
        form.on('submit', function () {
            window.onbeforeunload = null;
            saveBtn.prop('disabled', true);
        });
        root.find('.smcpf-cat-dl').on('submit', function () {
            var b = $(this).find('button').prop('disabled', true);

            b.find('span').text(b.data('busyText'));
        });
        window.onbeforeunload = function () {
            return Object.keys(dirty).length ? t.leave : undefined;
        };
    };
});
