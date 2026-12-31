/*
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Basic settings: fills empty fields with examples for a test shop, only on request and never the password. Taking the
 * choice back empties the fields that still have the example.
 */
(function () {
    'use strict';

    var box = document.getElementById('example-values');
    if (!box) {
        return;
    }

    var values = JSON.parse(box.getAttribute('data-values')),
        choice = document.getElementById('example-values-choice'),
        names = Object.keys(values);

    function field(name) {
        return document.getElementById(name);
    }

    function hasExample(name) {
        return field(name).value === values[name];
    }

    choice.checked = names.some(hasExample);
    choice.addEventListener('change', function () {
        names.forEach(function (name) {
            if (choice.checked && field(name).value.trim() === '') {
                field(name).value = values[name];
                field(name).classList.remove('inline-error');
            } else if (!choice.checked && hasExample(name)) {
                field(name).value = '';
                field(name).classList.remove('inline-success');
            }
        });
    });
    box.hidden = false;
}());
