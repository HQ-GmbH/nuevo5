// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Snapshot of what plugins can use in the user interface, plugin-sdk/api/admin.json (plugin-sdk/api/README.md):
// "npm run plugin-api" compares it with the code, "npm run plugin-api -- --write" writes it. Comments, the order of
// members and spaces do not count. tools/plugin-api/php.php compares it with the last release of the SDK.
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';

const ROOT = new URL('../../', import.meta.url);
const SNAPSHOT = new URL('plugin-sdk/api/admin.json', ROOT);
const TYPES = 'plugin-sdk/admin/index.d.ts';

/** Libraries whose major version is part of the interface; index.d.ts may only import from the first three */
const LIBRARIES = ['vue', 'vue-router', 'vue-i18n', 'vuetify'];
/** Colours of the design plugins may name, with "on-…" where there is one */
const COLORS = ['background', 'surface', 'surface-light', 'primary', 'secondary', 'info', 'success', 'warning', 'error', 'muted', 'selection'];

export type Description = string | string[] | { [name: string]: Description };

const printer = ts.createPrinter({ removeComments: true });

function parse(name: string, code: string): ts.SourceFile {
  return ts.createSourceFile(name, code, ts.ScriptTarget.ES2022, true, ts.ScriptKind.TS);
}

function text(node: ts.Node): string {
  return printer.printNode(ts.EmitHint.Unspecified, node, node.getSourceFile()).replace(/\s+/g, ' ');
}

function sorted(entries: Array<[string, Description]>): Record<string, Description> {
  const result = new Map<string, Description>();
  for (const [name, value] of entries.sort(([a], [b]) => (a < b ? -1 : 1))) {
    const other = result.get(name);
    if (other !== undefined && (typeof value !== 'string' || (typeof other !== 'string' && !Array.isArray(other)))) {
      throw new Error(`"${name}" stands twice in ${TYPES}. Write it in one place.`);
    }
    // Several signatures of one method
    result.set(name, other === undefined ? value : [...(typeof other === 'string' ? [other] : other as string[]), value as string].sort());
  }
  return Object.fromEntries(result);
}

function parameters(node: ts.NodeWithTypeArguments | ts.InterfaceDeclaration | ts.TypeAliasDeclaration | ts.SignatureDeclaration): string {
  const list = 'typeParameters' in node ? node.typeParameters : undefined;
  return list ? `<${list.map(text).join(', ')}>` : '';
}

function members(nodes: ts.NodeArray<ts.TypeElement>): Array<[string, Description]> {
  const result: Array<[string, Description]> = [];
  for (const node of nodes) {
    if (ts.isPropertySignature(node)) {
      const name = ts.isStringLiteral(node.name) ? node.name.text : text(node.name);
      result.push([name + (node.questionToken ? '?' : ''), node.type ? describe(node.type) : 'any']);
    } else if (ts.isMethodSignature(node)) {
      result.push([text(node.name) + (node.questionToken ? '?' : ''), `${parameters(node)}(${node.parameters.map(text).join(', ')}): ${node.type ? text(node.type) : 'any'}`]);
    } else if (ts.isIndexSignatureDeclaration(node)) {
      result.push([`[${node.parameters.map(text).join(', ')}]?`, describe(node.type)]);
    } else {
      throw new Error(`Unknown kind of member in ${TYPES}: ${text(node)}`);
    }
  }
  return result;
}

/** An object type member by member, so that a difference names the member; everything else as text */
function describe(node: ts.TypeNode): Description {
  if (ts.isTypeLiteralNode(node)) {
    return sorted(members(node.members));
  }
  if (ts.isIntersectionTypeNode(node) && node.types.some(ts.isTypeLiteralNode)) {
    const others = node.types.filter((type) => !ts.isTypeLiteralNode(type)).map(text);
    return sorted([
      ...(others.length ? [['&', others.sort()] as [string, Description]] : []),
      ...node.types.filter(ts.isTypeLiteralNode).flatMap((type) => members(type.members)),
    ]);
  }
  if (ts.isTypeReferenceNode(node) && text(node.typeName) === 'SdkComponent') {
    return Object.fromEntries((node.typeArguments ?? []).map((type, index) => [['props', 'slots', 'exposed'][index] ?? index, describe(type)]));
  }
  return text(node);
}

