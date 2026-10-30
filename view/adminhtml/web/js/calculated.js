/**
 * SMCstylus_ProductFeed – Calculated fields page behaviour.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
define(['Magento_Rule/rules', 'prototype'], function (VarienRulesForm) {
    'use strict';

    // one rule widget per rule row; the rows share the page, so each has its own fieldset id and URL
    function initWidget(root) {
        root.querySelectorAll('[data-smcpf-rule]').forEach(function (fs) {
            if (!fs.dataset.ready) {
                fs.dataset.ready = '1';
                window[fs.id] = new VarienRulesForm(fs.id, fs.dataset.url);
            }
        });
    }

    // the value box suggests attribute or computed codes, nothing for the free-text kinds
    function syncKind(box) {
        var kind = box.querySelector('[data-kind]').value,
            value = box.querySelector('[data-value]'),
            modify = box.querySelector('[data-modify]');

        if (kind === 'attribute' || kind === 'computed') {
            value.setAttribute('list', 'smcpf-dl-' + kind);
        } else {
            value.removeAttribute('list');
        }
        modify.hidden = kind !== 'attribute';
        value.disabled = box.querySelector('[data-kind]').value === '' || box.querySelector('[data-kind]').disabled;
    }

    return function (config) {
        if (config.mode === 'list') {
            document.querySelectorAll('form[data-confirm]').forEach(function (f) {
                f.addEventListener('submit', function (ev) {
                    if (!window.confirm(f.dataset.confirm)) {
                        ev.preventDefault();
                    }
                });
            });
            return;
        }

        var form = document.querySelector('[data-calc-form]'),
            list = form.querySelector('[data-rules]'),
            tpl = document.getElementById('smcpf-rule-template'),
            next = list.children.length;

        function renumber() {
            Array.prototype.forEach.call(list.children, function (li, i) {
                li.querySelector('[data-title]').textContent = config.rule.replace('%1', i + 1);
            });
        }

        function wire(li) {
            initWidget(li);
            li.querySelectorAll('.smcpf-then').forEach(function (box) {
                syncKind(box);
                box.querySelector('[data-kind]').addEventListener('change', function () { syncKind(box); });
            });
        }

        form.querySelectorAll('.smcpf-then').forEach(function (box) {
            if (!box.closest('[data-rule]')) {
                syncKind(box);
                box.querySelector('[data-kind]').addEventListener('change', function () { syncKind(box); });
            }
        });
        Array.prototype.forEach.call(list.children, wire);

        form.addEventListener('click', function (ev) {
            var t = ev.target.closest('button'), li = t && t.closest('[data-rule]');

            if (!t) {
                return;
            }
            if (t.hasAttribute('data-add')) {
                var holder = document.createElement('ol');

                next += 1;
                holder.innerHTML = tpl.innerHTML.replace(new RegExp(config.blank, 'g'), String(next + 1000));
                li = holder.firstElementChild;
                list.appendChild(li);
                wire(li);
                renumber();
                li.scrollIntoView({block: 'nearest'});
            } else if (li && t.hasAttribute('data-remove') && window.confirm(config.confirmRemove)) {
                li.remove();
                renumber();
            } else if (li && t.hasAttribute('data-up') && li.previousElementSibling) {
                list.insertBefore(li, li.previousElementSibling);
                renumber();
            } else if (li && t.hasAttribute('data-down') && li.nextElementSibling) {
                list.insertBefore(li.nextElementSibling, li);
                renumber();
            }
        });
    };
});
