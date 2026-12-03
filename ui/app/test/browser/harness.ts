import { readFileSync, statSync } from 'node:fs'
import { createServer, type Server } from 'node:http'
import type { AddressInfo } from 'node:net'
import { extname, join, normalize, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium, type Browser, type Page } from 'playwright'

/*
 * The browser layer's page (AC 1, D-010): the Nuxt client build and the
 * fixture modules, served from a page laid out as the Blade page lays it
 * out (AC 4) — the colour-mode script and the `window.Atrium` queue, Nuxt's
 * runtime config, the import map and the stylesheets, the boot JSON, the
 * module scripts, and Nuxt's entry last — with every file under an asset
 * route of its own, as `atrium.assets` serves them.
 */

/** What the Nuxt build writes beside the client build (`build.json`). */
export interface AtriumBuild {
  key: string
  shared_api: string
  entry: { script: string, styles: string[] }
  imports: Record<string, string>
}

/** A fixture module's `build.json`, as `atriumModule()` writes it. */
interface ModuleBuild {
  key: string
  shared_api: string
  hash: string
}

export interface AtriumPageOptions {
  /** The client path the SPA is served under (Nuxt's `app.baseURL`) */
  clientPath?: string
  /** The fixture modules the page lists, in load order (folders under test/fixtures/modules) */
  modules?: string[]
  /** The path to open, under the client path */
  path?: string
  /** The suite integrations the boot data lists, by key, and whether each is active */
  integrations?: Record<string, boolean>
  /** Atrium's API, by path under `api_base`: the JSON each answers (over `ATRIUM_API`) */
  api?: Record<string, unknown>
}

export interface AtriumPage {
  page: Page
  build: AtriumBuild
  /** The modules the page loaded, in order, and those it left out for another major of the shared API */
  loaded: string[]
  refused: string[]
  /** Where the app's assets are served (Nuxt's `cdnURL`) */
  assetsPath: string
  /** Requests that answered anything but 200, and errors the page threw or logged */
  failures: string[]
  errors: string[]
  close: () => Promise<void>
}

const FIXTURES = fileURLToPath(new URL('../fixtures/modules/', import.meta.url))
const SDK_FIXTURES = fileURLToPath(new URL('../../../sdk/test/fixtures/', import.meta.url))
const ASSETS = '/vendor/atrium/atrium/0123456789ab/'

const dashboard = { uuid: '019ab000-0000-7000-8000-000000000001', name: 'Overview', is_default: true, is_global: false, owned: true, permission: 'owner', version: 1, widgets: [] }

/**
 * What Atrium's API answers the shell and its own pages with: the SDK's
 * contract fixtures (the shell and the settings index) and an empty
 * dashboard. Any other API path answers 404, which the page records as a
 * failure.
 */
export const ATRIUM_API: Record<string, unknown> = {
  '/shell': JSON.parse(readFileSync(join(SDK_FIXTURES, 'shell.json'), 'utf8')),
  '/settings': JSON.parse(readFileSync(join(SDK_FIXTURES, 'settings.json'), 'utf8')),
  '/dashboard': { data: dashboard, meta: { abilities: { update: false, delete: false, share: false, clone: false } } },
  '/dashboards': { data: [dashboard] }
}

const TYPES: Record<string, string> = {
  '.js': 'text/javascript',
  '.mjs': 'text/javascript',
  '.css': 'text/css',
  '.json': 'application/json',
  '.svg': 'image/svg+xml',
  '.woff2': 'font/woff2',
  '.woff': 'font/woff'
}

/** Reads the app's `build.json`. */
export function readBuild(clientDir: string): AtriumBuild {
  return JSON.parse(readFileSync(join(clientDir, 'build.json'), 'utf8')) as AtriumBuild
}

/**
 * The fixture modules the page loads: each built for the app's major of the
 * shared API, as the page's module list keeps them (ModuleRegistry, D-082);
 * the others are refused.
 */
export function selectModules(build: AtriumBuild, modules: string[]): { loaded: string[], refused: string[] } {
  const major = (version: string): string => version.split('.')[0] ?? ''
  const loaded: string[] = []
  const refused: string[] = []

  for (const name of modules) {
    const info = JSON.parse(readFileSync(join(FIXTURES, name, 'dist/atrium/build.json'), 'utf8')) as ModuleBuild

    if (major(info.shared_api) === major(build.shared_api)) {
      loaded.push(name)
    } else {
      refused.push(name)
    }
  }

  return { loaded, refused }
}

