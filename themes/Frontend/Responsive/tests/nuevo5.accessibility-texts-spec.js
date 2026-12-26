describe('Texts for screen readers', function () {
    it('takes changed texts from the page and the standard texts from the script', function () {
        window.a11ySnippets = { _standard: true, zoomIn: 'Größer', zoomOut: '' };
        require('../frontend/_public/src/js/jquery.accessibility-texts.js');
        require('../frontend/_public/src/js/jquery.accessibility.js');

        expect($.a11y.snippet('zoomIn', 'Zoom in')).toBe('Größer');
        expect($.a11y.snippet('zoomOut', 'Zoom out')).toBe('Zoom out');
        expect($.a11y.snippet('dialogClose', 'Close')).toBe('Schließen');
        expect(window.a11ySnippets._standard).toBeUndefined();
    });

    it('leaves the texts of a theme alone', function () {
        window.a11ySnippets = { zoomIn: 'Larger' };
        jest.resetModules();
        require('../frontend/_public/src/js/jquery.accessibility-texts.js');

        expect(window.a11ySnippets).toEqual({ zoomIn: 'Larger' });
    });
});
