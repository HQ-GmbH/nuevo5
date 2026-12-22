// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { allowedLink, unsupportedMarkup } from '../src/html';

describe('unsupportedMarkup', () => {
  it('keeps template tags the editor would escape', () => {
    expect(unsupportedMarkup('<p>{if $a > 1}x{/if}</p>')).toEqual(['{…}']);
    expect(unsupportedMarkup('<p>{if $a && $b}x{/if}</p>')).toEqual(['{…}']);
    expect(unsupportedMarkup('<p><a href="{url controller=custom sCustom=4}">x</a></p>')).toEqual(['href (a)']);
    expect(unsupportedMarkup('<p>{if $a}x{/if} {config name=shopName} { a > b } {$x &amp; y}</p>')).toEqual([]);
  });

  it('accepts what the visual editor keeps', () => {
    expect(unsupportedMarkup('')).toEqual([]);
    expect(unsupportedMarkup('Nur Text, 3 < 4 & 5 > 2')).toEqual([]);
    expect(unsupportedMarkup('<p>Hallo <b>Welt</b><br/><a href="https://example.org" target="_blank" rel="noopener">Link</a></p>')).toEqual([]);
    expect(unsupportedMarkup('<H2>Titel</H2><ol start="3"><li>a</li></ol><pre><code>x</code></pre><hr>')).toEqual([]);
    expect(unsupportedMarkup('<a href="/agb">AGB</a> <a href="#oben">oben</a> <a href=mailto:info@example.org>Mail</a>')).toEqual([]);
  });

  it('reports elements, attributes and comments the editor would drop', () => {
    expect(unsupportedMarkup('<section class="box"><p style="color:red">x</p></section>')).toEqual(['<section>', 'style (p)']);
    expect(unsupportedMarkup('<iframe src="/a"></iframe><img src="a.png" srcset="b.png">')).toEqual(['<iframe>', 'srcset (img)']);
    expect(unsupportedMarkup('<table><caption>x</caption><thead><tr><td>a</td></tr></thead></table>')).toEqual(['<caption>', '<thead>']);
    expect(unsupportedMarkup('<script>alert(1)</script>')).toEqual(['<script>']);
    expect(unsupportedMarkup('<!-- Hinweis --><p>x</p>')).toEqual(['<!-- -->']);
    expect(unsupportedMarkup('<!DOCTYPE html><p>x</p>')).toEqual(['<!…>']);
    expect(unsupportedMarkup('<p data-x="1" onclick="y()">x</p>')).toEqual(['data-x (p)', 'onclick (p)']);
  });

  it('treats a quoted ">" as part of the attribute', () => {
    expect(unsupportedMarkup('<a href="/x?a>b">x</a>')).toEqual(['href (a)']);
    expect(unsupportedMarkup('<a data-x="a>b" href="/x">x</a>')).toEqual(['data-x (a)']);
  });

  it('reports links the editor would not keep', () => {
    expect(unsupportedMarkup('<a href="javascript:alert(1)">x</a>')).toEqual(['href (a)']);
    expect(unsupportedMarkup('<a href="java&#x09;script:alert(1)">x</a>')).toEqual(['href (a)']);
    expect(unsupportedMarkup('<a href="javascript&colon;alert(1)">x</a>')).toEqual(['href (a)']);
  });

  it('keeps malformed markup in source mode', () => {
    expect(unsupportedMarkup('<p>offen <div')).toEqual(['<…>']);
  });
});

describe('allowedLink', () => {
  it('accepts web, mail, phone and relative links', () => {
    for (const href of ['https://example.org/a?b=c', 'http://example.org', 'mailto:a@example.org', 'tel:+49301234', '/agb', 'agb', '#oben', '?seite=2']) {
      expect(allowedLink(href), href).toBe(true);
    }
  });

  it('rejects other schemes and protocol-relative links', () => {
    for (const href of ['', 'javascript:alert(1)', 'JavaScript:x', 'data:text/html,x', 'vbscript:x', '//evil.example', 'java\tscript:x', 'a b', 'file:///etc/passwd']) {
      expect(allowedLink(href), href).toBe(false);
    }
  });
});
