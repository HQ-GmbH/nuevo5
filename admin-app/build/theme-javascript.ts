// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Minified copies of the scripts of the theme "Responsive" for the release package (docs/handbuch/STICHPUNKTE.md,
// "JavaScript-Komprimierung der Themes"): "node build/theme-javascript.ts" writes them to javascript.min.json of the
// theme, "--check" compares them with the sources. The sources stay as they are. The theme compiler
// (Nuevo5\Components\Theme\MinifiedJavascript) takes a copy only while the checksum of the source is the same.
import { createHash } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { minifySync } from 'vite';

export const FORMAT = 1;

interface Copy {
  source: string;
  minified: string;
  code: string;
}

function sha256(text: string): string {
  return createHash('sha256').update(text).digest('hex');
}

/**
 * Only names of local variables get shorter. Global names, properties and the names of functions (Function.name) stay,
 * reading a property counts as an effect ("element.offsetHeight;" makes the browser draw), and the result needs no newer
 * browser than ES2015.
 */
export function minifyScript(name: string, source: string): string {
  const { code, errors } = minifySync(name, source, {
    module: false,
    sourcemap: false,
    compress: {
      target: 'es2015',
      keepNames: { function: true, class: true },
      treeshake: { propertyReadSideEffects: 'always', propertyWriteSideEffects: true, unknownGlobalSideEffects: true },
    },
    mangle: { toplevel: false, keepNames: true },
    codegen: { removeWhitespace: true, legalComments: 'inline' },
  });
  if (errors.length > 0 || code.trim() === '') {
    throw new Error(`${name} cannot be minified: ${errors.map((error) => error.message).join('; ') || 'empty result'}`);
  }

  return code.trim();
}

/** Scripts the theme compiles, without the ones that are minified already */
export function themeScripts(themeClass: string): string[] {
  const names = [...themeClass.matchAll(/'((?:src|vendors)\/js\/[^']+\.js)'/g)].map((match) => match[1] as string);

  return names.filter((name) => !name.endsWith('.min.js'));
}

export function minifiedCopies(names: string[], read: (name: string) => string): string {
  const files: Record<string, Copy> = {};
  for (const name of names) {
    const source = read(name);
    const code = minifyScript(name, source);
    files[name] = { source: sha256(source), minified: sha256(code), code };
  }

  return `${JSON.stringify({ format: FORMAT, files }, null, 1)}\n`;
}

function main(options: string[]): void {
  const theme = fileURLToPath(new URL('../../themes/Frontend/Responsive/', import.meta.url));
  const target = `${theme}javascript.min.json`;
  const names = themeScripts(readFileSync(`${theme}Theme.php`, 'utf8'));
  if (names.length === 0) {
    throw new Error(`No scripts found in ${theme}Theme.php`);
  }
  const copies = minifiedCopies(names, (name) => readFileSync(`${theme}frontend/_public/${name}`, 'utf8'));
  if (options.includes('--check')) {
    if (!existsSync(target) || readFileSync(target, 'utf8') !== copies) {
      throw new Error(`${target} is missing or does not belong to the scripts. Run "npm run theme-javascript".`);
    }
    console.log(`Minified copies of ${names.length} scripts are up to date.`);

    return;
  }
  writeFileSync(target, copies);
  console.log(`Minified copies of ${names.length} scripts written to ${target}`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  main(process.argv.slice(2));
}