/** All types of index.d.ts; those without "export" stand in exported ones. */
export function describeTypes(code: string): Record<string, Description> {
  const result: Array<[string, Description]> = [];
  for (const statement of parse(TYPES, code).statements) {
    if (ts.isImportDeclaration(statement)) {
      const from = (statement.moduleSpecifier as ts.StringLiteral).text;
      if (!LIBRARIES.slice(0, 3).includes(from)) {
        throw new Error(`${TYPES} imports from "${from}". Plugins only get vue, vue-router and vue-i18n: write the type into index.d.ts.`);
      }
    } else if (ts.isInterfaceDeclaration(statement)) {
      const parents = (statement.heritageClauses ?? []).flatMap((clause) => clause.types.map(text));
      result.push([statement.name.text + parameters(statement), sorted([
        ...(parents.length ? [['extends', parents.sort()] as [string, Description]] : []),
        ...members(statement.members),
      ])]);
    } else if (ts.isTypeAliasDeclaration(statement)) {
      result.push([
        statement.name.text + parameters(statement),
        ts.isUnionTypeNode(statement.type) ? statement.type.types.map(text).sort() : describe(statement.type),
      ]);
    } else {
      throw new Error(`Unknown kind of statement in ${TYPES}: ${text(statement)}`);
    }
  }
  return sorted(result);
}

/** Names of the properties of the object literals assigned to a property $name anywhere in the code. */
export function keysOf(name: string, code: string): string[][] {
  const result: string[][] = [];
  const visit = (node: ts.Node): void => {
    if (ts.isPropertyAssignment(node) && text(node.name) === name && ts.isObjectLiteralExpression(node.initializer)) {
      result.push(node.initializer.properties.flatMap((property) => (property.name ? [ts.isStringLiteral(property.name) ? property.name.text : text(property.name)] : [])));
    }
    ts.forEachChild(node, visit);
  };
  visit(parse('code.ts', code));
  return result;
}

export function snapshot(): Record<string, Description> {
  const read = (file: string): string => readFileSync(new URL(file, ROOT), 'utf8');
  const themes = keysOf('colors', read('admin-app/src/theme.ts'));
  const inAllThemes = (color: string): boolean => themes.length === 2 && themes.every((colors) => colors.includes(color));
  const versions = (JSON.parse(read('admin-app/package.json')) as { dependencies: Record<string, string> }).dependencies;
  return {
    types: describeTypes(read(TYPES)),
    components: keysOf('components', read('admin-app/src/plugins/vuetify.ts')).flat().sort(),
    colors: COLORS.flatMap((color) => [color, `on-${color}`]).filter(inAllThemes).sort(),
    libraries: Object.fromEntries(LIBRARIES.map((name) => [name, (versions[name] ?? '').split('.')[0] ?? ''])),
  };
}

function flat(value: Description, path = ''): Map<string, string> {
  if (typeof value === 'string') {
    return new Map([[path, value]]);
  }
  const entries = Array.isArray(value) ? value.map((item): [string, Description] => [item, '']) : Object.entries(value);
  if (entries.length === 0 && path !== '') {
    return new Map([[path, '{}']]);
  }
  return new Map(entries.flatMap(([name, item]) => [...flat(item, path === '' ? name : `${path}.${name}`)]));
}

/** One line for each difference; an empty list if there is none. */
export function differences(before: Description, after: Description): string[] {
  const [old, current] = [flat(before), flat(after)];
  const lines: string[] = [];
  for (const [path, value] of old) {
    const now = current.get(path);
    if (now === undefined) {
      lines.push(`  removed  ${path}${value ? `   (was: ${value})` : ''}`);
    } else if (now !== value) {
      lines.push(`  changed  ${path}\n             from: ${value}\n             to:   ${now}`);
    }
  }
  for (const [path, value] of current) {
    if (!old.has(path)) {
      lines.push(`  added    ${path}${value ? `   (${value})` : ''}`);
    }
  }
  return lines;
}

/** What to do about a snapshot that does not fit the code; null if it fits. */
export function problem(): string | null {
  let stored = '{}';
  try {
    stored = readFileSync(SNAPSHOT, 'utf8');
  } catch {
    // not written yet
  }
  const current = snapshot();
  if (stored === json(current)) {
    return null;
  }
  const lines = differences(JSON.parse(stored) as Description, current);
  return `The public interface for plugins in the user interface has changed (${TYPES}, components of Vuetify, colours, versions of the libraries):

${lines.join('\n') || '  only the order or the form of admin.json'}

Not on purpose: undo the change, plugins rely on it.
On purpose:
  1. npm run plugin-api -- --write    (in admin-app/)
  2. Commit plugin-sdk/api/admin.json.
  3. Describe in a note "Plugin-SDK" in changelog.d/<name>.md what the makers of plugins have to do.
More about it: plugin-sdk/api/README.md`;
}

function json(value: Description): string {
  return `${JSON.stringify(value, null, 4)}\n`;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  if (process.argv.includes('--write')) {
    writeFileSync(SNAPSHOT, json(snapshot()));
    console.log('Written: plugin-sdk/api/admin.json. Do not forget the note in changelog.d/ (plugin-sdk/api/README.md).');
  } else {
    const message = problem();
    if (message !== null) {
      console.error(message);
      if (process.env.GITHUB_ACTIONS === 'true') {
        console.log('::error title=Plugin SDK::The public interface for plugins has changed. What to do is in the log of this step.');
      }
      process.exit(1);
    }
    console.log('plugin-sdk/api/admin.json is up to date.');
  }
}
