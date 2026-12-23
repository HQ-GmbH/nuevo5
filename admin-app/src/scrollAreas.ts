// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Tables that are wider than their place: they can be reached and scrolled with the keyboard and show at the cut edge
// that there is more (styles/backend.css). One watcher for the tables of all pages instead of a wrapper around each.

const TABLE = '.v-table__wrapper';

export type ScrollEdge = 'start' | 'middle' | 'end';

/** Where a scrolled area stands; null if everything fits. One pixel of tolerance for rounded widths. */
export function scrollEdge(area: Pick<HTMLElement, 'clientWidth' | 'scrollLeft' | 'scrollWidth'>): ScrollEdge | null {
  const rest = area.scrollWidth - area.clientWidth;
  if (rest <= 1) {
    return null;
  }

  return area.scrollLeft <= 1 ? 'start' : area.scrollLeft >= rest - 1 ? 'end' : 'middle';
}

/** Text of a heading without the buttons and explanations beside it, e.g. "Adressen", not "AdressenAdresse hinzufügen". */
function ownText(heading: Element): string {
  const copy = heading.cloneNode(true) as Element;
  copy.querySelectorAll('button, a, p, div, [role=note]').forEach((part) => part.remove());

  return (copy.textContent?.trim() || heading.textContent?.trim()) ?? '';
}

/** Name of the table: its caption, else the heading of its card or section. */
export function areaName(area: Element): string {
  const name = area.querySelector('caption') ?? area.closest('.v-card, section, .v-dialog')?.querySelector('h2, h3, .v-card-title') ?? document.querySelector('h1');

  return name === null ? '' : ownText(name);
}

function mark(area: HTMLElement): void {
  const edge = scrollEdge(area);
  if (edge === null) {
    if (area.dataset.scroll !== undefined) {
      delete area.dataset.scroll;
      ['tabindex', 'role', 'aria-label'].forEach((name) => area.removeAttribute(name));
    }
    return;
  }
  if (area.dataset.scroll === undefined) {
    area.tabIndex = 0;
    area.setAttribute('role', 'region');
    area.setAttribute('aria-label', areaName(area));
  }
  area.dataset.scroll = edge;
}

/** Watches all tables below $root, also those of dialogs and later pages. Returns the function that ends it. */
export function watchScrollAreas(root: HTMLElement): () => void {
  const known = new Set<HTMLElement>();
  const onScroll = (event: Event): void => mark(event.currentTarget as HTMLElement);
  const sizes = new ResizeObserver((entries) => {
    new Set(entries.map((entry) => entry.target.closest<HTMLElement>(TABLE))).forEach((area) => area && mark(area));
  });

  function find(): void {
    known.forEach((area) => {
      if (!area.isConnected) {
        sizes.unobserve(area);
        area.removeEventListener('scroll', onScroll);
        known.delete(area);
      }
    });
    root.querySelectorAll<HTMLElement>(TABLE).forEach((area) => {
      if (!known.has(area)) {
        known.add(area);
        area.addEventListener('scroll', onScroll, { passive: true });
        sizes.observe(area);
        if (area.firstElementChild) {
          sizes.observe(area.firstElementChild);
        }
      }
    });
  }

  let planned = 0;
  const changes = new MutationObserver(() => {
    planned ||= requestAnimationFrame(() => {
      planned = 0;
      find();
    });
  });
  changes.observe(root, { childList: true, subtree: true });
  find();

  return () => {
    changes.disconnect();
    sizes.disconnect();
    cancelAnimationFrame(planned);
    known.forEach((area) => area.removeEventListener('scroll', onScroll));
  };
}
