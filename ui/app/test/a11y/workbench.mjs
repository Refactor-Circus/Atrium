/*
 * The browser accessibility check (the a11y workflow): axe-core in Chromium
 * over a served workbench, at WCAG 2.0/2.1 A and AA and 2.2 AA, colour
 * contrast included, in the light and dark colour modes.
 *
 * It signs in through Testbench's `/_workbench`, opens the shell, then
 * checks every page the shell's navigation lists (each section, page and
 * fixture screen, and every suite module the workbench loaded from
 * ATRIUM_SUITE_PATH), and from each of those one page per kind of link it
 * offers under the client path (the first record of a list, say), each once
 * it has settled.
 *
 *   ATRIUM_A11Y_URL      the served workbench (default http://127.0.0.1:8000)
 *   ATRIUM_A11Y_PATHS    more paths to check, space-separated (?tab= screens)
 *   ATRIUM_A11Y_ONLY     check only paths under these prefixes (a package's own)
 *   ATRIUM_A11Y_SCHEMES  colour modes (default "light dark")
 *   ATRIUM_A11Y_REPORT   write the violations as JSON to this file
 *
 * Exits non-zero when any page has a violation.
 */
import AxeBuilder from '@axe-core/playwright'
import { writeFileSync } from 'node:fs'
import { chromium } from 'playwright'

const BASE = (process.env.ATRIUM_A11Y_URL ?? 'http://127.0.0.1:8000').replace(/\/$/, '')
const CLIENT = '/atrium'
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']
const SCHEMES = (process.env.ATRIUM_A11Y_SCHEMES ?? 'light dark').split(/\s+/).filter(Boolean)
const EXTRA = (process.env.ATRIUM_A11Y_PATHS ?? '').split(/\s+/).filter(Boolean)
const ONLY = (process.env.ATRIUM_A11Y_ONLY ?? '').split(/\s+/).filter(Boolean)
const LIMIT = 200

/*
 * Known upstream faults, excluded by the narrowest selector that holds them:
 * Nuxt UI's vertical <UNavigationMenu> renders an open disclosure's chevron
 * as a second accordion trigger, a <span> with aria-expanded inside the
 * item's real <button> trigger (or its link). And the inputs Reka UI
 * renders beside a select, checkbox or file field (`data-hidden`) to mirror
 * its value for form submission, as expectAccessible() leaves them out.
 */
const EXCLUDE = ['[data-testid="atrium-nav-list"] span[aria-expanded]', 'input[data-hidden]']

const browser = await chromium.launch()
const failures = []
let checked = 0

try {
  for (const scheme of SCHEMES) {
    const context = await browser.newContext({ colorScheme: scheme, viewport: { width: 1440, height: 900 } })
    const page = await context.newPage()

    const shell = page.waitForResponse(response => response.url().endsWith('/api/shell') && response.ok(), { timeout: 30_000 })

    await page.goto(`${BASE}/_workbench`, { waitUntil: 'networkidle' })

    const listed = [CLIENT, ...navigationPaths(await (await shell).json()), ...EXTRA]
    const queue = listed.map(path => ({ path, follow: true }))
    const seen = new Set()
    const shapes = new Set(listed.map(shape))

    while (queue.length > 0 && seen.size < LIMIT) {
      const { path, follow } = queue.shift()

      if (seen.has(path)) {
        continue
      }

      seen.add(path)
      await settle(page, path)

      for (const link of follow ? await navigationLinks(page) : []) {
        if (!seen.has(link) && !shapes.has(shape(link))) {
          shapes.add(shape(link))
          queue.push({ path: link, follow: false })
        }
      }

      if (ONLY.length > 0 && path !== CLIENT && !ONLY.some(prefix => path.startsWith(prefix))) {
        continue
      }

      const results = await EXCLUDE.reduce((builder, selector) => builder.exclude(selector), new AxeBuilder({ page }).withTags(TAGS)).analyze()
      checked++

      for (const violation of results.violations) {
        failures.push({ scheme, path, id: violation.id, impact: violation.impact, help: violation.help, nodes: violation.nodes.map(node => ({ target: node.target, html: node.html.slice(0, 300), summary: node.failureSummary })) })
      }

      console.log(`${results.violations.length === 0 ? 'ok  ' : 'FAIL'} [${scheme}] ${path}${results.violations.length ? ` (${results.violations.map(v => v.id).join(', ')})` : ''}`)
    }

    await context.close()
  }
} finally {
  await browser.close()
}

if (process.env.ATRIUM_A11Y_REPORT) {
  writeFileSync(process.env.ATRIUM_A11Y_REPORT, `${JSON.stringify(failures, null, 2)}\n`)
}

for (const failure of failures) {
  console.log(`\n[${failure.impact}] ${failure.id} on ${failure.path} (${failure.scheme}): ${failure.help}`)

  for (const node of failure.nodes) {
    console.log(`  - ${node.target.join(' ')}\n    ${node.html.replace(/\s+/g, ' ')}\n    ${(node.summary ?? '').replace(/\n/g, '\n    ')}`)
  }
}

console.log(`\n${checked} page checks, ${failures.length} violations.`)
process.exit(failures.length > 0 || checked === 0 ? 1 : 0)

/** Opens `path` and waits for the SPA to render it and its requests to finish. */
async function settle(page, path) {
  await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' })
  await page.waitForSelector('[data-testid="atrium-nav-panel"], main', { timeout: 15_000 }).catch(() => {})
  await page.waitForLoadState('networkidle')
  // Transitions (toasts, skeletons fading) end before the check.
  await page.waitForTimeout(300)
}

/** Every internal path the shell's navigation lists, under the client path. */
function navigationPaths(shell) {
  const paths = []
  const walk = (node) => {
    if (Array.isArray(node)) {
      node.forEach(walk)
    } else if (node && typeof node === 'object') {
      if (node.link && typeof node.link.path === 'string' && !node.link.external) {
        paths.push(`${CLIENT}${node.link.path === '/' ? '' : node.link.path}`)
      }

      Object.values(node).forEach(walk)
    }
  }

  walk(shell.navigation ?? shell.data?.navigation ?? shell)

  return [...new Set(paths)]
}

/** A path with its last segment as a wildcard: one record stands for its list. */
function shape(path) {
  return path.replace(/\/[^/]+$/, '/*')
}

/** The client paths the page links to, without query or hash. */
async function navigationLinks(page) {
  const hrefs = await page.$$eval('a[href]', anchors => anchors.map(anchor => anchor.getAttribute('href')))

  return [...new Set(hrefs
    .filter(href => typeof href === 'string' && (href === CLIENT || href.startsWith(`${CLIENT}/`)))
    .map(href => href.split(/[?#]/)[0]))]
}
