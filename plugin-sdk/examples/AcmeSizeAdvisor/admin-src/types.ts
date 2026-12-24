// SPDX-License-Identifier: MIT-0
// Answers of the routes of this plugin.
export const MEASURES = ['chest', 'waist', 'hip'] as const;

export type SizeRow = { size: string } & Record<(typeof MEASURES)[number], [from: number, to: number]>;

export interface SizeTable {
  id: number;
  name: string;
  rows: SizeRow[];
}

export interface TableEntry {
  id: number;
  name: string;
  rows: number;
  articles: number;
}

export interface ArticleTable {
  tableId: number | null;
  tables: Array<{ value: number; label: string }>;
}
