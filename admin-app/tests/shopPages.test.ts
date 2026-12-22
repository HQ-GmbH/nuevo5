// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { PageGroup, ShopPage, ShopPageSummary } from '../src/api/types/shop-pages';
import {
  ancestors, embedCode, groupBody, groupForm, groupLoader, groupState, groupsWithoutParent, mediaPaths, menuVariable, pageBody, pagesOf, pageState, possibleParents,
  previewHtml, previousPage, proposedKey, replaceableGroups, searchGroup,
} from '../src/features/shop-pages/shopPages';

const page = (id: number, parentId: number | null, groupIds: number[], name = `P${id}`): ShopPageSummary => ({ id, name, active: true, position: id, parentId, link: '', groupIds });
const group = (id: number, extra: Partial<PageGroup> = {}): PageGroup => ({ id, name: `G${id}`, key: `g${id}`, active: true, mappingId: null, shopIds: [], protected: false, pages: 0, changed: 'h', ...extra });

// 1 and 2 are main pages; 3 stands below 1, but 1 is not in group 20
const PAGES = [page(1, null, [10]), page(2, null, [10, 20]), page(3, 1, [10, 20]), page(4, 3, [10])];

const STORED: ShopPage = {
  ...page(7, null, [10, 20], 'Impressum'), html: '<div class="x">{if $a}<p>b</p>{/if}<img src="{media path=\'media/image/a.png\'}"></div>\r\n', target: '', pageTitle: '', metaKeywords: '',
  metaDescription: '', shopIds: [2, 1], templates: [{ variable: '', path: '' }, { variable: 'x', path: 'a.tpl' }, { variable: '', path: '' }], attributes: { own: null }, children: [], addresses: [], changed: null,
};

describe('tree of a group', () => {
  it('shows a page without its parent on the first level and marks it', async () => {
    expect(pagesOf(PAGES, 10, null).map(({ id, childCount, lost }) => [id, childCount, lost])).toEqual([[1, 1, false], [2, 0, false]]);
    expect(pagesOf(PAGES, 20, null).map(({ id, childCount, lost }) => [id, childCount, lost])).toEqual([[2, 0, false], [3, 0, true]]);
    expect(await groupLoader(() => PAGES, 10)(1, 0)).toMatchObject({ items: [{ id: 3, childCount: 1 }], total: 1 });
  });

  it('names a neighbour the API knows', () => {
    const node = { id: 1, name: 'P1', childCount: 0 };
    expect(previousPage(PAGES, 10, { node, parentId: null, previousId: 2 })).toBe(2);
    expect(previousPage(PAGES, 10, { node, parentId: null, previousId: null })).toBeNull();
    // 3 is no main page: the one before it counts
    expect(previousPage(PAGES, 20, { node, parentId: null, previousId: 3 })).toBe(2);
  });

  it('finds pages with their path', () => {
    expect(searchGroup(PAGES, 10, ' p4 ')).toEqual([{ id: 4, name: 'P4', path: ['P1', 'P3'], pathIds: [1, 3] }]);
    expect(ancestors([page(1, 2, []), page(2, 1, [])], page(1, 2, [])).map((item) => item.id)).toEqual([2]);
  });

  it('knows where a page disappears below another parent', () => {
    const groups = [group(10), group(20)];
    expect(groupsWithoutParent(groups, [10, 20], PAGES[0] ?? null).map((item) => item.id)).toEqual([20]);
    expect(groupsWithoutParent(groups, [10, 20], null)).toEqual([]);
  });

  it('offers no parent below the page itself', () => {
    expect(possibleParents(PAGES, 3).map(({ page: item, depth }) => [item.id, depth])).toEqual([[1, 0], [2, 0]]);
    expect(possibleParents(PAGES, null).map(({ page: item, depth }) => [item.id, depth])).toEqual([[1, 0], [3, 1], [4, 2], [2, 0]]);
  });
});

describe('form of a page', () => {
  it('sends nothing without a change, so the content stays as it is', () => {
    const edit = pageState(STORED);
    edit.groupIds.reverse();
    edit.shopIds.reverse();
    edit.attributes.own = '';
    expect(pageBody(pageState(STORED), edit)).toEqual({});
  });

  it('sends only what changed', () => {
    const edit = pageState(STORED);
    Object.assign(edit, { name: 'Neu', metaDescription: null, active: false, position: '', parentId: 3, shopIds: [] });
    edit.templates[0] = { variable: 'y', path: 'b.tpl' };
    expect(pageBody(pageState(STORED), edit)).toEqual({
      name: 'Neu', active: false, parentId: 3, shopIds: [], templates: [{ variable: 'y', path: 'b.tpl' }, { variable: 'x', path: 'a.tpl' }, { variable: '', path: '' }],
    });
    // the stored record is not touched by the form
    expect(STORED.templates[0]).toEqual({ variable: '', path: '' });
  });

  it('shows pictures in the preview and leaves other tags', () => {
    expect(mediaPaths(STORED.html + STORED.html)).toEqual(['media/image/a.png']);
    expect(previewHtml('<img src="{media path=\'media/image/a.png\'}">{media path="media/b.png"}{if $a}', new Map([['media/image/a.png', 'https://shop.test/a.png']])))
      .toBe('<img src="https://shop.test/a.png">{media path="media/b.png"}{if $a}');
  });

  it('writes the link for texts', () => {
    expect(embedCode(4, 'A & "B"')).toBe('<a href="{url controller=custom sCustom=4}" title="A &amp; &quot;B&quot;">A &amp; &quot;B&quot;</a>');
  });
});

describe('page groups', () => {
  it('knows whether the shop shows a group', () => {
    const active = [group(2)];
    expect(groupState(group(1), active)).toBe('shown');
    expect(groupState(group(1, { active: false }), active)).toBe('inactive');
    expect(groupState(group(1, { mappingId: 2 }), active)).toBe('noShop');
    expect(groupState(group(1, { mappingId: 2, shopIds: [1] }), active)).toBe('shown');
    // SitePageMenu leaves out a replacement of an inactive group
    expect(groupState(group(1, { mappingId: 2, shopIds: [1] }), [group(2, { active: false })])).toBe('targetInactive');
  });

  it('offers only groups that can be replaced', () => {
    const groups = [group(1), group(2, { mappingId: 1 }), group(3), group(4, { protected: true })];
    expect(replaceableGroups(groups, null).map((item) => item.id)).toEqual([1, 3]);
    expect(replaceableGroups(groups, 3).map((item) => item.id)).toEqual([1]);
    expect(replaceableGroups(groups, 1)).toEqual([]);
  });

  it('writes the variable for templates so that Smarty does not subtract', () => {
    expect(menuVariable('bottom2')).toBe('{$sMenu.bottom2}');
    expect(menuVariable('my-menu')).toBe("{$sMenu['my-menu']}");
  });

  it('proposes a key and sends only changes', () => {
    expect(proposedKey('Service & Hilfe für Sie')).toBe('serviceHilfeFuerSie');
    const stored = groupForm(group(1, { shopIds: [1, 2] }));
    expect(groupBody(stored, { ...stored, shopIds: [2, 1] })).toEqual({});
    expect(groupBody(stored, { ...stored, name: ' Neu ', mappingId: 3, shopIds: [] })).toEqual({ name: 'Neu', mappingId: 3, shopIds: [] });
  });
});
