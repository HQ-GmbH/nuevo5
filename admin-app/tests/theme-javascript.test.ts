// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createHash } from 'node:crypto';
import { describe, expect, it } from 'vitest';
import { minifiedCopies, minifyScript, themeScripts } from '../build/theme-javascript.ts';

/** Runs a script like a browser does: "this" is the global object, functions at the top level are global */
function run(code: string, globals: Record<string, unknown> = {}): Record<string, unknown> {
  const window: Record<string, unknown> = { ...globals };
  new Function('window', 'jQuery', `${code}\n;window.leaked = typeof topLevel === 'function' ? topLevel.name : null;`).call(window, window, 'jQuery');

  return window;
}

describe('minified copies of the theme scripts', () => {
  it('shortens local names only', () => {
    const code = minifyScript('a.js', `/* comment */
      function topLevel(firstArgument) { return firstArgument; }
      (function (root, factory) { factory(root); }(this, function (windowObject) {
        var localVariable = 'a' + windowObject.publicName;
        windowObject.pluginOptions = { offCanvas: true, onInit: function () { return localVariable; } };
        windowObject.Constructor = function PluginBase() {};
      }));`);

    expect(code).not.toMatch(/comment|localVariable|windowObject|firstArgument/);
    const result = run(code, { publicName: 'b' });
    expect(result.leaked).toBe('topLevel');
    expect((result.pluginOptions as { onInit: () => string }).onInit()).toBe('ab');
    expect(Object.keys(result.pluginOptions as object)).toEqual(['offCanvas', 'onInit']);
    expect((result.Constructor as { name: string }).name).toBe('PluginBase');
  });

  it('keeps reading a property that makes the browser draw', () => {
    expect(minifyScript('a.js', '(function (el) { el.offsetHeight; var width = el.offsetWidth; })(window.el);')).toMatch(/offsetHeight.*offsetWidth/);
  });

  it('keeps notices of licences and writes nothing newer than ES2015', () => {
    const code = minifyScript('a.js', '/*! Library, MIT */\n(function (a) { if (a === null || a === undefined) { a = 1; } window.b = a !== null && a !== undefined ? a.c : 2; })(window.a);');

    expect(code).toContain('/*! Library, MIT */');
    expect(code).not.toMatch(/\?\?|\?\.|\*\*/);
  });

  it('fails for a script with an error', () => {
    expect(() => minifyScript('a.js', 'function (')).toThrow(/a\.js cannot be minified/);
  });

  it('reads the scripts from the theme class, without the ones that are minified', () => {
    expect(themeScripts("['vendors/js/a/a.min.js', 'vendors/js/b/b.js', 'src/js/c.js'], 'src/css/d.css'")).toEqual(['vendors/js/b/b.js', 'src/js/c.js']);
  });

  it('writes the checksums the theme compiler compares', () => {
    const { format, files } = JSON.parse(minifiedCopies(['src/js/ä.js'], () => "window.a = 'ä';\n"));
    const sha256 = (text: string): string => createHash('sha256').update(text, 'utf8').digest('hex');

    expect(format).toBe(1);
    expect(files['src/js/ä.js'].source).toBe(sha256("window.a = 'ä';\n"));
    expect(files['src/js/ä.js'].minified).toBe(sha256(files['src/js/ä.js'].code));
  });
});
