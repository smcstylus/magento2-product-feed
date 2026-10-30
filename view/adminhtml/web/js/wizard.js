/**
 * SMCstylus_ProductFeed – New feed wizard: step switching, per-step checks, and the preview request.
 */
define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var root = $(element),
            form = root.find('#smcpf-wizard-form'),
            panels = root.find('[data-step]'),
            labels = root.find('[data-step-label]'),
            back = root.find('[data-back]'),
            next = root.find('[data-next]'),
            save = root.find('[data-save]'),
            store = form.find('#smcpf-store'),
            name = form.find('#smcpf-name'),
            filename = form.find('#smcpf-filename'),
            step = 1,
            fileTouched = false,
            countryTouched = false,
            token = 0;

        function channel() {
            return form.find('input[name=channel]:checked').val() || '';
        }

        function slug(text, ext) {
            var base = text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
            return base ? base + '.' + ext : '';
        }

        function show(n) {
            step = n;
            panels.each(function () {
                $(this).prop('hidden', Number($(this).data('step')) !== n);
            });
            labels.each(function () {
                var i = Number($(this).data('stepLabel'));
                $(this).toggleClass('is-current', i === n).toggleClass('is-done', i < n)
                    .attr('aria-current', i === n ? 'step' : null);
            });
            back.prop('hidden', n === 1);
            next.prop('hidden', n === 3);
            save.prop('hidden', n !== 3);
            window.scrollTo({top: 0});
        }

        function channelChanged() {
            var c = channel(), cfg = config.channels[c];

            form.find('.smcpf-inputs').each(function () {
                var on = $(this).data('channel') === c;

                $(this).prop('hidden', !on).find(':input').prop('disabled', !on);
            });
            if (cfg && !fileTouched) {
                filename.val(slug(name.val(), cfg.format));
            }
            storeChanged();
        }

        function storeChanged() {
            var s = config.stores.filter(function (x) {
                return String(x.id) === store.val();
            })[0];

            form.find('[data-currency]').text(s ? s.currency : '');
            if (s && !countryTouched) {
                form.find('select[data-country]').val(s.country);
            }
        }

        function valid() {
            var bad = null;

            if (step === 1 && !channel()) {
                bad = form.find('input[name=channel]').first();
            } else if (step === 2) {
                panels.filter('[data-step=2]').find(':input:not(:disabled)').each(function () {
                    if (this.checkValidity && !this.checkValidity()) {
                        bad = $(this);
                        return false;
                    }
                });
            }
            if (bad) {
                bad[0].reportValidity ? bad[0].reportValidity() : bad.trigger('focus');
                return false;
            }
            return true;
        }

        function cell(text) {
            return $('<td>').attr('title', text).append($('<span class="smcpf-cell">').text(text));
        }

        function skeleton() {
            var box = root.find('[data-preview]').empty(), i;

            for (i = 0; i < 5; i++) {
                box.append('<div class="smcpf-skel"></div>');
            }
            root.find('[data-summary]').text('');
        }

        function render(data) {
            var box = root.find('[data-preview]').empty(), table, head, body, summary = root.find('[data-summary]');

            if (data.error) {
                box.append($('<p class="smcpf-error" role="alert">').text(data.error));
                return;
            }
            if (!data.rows.length) {
                box.append($('<p class="smcpf-muted">').text(config.text.empty));
                return;
            }
            table = $('<table class="smcpf-table">');
            head = $('<tr>');
            data.columns.forEach(function (c) {
                head.append($('<th scope="col">').text(c.replace(/^g:/, '')));
            });
            head.append($('<th scope="col">').text(''));
            table.append($('<thead>').append(head));
            body = $('<tbody>');
            data.rows.forEach(function (r) {
                var tr = $('<tr>'), pill;

                r.cells.forEach(function (c) {
                    tr.append(cell(c));
                });
                pill = r.errors.length
                    ? $('<span class="smcpf-pill smcpf-err">').text(config.text.missing.replace('%1', r.errors.join(', ')))
                    : $('<span class="smcpf-pill smcpf-ok">').text(config.text.ok);
                tr.append($('<td>').append(pill));
                body.append(tr);
            });
            table.append(body);
            box.append($('<div class="smcpf-scroll">').append(table));
            summary.text(data.problems ? config.text.summaryProblems.replace('%1', data.problems) : config.text.summaryOk);
        }

        function preview() {
            var mine = ++token;

            skeleton();
            $.ajax({url: config.previewUrl, type: 'POST', dataType: 'json', data: form.serialize()})
                .done(function (data) {
                    mine === token && render(data);
                })
                .fail(function () {
                    mine === token && render({error: config.text.failed});
                });
        }

        next.on('click', function () {
            if (!valid()) {
                return;
            }
            show(step + 1);
            step === 3 && preview();
        });
        back.on('click', function () {
            token++;
            show(step - 1);
        });
        // Enter moves on instead of submitting half a form
        form.on('keydown', function (e) {
            if (e.key === 'Enter' && step < 3 && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') {
                e.preventDefault();
                next.trigger('click');
            }
        });
        form.on('submit', function (e) {
            if (step !== 3 || save.prop('disabled')) {
                e.preventDefault();
                return;
            }
            save.prop('disabled', true).text(config.text.saving);
        });
        form.on('change', 'input[name=channel]', channelChanged);
        store.on('change', storeChanged);
        name.on('input', function () {
            var cfg = config.channels[channel()];

            if (!fileTouched && cfg) {
                filename.val(slug(name.val(), cfg.format));
            }
        });
        filename.on('input', function () {
            fileTouched = true;
        });
        form.on('change', 'select[data-country]', function () {
            countryTouched = true;
        });
        form.find('#smcpf-cat-filter').on('input', function () {
            var q = this.value.toLowerCase();

            form.find('#smcpf-cats option').each(function () {
                this.hidden = q !== '' && $(this).text().toLowerCase().indexOf(q) < 0 && !this.selected;
            });
        });

        function showError(err) {
            var field = form.find('[name="' + err.field.replace(/"/g, '') + '"]:not(:disabled)').first(),
                box = $('<div class="smcpf-field-error" role="alert">').text(err.message);

            if (!field.length) {
                return 1;
            }
            field.attr('aria-invalid', 'true').closest('.admin__field-control, .smcpf-cards').append(box);
            field.one('input change', function () {
                box.remove();
                field.removeAttr('aria-invalid');
            });
            return Number(field.closest('[data-step]').data('step'));
        }

        if (config.restore) {
            // a refused Save: the values are back in the form; do not overwrite the typed file name
            fileTouched = true;
            countryTouched = true;
            channelChanged();
            show(config.restore.error ? showError(config.restore.error) : 2);
            return;
        }
        channelChanged();
        show(1);
    };
});
