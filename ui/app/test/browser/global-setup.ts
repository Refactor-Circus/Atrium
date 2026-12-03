import { execFileSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { TestProject } from 'vitest/node'

/**
 * Builds the Nuxt app once for every browser test, and hands them the
 * client build's folder. `ATRIUM_CLIENT_DIR` points them at a build made
 * elsewhere instead (a folder holding `build.json`).
 */
export default function setup(project: TestProject): void {
  const given = process.env.ATRIUM_CLIENT_DIR

  if (given) {
    project.provide('clientDir', given)

    return
  }

  const app = fileURLToPath(new URL('../..', import.meta.url))

  execFileSync(process.execPath, [join(app, 'node_modules/nuxt/bin/nuxt.mjs'), 'build'], {
    cwd: app,
    stdio: 'inherit',
    env: { ...process.env, NODE_ENV: 'production' }
  })

  const clientDir = join(app, '.nuxt/dist/client')

  if (!existsSync(join(clientDir, 'build.json'))) {
    throw new Error(`[atrium] The Nuxt build wrote no build.json in ${clientDir}.`)
  }

  project.provide('clientDir', clientDir)
}

declare module 'vitest' {
  export interface ProvidedContext {
    clientDir: string
  }
}
