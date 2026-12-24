// SPDX-License-Identifier: MIT-0
// Plain JavaScript without jQuery. The theme tells about changes of the page with the events "nuevo5:…".
(() => {
    const setup = (root) => {
        root.querySelectorAll('[data-acme-example]').forEach((element) => {
            // May run several times for the same element
            element.hidden = false;
        });
    };

    // One listener for all elements, also for those that come later
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-acme-example] button');
        if (button) {
            const text = button.closest('[data-acme-example]').querySelector('[data-acme-example-text]');
            text.hidden = !text.hidden;
            button.setAttribute('aria-expanded', String(!text.hidden));
        }
    });

    document.addEventListener('nuevo5:after-replace', (event) => setup(event.detail.element));

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setup(document));
    } else {
        setup(document);
    }
})();
