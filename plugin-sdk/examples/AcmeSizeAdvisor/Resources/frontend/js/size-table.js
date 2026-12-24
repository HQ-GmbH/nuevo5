// SPDX-License-Identifier: MIT-0
// Recommends a size from the table in the page. No jQuery, and the measurements never leave the browser.
(() => {
    const SELECTOR = '[data-acme-size-table]';
    const MEASURES = ['chest', 'waist', 'hip'];

    // Rows go from small to large: the first one that is wide enough for every measurement fits.
    const recommend = (rows, given) => rows.find((row) => MEASURES.every((name) => !given[name] || given[name] <= Number(row.dataset[name])));

    const setup = (root) => {
        root.querySelectorAll(`${SELECTOR} form`).forEach((form) => {
            form.hidden = false;
        });
    };

    const answer = (section, form) => {
        const given = Object.fromEntries(MEASURES.map((name) => [name, Number(form.elements[name].value)]));
        const status = form.querySelector('[role="status"]');
        if (!MEASURES.some((name) => given[name] > 0)) {
            status.textContent = section.dataset.empty;
            return;
        }
        const row = recommend([...section.querySelectorAll('tr[data-size]')], given);
        status.textContent = row ? `${section.dataset.match} ${row.dataset.size}` : section.dataset.noMatch;
    };

    // One listener for all elements, also for those that come later: there is nothing to remove
    document.addEventListener('submit', (event) => {
        const section = event.target.closest(SELECTOR);
        if (section) {
            event.preventDefault();
            answer(section, event.target);
        }
    });

    // The theme loads shopping worlds later and replaces parts of the page
    document.addEventListener('nuevo5:after-replace', (event) => setup(event.detail.element));
    document.addEventListener('nuevo5:listing-changed', (event) => setup(event.detail.element));

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setup(document));
    } else {
        setup(document);
    }
})();