/** The page, as the Blade page writes it. */
export function renderPage(build: AtriumBuild, modules: string[], clientPath: string, integrations: Record<string, boolean> = {}): string {
  const json = (value: unknown): string => JSON.stringify(value).replace(/</g, '\\u003c')
  const base = `${clientPath.replace(/\/+$/, '')}/`
  const nuxt = { config: { public: {}, app: { baseURL: base, buildAssetsDir: '/_nuxt/', cdnURL: ASSETS } } }
  const imports = Object.fromEntries(Object.entries(build.imports).map(([specifier, file]) => [specifier, `${ASSETS}${file}`]))
  const scripts = modules.map(name => `/vendor/atrium/${name}/0123456789ab/dist/atrium/atrium.js`)
  const boot = {
    version: '3.0.0',
    api_base: `${base}api`,
    client_path: clientPath,
    locale: 'en',
    csrf_token: null,
    user: { id: 1, name: 'Ada', email: 'ada@example.com' },
    theme: 'atrium',
    integrations: Object.fromEntries(Object.entries(integrations).map(([key, active]) => [key, { api_base: `/${key}/api`, active }])),
    known_integrations: Object.keys(integrations),
    modules: modules.map(name => ({ key: name, integration: name in integrations ? name : null, scripts: [scripts[modules.indexOf(name)]], styles: [] })),
    icons: { remote: false }
  }

  return [
    '<!DOCTYPE html>',
    '<html lang="en" data-atrium-theme="atrium">',
    '<head>',
    '<meta charset="utf-8">',
    '<title>Atrium</title>',
    '<script>window.Atrium = window.Atrium || { queue: [], register: function (module) { this.queue.push(module); } };</script>',
    `<script>window.__NUXT__ = ${json(nuxt)};</script>`,
    `<script type="importmap">${json({ imports })}</script>`,
    ...build.entry.styles.map(file => `<link rel="stylesheet" href="${ASSETS}${file}">`),
    `<script type="application/json" id="atrium-boot">${json(boot)}</script>`,
    '</head>',
    '<body>',
    '<div id="__nuxt"></div>',
    ...scripts.map(src => `<script type="module" src="${src}"></script>`),
    `<script type="module" src="${ASSETS}${build.entry.script}"></script>`,
    '</body>',
    '</html>'
  ].join('\n')
}

function serveFile(root: string, path: string): { body: Buffer, type: string } | null {
  const file = normalize(join(root, decodeURIComponent(path)))

  if (!file.startsWith(root.endsWith(sep) ? root : `${root}${sep}`)) {
    return null
  }

  try {
    if (!statSync(file).isFile()) {
      return null
    }
  } catch {
    return null
  }

  return { body: readFileSync(file), type: TYPES[extname(file)] ?? 'application/octet-stream' }
}

function listen(server: Server): Promise<number> {
  return new Promise(resolve => server.listen(0, '127.0.0.1', () => resolve((server.address() as AddressInfo).port)))
}

/**
 * Serves the app and the fixture modules, opens `path` in Chromium, and
 * waits for the app to mount.
 */
export async function openAtrium(clientDir: string, options: AtriumPageOptions = {}): Promise<AtriumPage> {
  const clientPath = options.clientPath ?? '/atrium'
  const build = readBuild(clientDir)
  const { loaded, refused } = selectModules(build, options.modules ?? [])
  const html = renderPage(build, loaded, clientPath, options.integrations)
  const api: Record<string, unknown> = { ...ATRIUM_API, ...options.api }
  const apiBase = `${clientPath.replace(/\/+$/, '')}/api`
  const failures: string[] = []
  const errors: string[] = []

  const server = createServer((request, response) => {
    const path = new URL(request.url ?? '/', 'http://localhost').pathname
    const module = /^\/vendor\/atrium\/([a-z0-9_-]+)\/[0-9a-f]+\/(.+)$/.exec(path)
    const file = path.startsWith(ASSETS)
      ? serveFile(clientDir, path.slice(ASSETS.length))
      : module && module[1] !== 'atrium' ? serveFile(join(FIXTURES, module[1]!), module[2]!) : null

    if (file !== null) {
      response.writeHead(200, { 'content-type': file.type })
      response.end(file.body)

      return
    }

    if (path.startsWith(`${apiBase}/`)) {
      const answer = api[path.slice(apiBase.length)]

      response.writeHead(answer === undefined ? 404 : 200, { 'content-type': 'application/json' })
      response.end(JSON.stringify(answer ?? { message: 'Not found.' }))

      return
    }

    if (path === clientPath || path.startsWith(`${clientPath}/`)) {
      response.writeHead(200, { 'content-type': 'text/html; charset=utf-8' })
      response.end(html)

      return
    }

    response.writeHead(404, { 'content-type': 'text/plain' })
    response.end('Not found')
  })

  const port = await listen(server)
  let browser: Browser | null = null

  try {
    browser = await chromium.launch()

    const page = await browser.newPage()

    page.on('response', (response) => {
      if (response.status() !== 200) {
        failures.push(`${response.status()} ${new URL(response.url()).pathname}`)
      }
    })
    page.on('requestfailed', request => failures.push(`failed ${request.url()}`))
    page.on('pageerror', error => errors.push(error.message))
    page.on('console', (message) => {
      if (message.type() === 'error') {
        errors.push(message.text())
      }
    })

    await page.goto(`http://127.0.0.1:${port}${clientPath}${options.path ?? '/'}`)
    await page.waitForFunction(() => document.querySelector('#__nuxt[data-v-app]') !== null)

    // What a module gets for `vue` and the SDK through the import map, for
    // the tests' page functions (`window.__atriumShared`).
    await page.addScriptTag({ type: 'module', content: 'import * as vue from \'vue\'; import * as atrium from \'@refactor-circus/atrium\'; window.__atriumShared = { vue, atrium }' })
    await page.waitForFunction(() => '__atriumShared' in window)

    const opened = browser

    return {
      page,
      build,
      loaded,
      refused,
      assetsPath: ASSETS,
      failures,
      errors,
      close: async () => {
        await opened.close()
        await new Promise(resolve => server.close(resolve))
      }
    }
  } catch (error) {
    await browser?.close()
    server.close()

    throw error
  }
}
