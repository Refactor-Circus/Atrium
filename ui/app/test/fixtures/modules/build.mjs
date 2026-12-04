/*
 * Builds the browser test's fixture modules with the SDK's module preset
 * (`atriumModule()`), as a suite package builds its own. Their builds are
 * committed: the test loads what a package would ship.
 *
 *   node test/fixtures/modules/build.mjs spike companion boot broken dormant
 *
 * `legacy` stays as it was built by the v2.0 SDK (shared API 1.0) and is never
 * rebuilt: it is the module Atrium v2.1 must refuse.
 */
import { rmSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { atriumModule } from '@refactor-circus/atrium/vite'
import { build } from 'vite'

const names = process.argv.slice(2)

if (names.length === 0) {
  throw new Error('Name the fixture modules to build: node test/fixtures/modules/build.mjs spike companion boot broken dormant')
}

for (const name of names) {
  const root = fileURLToPath(new URL(`./${name}/`, import.meta.url))

  await build({ configFile: false, logLevel: 'warn', ...atriumModule({ key: name, root, inputs: ['src'] }) })

  // The preset writes its declaration files beside the sources; a fixture needs none.
  rmSync(join(root, 'auto-imports.d.ts'), { force: true })
  rmSync(join(root, 'components.d.ts'), { force: true })
}
