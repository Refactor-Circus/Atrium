import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import type { AtriumDashboard, AtriumLayoutWidget, AtriumWidgetDefinition, AtriumWidgetSettingsProps } from '../src/types/atrium'
import fixture from './fixtures/dashboard.json'
import AtriumWidgetPicker from '../src/components/AtriumWidgetPicker.vue'
import { AtriumDashboardGrid, resetAtrium, useAtrium } from '../src/index'
import { clearAtriumData, mockAtriumApi, mountSuspended, settle, useTestModule } from '../src/testing/index'

/*
 * A widget's own settings editor (`useAtrium().widgetSettings()`,
 * `defineAtriumModule({ widgetSettings })`): in edit mode it opens in place
 * of the generic settings form, for a widget with or without declared
 * settings, and as the widget is added. What it applies goes out with the
 * layout save.
 */

const { api, toast } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: unknown) => Promise<unknown>>(),
  toast: { add: vi.fn() }
}))

mockAtriumApi(api)
vi.mock('@nuxt/ui/composables/useToast.js', () => ({ useToast: () => toast }))

const dashboard = fixture.data as AtriumDashboard

/** The revenue placement, first on the fixture dashboard. */
const REVENUE = 0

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
  definition('demo.goals', { defaults: { limit: 5 }, settings: [{ key: 'limit', required: true }] })
]

/** An editor that shows what it was given and applies a fixed choice. */
const seen: AtriumWidgetSettingsProps[] = []

const Editor = defineComponent({
  props: { settings: { type: Object, required: true }, defaults: { type: Object, required: true }, errors: { type: Object, required: true }, title: { type: String, required: true } },
  emits: ['apply'],
  setup(props, { emit }) {
    seen.push({ ...props } as AtriumWidgetSettingsProps)

    return () => h('button', { 'data-testid': 'editor-choose', 'onClick': () => emit('apply', { ...props.settings, record: 'r-7' }) }, props.title)
  }
})

const body = () => new DOMWrapper(document.body)

describe('a widget\'s own settings editor', () => {
  let wrapper: VueWrapper | null = null

  beforeEach(() => {
    clearAtriumData()
    resetAtrium()
    seen.length = 0
    api.mockReset()
    api.mockImplementation(async path => path === '/widgets' ? { data: catalogue } : { data: {} })
    toast.add.mockReset()
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    document.body.innerHTML = ''
    resetAtrium()
  })

  async function editGrid(save = vi.fn(async (_widgets: AtriumLayoutWidget[]) => {})) {
    wrapper = await mountSuspended(AtriumDashboardGrid, { props: { dashboard, editable: true, save }, attachTo: document.body })

    await wrapper.find('[data-testid="atrium-edit-layout"]').trigger('click')
    await settle()

    return { grid: wrapper, save }
  }

  it('is registered by a module, by the widget\'s component key', () => {
    useTestModule({ key: 'demo', integration: null, widgetSettings: { 'demo.revenue': Editor } })

    expect(useAtrium().widgetSettingsEditors.has('demo.revenue')).toBe(true)
    expect(useAtrium().widgetSettingsEditors.has('demo.goals')).toBe(false)
  })

  it('gives a widget without declared settings a settings button', async () => {
    useAtrium().widgetSettings('demo.revenue', Editor)

    const { grid } = await editGrid()

    // Revenue through its editor, goals through its declared settings.
    expect(grid.findAll('[data-testid="atrium-widget-settings"]')).toHaveLength(2)
  })

  it('opens the editor with the placement\'s own settings, and sends what it applies with the layout', async () => {
    useAtrium().widgetSettings('demo.revenue', Editor)

    const { grid, save } = await editGrid()

    await grid.findAll('[data-testid="atrium-widget-settings"]')[0]!.trigger('click')
    await settle()

    expect(body().find('[data-testid="atrium-widget-settings-editor"]').exists()).toBe(true)
    expect(body().find('[data-testid="widget-settings-form"]').exists()).toBe(false)
    expect(seen[0]?.settings).toEqual(dashboard.widgets![REVENUE]!.settings)
    expect(seen[0]?.defaults).toEqual({})
    expect(seen[0]?.errors).toEqual({})

    await body().find('[data-testid="editor-choose"]').trigger('click')
    await settle()

    expect(body().find('[data-testid="atrium-widget-settings-editor"]').exists()).toBe(false)

    await grid.find('[data-testid="atrium-save-layout"]').trigger('click')
    await settle()

    expect(save.mock.calls[0]![0][REVENUE]!.settings).toMatchObject({ record: 'r-7' })
  })

  it('takes the place of the generic form for a widget with declared settings, and is given its defaults', async () => {
    useAtrium().widgetSettings('demo.goals', Editor)

    const { grid } = await editGrid()

    await grid.find('[data-testid="atrium-widget-settings"]').trigger('click')
    await settle()

    expect(body().find('[data-testid="atrium-widget-settings-editor"]').exists()).toBe(true)
    expect(body().find('[data-testid="widget-settings-form"]').exists()).toBe(false)
    expect(seen[0]?.defaults).toEqual({ limit: 5 })
  })

  it('opens as the widget is added, and stores its choice on the new placement', async () => {
    useAtrium().widgetSettings('demo.revenue', Editor)

    const { grid, save } = await editGrid()

    grid.findComponent(AtriumWidgetPicker).vm.$emit('pick', catalogue[0])
    await settle()

    expect(body().find('[data-testid="atrium-widget-settings-editor"]').exists()).toBe(true)
    expect(seen[0]?.settings).toEqual({})

    await body().find('[data-testid="editor-choose"]').trigger('click')
    await grid.find('[data-testid="atrium-save-layout"]').trigger('click')
    await settle()

    const sent = save.mock.calls[0]![0]

    expect(sent.at(-1)).toMatchObject({ widget_key: 'demo.revenue', settings: { record: 'r-7' } })
    expect(sent.at(-1)).not.toHaveProperty('uuid')
  })

  it('opens nothing when a widget without an editor is added', async () => {
    const { grid } = await editGrid()

    grid.findComponent(AtriumWidgetPicker).vm.$emit('pick', catalogue[0])
    await settle()

    expect(body().find('[data-testid="atrium-widget-settings-editor"]').exists()).toBe(false)
  })
})
