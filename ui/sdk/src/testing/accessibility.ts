import type { AxeResults, ContextObject, Result, RunOptions } from 'axe-core'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'

/*
 * Automated accessibility checks for a module's Vitest suite: axe-core run
 * over what a test mounted, against WCAG 2.0, 2.1 and 2.2 A and AA. A screen,
 * widget or shell action that passes here still runs through the browser
 * job (Atrium's a11y workflow), which also checks what happy-dom cannot.
 */

/** The WCAG levels every check runs: 2.0 and 2.1 A and AA, and 2.2 AA (2.2 adds no level A rule axe checks). */
export const ATRIUM_WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] as const

/**
 * Rules off by default in a unit test:
 * - `color-contrast`: happy-dom lays nothing out and computes no colours, so
 *   axe cannot measure contrast here (the browser job does).
 * - `region`: a test mounts one component, not a page, so its content sits
 *   outside the page's landmarks by construction.
 */
const OFF_IN_UNIT_TESTS = ['color-contrast', 'region'] as const

/**
 * Nodes left out of every check: the inputs Reka UI renders beside a select,
 * checkbox or file field (`data-hidden`, visually hidden, out of the tab
 * order) to mirror its value for native form submission. They have no label
 * of their own upstream; the visible control they mirror is checked.
 */
export const ATRIUM_AXE_EXCLUDE = ['input[data-hidden]'] as const

export interface ExpectAccessibleOptions {
  /** More rules to switch off, each with the reason in the test */
  disable?: string[]
  /** Rules to switch back on, or other rule settings, as axe takes them */
  rules?: RunOptions['rules']
}

type Target = VueWrapper | DOMWrapper<Element> | Element

/**
 * Fails the test with every axe violation in `target` (a mounted wrapper,
 * a `find()` result or an element). A wrapper that is not attached to the
 * document is attached for the check and put back afterwards, so the rules
 * that look things up by id (labels, `aria-labelledby`) see the whole tree.
 * Overlays Nuxt UI teleports to <body> are checked by passing
 * `document.body`.
 */
export async function expectAccessible(target: Target, options: ExpectAccessibleOptions = {}): Promise<void> {
  const element = toElement(target)
  const results = await runAxe(element, options)

  if (results.violations.length > 0) {
    throw new Error(`Expected no accessibility violations, found ${results.violations.length}:\n\n${results.violations.map(describe).join('\n\n')}`)
  }
}

/** The raw axe results for `target`, for a test that asserts on them. */
export async function axeResults(target: Target, options: ExpectAccessibleOptions = {}): Promise<AxeResults> {
  return runAxe(toElement(target), options)
}

function toElement(target: Target): Element {
  if (target instanceof Element) {
    return target
  }

  const element = (target as VueWrapper).element ?? (target as DOMWrapper<Element>).element

  if (!(element instanceof Element)) {
    throw new TypeError('[atrium] expectAccessible() needs an element: the wrapper rendered nothing (or only text).')
  }

  return element
}

// axe keeps one run at a time per document.
let queue: Promise<unknown> = Promise.resolve()

async function runAxe(element: Element, options: ExpectAccessibleOptions): Promise<AxeResults> {
  const rules: NonNullable<RunOptions['rules']> = {}

  for (const id of [...OFF_IN_UNIT_TESTS, ...(options.disable ?? [])]) {
    rules[id] = { enabled: false }
  }

  Object.assign(rules, options.rules ?? {})

  // Imported on first use: axe-core is an optional peer, needed only by a
  // suite that checks accessibility, so the rest of the testing entry loads
  // without it.
  const { default: axe } = await import('axe-core')

  const run = async (): Promise<AxeResults> => {
    const detached = !element.isConnected
    const parent = element.parentNode
    const next = element.nextSibling
    const host = detached ? document.body.appendChild(document.createElement('div')) : null

    if (host) {
      host.appendChild(element)
    }

    try {
      const context: ContextObject = { include: [element], exclude: ATRIUM_AXE_EXCLUDE.map(selector => [selector]) }

      return await axe.run(context, {
        runOnly: { type: 'tag', values: [...ATRIUM_WCAG_TAGS] },
        rules,
        resultTypes: ['violations']
      })
    } finally {
      if (host) {
        if (parent) {
          parent.insertBefore(element, next)
        }

        host.remove()
      }
    }
  }

  const result = queue.then(run, run)
  queue = result.catch(() => undefined)

  return result
}

function describe(violation: Result): string {
  const nodes = violation.nodes.map(node => `  - ${node.target.join(' ')}\n    ${node.html.replace(/\s+/g, ' ').slice(0, 200)}\n    ${(node.failureSummary ?? '').replace(/\n/g, '\n    ')}`)

  return `[${violation.impact ?? 'minor'}] ${violation.id}: ${violation.help} (${violation.helpUrl})\n${nodes.join('\n')}`
}
