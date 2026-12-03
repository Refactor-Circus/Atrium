import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import type { AtriumDashboard, AtriumLayoutWidget, AtriumWidgetDefinition } from '../src/types/atrium'
import fixture from './fixtures/dashboard.json'
import { AtriumDashboardGrid } from '../src/index'
import { clearAtriumData, fieldValue, hasField, httpError, mockAtriumApi, mountSuspended, setField, settle } from '../src/testing/index'

/*
 * The per-placement settings form (AC 26, D-016): in edit mode, a widget
 * whose definition has settings gets a settings button that opens a form of
 * its settings; what it applies goes out with the layout save, without the
 * widget's defaults (D-004); a 422 keyed `widgets.{i}.settings.{key}` shows
 * beside the field.
 */

const { api, toast } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: unknown) => Promise<unknown>>(),
  toast: { add: vi.fn() }
}))

mockAtriumApi(api)
vi.mock('@nuxt/ui/composables/useToast.js', () => ({ useToast: () => toast }))

const dashboard = fixture.data as AtriumDashboard

/** The goals placement, last on the fixture dashboard: index 7 of the layout payload. */
const GOALS = 7

function definition(key: string, overrides: Partial<AtriumWidgetDefinition> = {}): AtriumWidgetDefinition {
  return {
    key,
    label: key,
    description: null,
    icon: null,
    component: key,
    lazy: false,
    default_size: { width: 4, height: 2 },
    min_size: { width: 1, height: 1 },
    defaults: {},
    settings: [],
    ...overrides
  }
}

const catalogue: AtriumWidgetDefinition[] = [
  definition('demo.revenue'),
  definition('demo.goals', {
    defaults: { limit: 5, title: 'Goals' },
    settings: [{ key: 'limit', required: true }, { key: 'title', required: false }]
  })
]

const body = () => new DOMWrapper(document.body)

describe('the widget settings form', () => {
  let wrapper: VueWrapper | null = null

  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(async path => path === '/widgets' ? { data: catalogue } : { data: {} })
    toast.add.mockReset()
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    document.body.innerHTML = ''
  })

  async function editGrid(save = vi.fn(async (_widgets: AtriumLayoutWidget[]) => {})) {
    wrapper = await mountSuspended(AtriumDashboardGrid, { props: { dashboard, editable: true, save }, attachTo: document.body })

    await wrapper.find('[data-testid="atrium-edit-layout"]').trigger('click')
    await settle()

    return { grid: wrapper, save }
  }

  async function openSettings(grid: VueWrapper): Promise<void> {
    await grid.find('[data-testid="atrium-widget-settings"]').trigger('click')
    await settle()
  }

  async function saveLayout(grid: VueWrapper): Promise<void> {
    await grid.find('[data-testid="atrium-save-layout"]').trigger('click')
    await settle()
  }

  it('offers settings only in edit mode, and only for widgets with settings', async () => {
    wrapper = await mountSuspended(AtriumDashboardGrid, { props: { dashboard, editable: true, save: vi.fn() } })

    expect(wrapper.find('[data-testid="atrium-widget-settings"]').exists()).toBe(false)

    await wrapper.find('[data-testid="atrium-edit-layout"]').trigger('click')
    await settle()

    expect(wrapper.findAll('[data-testid="atrium-widget-settings"]')).toHaveLength(1)
    expect(body().find('[data-testid="widget-settings-form"]').exists()).toBe(false)
  })

  it('shows no settings form when no widget has settings', async () => {
    api.mockImplementation(async path => path === '/widgets' ? { data: catalogue.map(w => ({ ...w, defaults: {}, settings: [] })) } : { data: {} })

    const { grid } = await editGrid()

    expect(grid.find('[data-testid="atrium-widget-settings"]').exists()).toBe(false)
    expect(body().find('[data-testid="widget-settings-form"]').exists()).toBe(false)
  })

  it('opens a form of the placement\'s settings, its defaults filled in', async () => {
    const { grid } = await editGrid()

    await openSettings(grid)

    const form = body().find('[data-testid="widget-settings-form"]')

    expect(form.exists()).toBe(true)
    expect(body().find('[role="dialog"]').text()).toContain('Quarterly goals settings')
    expect(fieldValue(grid, 'widget-setting-limit')).toBe(5)
    expect(fieldValue(grid, 'widget-setting-title')).toBe('Goals')
    expect(hasField(grid, 'widget-setting-other')).toBe(false)
  })

  it('sends the applied settings with the layout, without the widget\'s defaults', async () => {
    const { grid, save } = await editGrid()

    await openSettings(grid)
    await setField(grid, 'widget-setting-limit', 10)
    await body().find('[data-testid="widget-settings-apply"]').trigger('click')
    await settle()

    expect(body().find('[data-testid="widget-settings-form"]').exists()).toBe(false)

    await saveLayout(grid)

    const sent = save.mock.calls[0]![0]

    expect(sent[GOALS]!.widget_key).toBe('demo.goals')
    expect(sent[GOALS]!.settings).toEqual({ limit: 10 })
  })

  it('shows the server\'s field errors in the form on a 422, and stays in edit mode', async () => {
    const failure = Object.assign(httpError(422), {
      data: { message: 'The given data was invalid.', errors: { [`widgets.${GOALS}.settings.limit`]: ['The limit must be at least 1.'] } }
    })

    const { grid } = await editGrid(vi.fn(async () => { throw failure }))

    await saveLayout(grid)

    const form = body().find('[data-testid="widget-settings-form"]')

    expect(form.exists()).toBe(true)
    expect(form.text()).toContain('The limit must be at least 1.')
    expect(grid.find('[data-testid="atrium-save-layout"]').exists()).toBe(true)
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error', title: 'Some settings are not valid. Fix them, then save the layout again.' }))
  })
})
