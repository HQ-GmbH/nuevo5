// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Light or dark (docs/backend/shell.md). The choice belongs to the user (setting "nuevo5.shell") and is copied into the
// browser, so that the sign-in and the first paint already have it.
import type { ThemeDefinition } from 'vuetify';
import { CHART_COLORS, CHART_COLORS_DARK, chartVariables } from './charts';

export type ThemeChoice = 'system' | 'light' | 'dark';

export const THEME_CHOICES: readonly ThemeChoice[] = ['system', 'light', 'dark'];
const STORAGE_KEY = 'nuevo5.theme';

/**
 * Colours of the design. "primary" is the petrol of the signet; on dark surfaces text in it would be too dark, there it
 * is lighter and only filled buttons keep the petrol (styles/backend.css). Texts have a contrast of at least 4.5:1, also
 * on the tinted ground of chips and messages: therefore the green is a little darker than in the design (#1B7F3B: 4.3:1).
 */
export const THEMES: Readonly<Record<'light' | 'dark', ThemeDefinition>> = {
  light: {
    dark: false,
    colors: {
      background: '#FFFFFF', surface: '#FFFFFF', 'surface-bright': '#FFFFFF', 'surface-light': '#F4F7F6', 'surface-variant': '#0F2524',
      'on-background': '#0F2524', 'on-surface': '#0F2524', 'on-surface-variant': '#FFFFFF',
      primary: '#0B6E69', focus: '#0B6E69', 'on-primary': '#FFFFFF', secondary: '#4A5A58', 'on-secondary': '#FFFFFF', info: '#0B6E69',
      error: '#B42318', 'on-error': '#FFFFFF', success: '#197536', 'on-success': '#FFFFFF', warning: '#8A4F00', 'on-warning': '#FFFFFF',
      muted: '#4A5A58', selection: '#E3EFED', 'on-selection': '#0F2524', bar: '#0F2524', 'on-bar': '#FFFFFF',
    },
    variables: {
      'border-color': '#DCE4E2', 'border-opacity': 1, 'high-emphasis-opacity': 1, 'medium-emphasis-opacity': 0.76, 'disabled-opacity': 0.62,
      'theme-kbd': '#F4F7F6', 'theme-on-kbd': '#0F2524', 'theme-code': '#F4F7F6', 'theme-on-code': '#0F2524', ...chartVariables(CHART_COLORS),
    },
  },
  dark: {
    dark: true,
    colors: {
      background: '#0F2524', surface: '#0F2524', 'surface-bright': '#16302F', 'surface-light': '#16302F', 'surface-variant': '#F2F6F5',
      'on-background': '#F2F6F5', 'on-surface': '#F2F6F5', 'on-surface-variant': '#0F2524',
      primary: '#6FC7BF', focus: '#6FC7BF', 'on-primary': '#0A1918', secondary: '#A9BAB7', 'on-secondary': '#0A1918', info: '#6FC7BF',
      error: '#F97066', 'on-error': '#0A1918', success: '#5BC27A', 'on-success': '#0A1918', warning: '#E8B26A', 'on-warning': '#0A1918',
      muted: '#A9BAB7', selection: '#1D4441', 'on-selection': '#F2F6F5', bar: '#0A1918', 'on-bar': '#FFFFFF',
    },
    variables: {
      'border-color': '#2A4644', 'border-opacity': 1, 'high-emphasis-opacity': 1, 'medium-emphasis-opacity': 0.7, 'disabled-opacity': 0.62,
      'theme-kbd': '#16302F', 'theme-on-kbd': '#F2F6F5', 'theme-code': '#16302F', 'theme-on-code': '#F2F6F5', ...chartVariables(CHART_COLORS_DARK),
    },
  },
};

export function toThemeChoice(value: unknown): ThemeChoice {
  return THEME_CHOICES.find((choice) => choice === value) ?? 'system';
}

function systemIsDark(): boolean {
  return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
}

export function themeName(choice: ThemeChoice, dark: boolean = systemIsDark()): 'light' | 'dark' {
  return choice === 'system' ? (dark ? 'dark' : 'light') : choice;
}

export function storedTheme(): ThemeChoice {
  try {
    return toThemeChoice(localStorage.getItem(STORAGE_KEY));
  } catch {
    return 'system';
  }
}

let current: ThemeChoice = 'system';

/** Shows the theme and remembers it in the browser. $change sets the theme of Vuetify. */
export function applyTheme(choice: ThemeChoice, change: (name: string) => void): void {
  current = choice;
  const name = themeName(choice);
  change(name);
  // scroll bars, date pickers and other parts drawn by the browser
  document.documentElement.style.colorScheme = name;
  try {
    localStorage.setItem(STORAGE_KEY, choice);
  } catch {
    // storage is full or forbidden: the sign-in then follows the system
  }
}

/** Follows the system while "system" is chosen. */
export function followSystem(change: (name: string) => void): void {
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (current === 'system') {
      applyTheme('system', change);
    }
  });
}
