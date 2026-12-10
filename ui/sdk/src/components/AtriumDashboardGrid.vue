<script setup lang="ts">
import AtriumWidget from './AtriumWidget.vue'
import AtriumWidgetPicker from './AtriumWidgetPicker.vue'
import AtriumWidgetSettingsForm from './AtriumWidgetSettingsForm.vue'
import UButton from '@nuxt/ui/components/Button.vue'
import UCard from '@nuxt/ui/components/Card.vue'
import UEmpty from '@nuxt/ui/components/Empty.vue'
import UIcon from '@nuxt/ui/runtime/vue/components/Icon.vue'
import UModal from '@nuxt/ui/components/Modal.vue'
import USelect from '@nuxt/ui/components/Select.vue'
import { ref, useTemplateRef, computed, nextTick, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables/useToast.js'
import { useAtriumApi } from '../composables/useAtriumApi'
import { useAsyncData } from '../runtime/asyncData'
import { useAtrium } from '../registry'
import { atriumOrdered, atriumWidth, atriumHeight, atriumLayout } from '../utils/atriumLayout'
import { atriumFieldErrors } from './atriumFieldErrors'

import type Sortable from 'sortablejs'
import type { AtriumDashboard, AtriumGrid, AtriumLayoutWidget, AtriumWidgetDefinition } from '../types/atrium'

/**
 * A dashboard's widgets on a 12-column grid. In edit mode widgets reorder by
 * drag, resize by width and height, and are added or removed; Save hands the
 * full layout payload (atriumLayout: kept placements by uuid, new ones
 * without) to `save`, which the dashboard page wires to useAtriumDashboard.
 * Orphaned placements stay on the dashboard but are never sent: the server
 * keeps them whatever the payload says.
 *
 * A widget whose module registered a settings editor for it
 * (`useAtrium().widgetSettings()`) gets that editor instead, in a modal,
 * and it opens as the widget is added.
 *
 * A widget with settings (its catalogue entry lists some, or has defaults)
 * gets a settings button in edit mode, which opens its settings form
 * (AC 26). A placement's settings go out without the values that equal the
 * widget's defaults, which the server merges in on read only (D-004), so a
 * later change to a default still reaches it. A 422 keyed
 * `widgets.{i}.settings.{key}` opens the form of placement `i`, its errors
 * beside the fields.
 */
const props = defineProps<{
  dashboard: AtriumDashboard
  editable: boolean
  save: (widgets: AtriumLayoutWidget[]) => Promise<void>
}>()

interface DraftPlacement {
  id: string
  uuid: string | null
  key: string
  component: string | null
  title: string | null
  grid: AtriumGrid
  settings: Record<string, unknown>
}

const { t } = useI18n()
const toast = useToast()
const api = useAtriumApi()

const editing = ref(false)
const picking = ref(false)
const saving = ref(false)
const draft = ref<DraftPlacement[]>([])
const grid = useTemplateRef<HTMLElement>('grid')
let sortable: Sortable | null = null
let added = 0

/** The widget catalogue, shared with the picker under the same key, loaded once editing starts. */
const catalogue = useAsyncData(
  'atrium-widgets',
  async () => (await api<{ data: AtriumWidgetDefinition[] }>('/widgets')).data,
  { server: false, immediate: false }
)

const definitions = computed(() => new Map((Array.isArray(catalogue.data.value) ? catalogue.data.value : []).map(w => [w.key, w])))

/** The open settings form's placement (its draft id), and the server's errors by draft id, then setting key. */
const configuring = ref<string | null>(null)
const settingsErrors = ref<Record<string, Record<string, string[]>>>({})

const placed = computed(() => atriumOrdered(props.dashboard.widgets ?? []))
const byUuid = computed(() => new Map(placed.value.map(p => [p.uuid, p])))

const cells = computed<DraftPlacement[]>(() => editing.value
  ? draft.value
  : placed.value.map(p => ({ id: p.uuid, uuid: p.uuid, key: p.key, component: p.component, title: p.title, grid: p.grid, settings: p.settings })))

function span(grid: AtriumGrid) {
  const width = atriumWidth(grid)
  const height = atriumHeight(grid)

  return { gridColumn: `span ${width} / span ${width}`, gridRow: `span ${height} / span ${height}` }
}

async function edit() {
  // A deep copy that works on reactive proxies, which structuredClone refuses.
  draft.value = JSON.parse(JSON.stringify(cells.value)) as DraftPlacement[]
  settingsErrors.value = {}
  editing.value = true

  if (catalogue.status.value === 'idle') {
    void catalogue.execute()
  }

  await nextTick()

  if (!grid.value || !editing.value) {
    return
  }

  sortable = await draggable(grid.value)
}

/** Drag to reorder; the width, height and remove controls work without it. */
async function draggable(element: HTMLElement): Promise<Sortable | null> {
  try {
    const { default: factory } = await import('sortablejs')

    return editing.value ? createSortable(factory, element) : null
  } catch {
    return null
  }
}

function createSortable(factory: typeof Sortable, element: HTMLElement): Sortable {
  return factory.create(element, {
    handle: '[data-drag]',
    animation: 150,
    onEnd: ({ item, from, oldIndex, newIndex }) => {
      if (oldIndex === undefined || newIndex === undefined || oldIndex === newIndex) {
        return
      }

      // Put the node back where Vue rendered it, and let Vue move it.
      from.removeChild(item)
      from.insertBefore(item, from.children[oldIndex] ?? null)

      const [moved] = draft.value.splice(oldIndex, 1)
      draft.value.splice(newIndex, 0, moved!)
    }
  })
}

function stop() {
  sortable?.destroy()
  sortable = null
  editing.value = false
  configuring.value = null
  settingsErrors.value = {}
}

/** The catalogue entry of a placement's widget, when it has settings to show. */
const atrium = useAtrium()

/** The widget's own settings editor, when its module registered one. */
function editorOf(cell: DraftPlacement) {
  return cell.component === null ? undefined : atrium.widgetSettingsEditors.get(cell.component)
}

function settingsOf(cell: DraftPlacement): AtriumWidgetDefinition | null {
  const definition = cell.component === null ? undefined : definitions.value.get(cell.key)

  return definition && (definition.settings.length > 0 || Object.keys(definition.defaults).length > 0) ? definition : null
}

const configured = computed(() => draft.value.find(cell => cell.id === configuring.value) ?? null)
const configuredDefinition = computed(() => configured.value ? settingsOf(configured.value) : null)
const configuredEditor = computed(() => configured.value ? editorOf(configured.value) : undefined)

const configuringOpen = computed({
  get: () => configured.value !== null,
  set: (open: boolean) => {
    if (!open) {
      configuring.value = null
    }
  }
})

function configure(cell: DraftPlacement) {
  configuring.value = cell.id
}

function applySettings(settings: Record<string, unknown>) {
  const cell = configured.value

  if (cell) {
    cell.settings = settings
    delete settingsErrors.value[cell.id]
  }
}

/** A widget's own editor applies and is done: there is no form left to read. */
function applyFromEditor(settings: Record<string, unknown>) {
  applySettings(settings)

  configuring.value = null
}

/** The settings to send: the placement's own, less any value that equals the widget's default (D-004). */
function stored(cell: DraftPlacement): Record<string, unknown> {
  const defaults = definitions.value.get(cell.key)?.defaults ?? {}

  return Object.fromEntries(Object.entries(cell.settings).filter(([key, value]) =>
    !(key in defaults) || JSON.stringify(value) !== JSON.stringify(defaults[key])))
}

/** Routes a 422's `widgets.{i}.settings.{key}` errors to the placements sent at `i`; true when there were any. */
function routeSettingsErrors(error: unknown, sent: DraftPlacement[]): boolean {
  const routed: Record<string, Record<string, string[]>> = {}

  for (const [field, messages] of Object.entries(atriumFieldErrors(error))) {
    const match = /^widgets\.(\d+)\.settings\.(.+)$/.exec(field)
    const cell = match ? sent[Number(match[1])] : undefined

    if (match && cell) {
      routed[cell.id] = { ...routed[cell.id], [match[2]!]: messages }
    }
  }

  const first = sent.find(cell => routed[cell.id])

  if (!first) {
    return false
  }

  settingsErrors.value = routed
  configuring.value = first.id

  return true
}

function add(widget: AtriumWidgetDefinition) {
  const id = `new-${++added}`

  draft.value.push({
    id,
    uuid: null,
    key: widget.key,
    component: widget.component,
    title: widget.label,
    grid: { row: null, column: null, width: widget.default_size.width, height: widget.default_size.height },
    settings: {}
  })

  // A widget with an editor of its own usually shows nothing until it is
  // told what to show, so the editor opens as the widget is added.
  if (widget.component !== null && atrium.widgetSettingsEditors.has(widget.component)) {
    configuring.value = id
  }
}

function remove(index: number) {
  draft.value.splice(index, 1)
}

async function submit() {
  saving.value = true

  try {
    if (catalogue.status.value !== 'success') {
      // The defaults are needed to leave them out of the settings sent.
      await catalogue.execute()
    }

    const sent = draft.value.filter(p => p.component !== null)

    try {
      await props.save(atriumLayout(sent.map(cell => ({ ...cell, settings: stored(cell) }))))
      stop()
    } catch (error) {
      const title = routeSettingsErrors(error, sent) ? t('atrium.settings_form.invalid') : t('atrium.dashboard.save_failed')

      toast.add({ title, color: 'error' })
    }
  } finally {
    saving.value = false
  }
}

function pick() {
  picking.value = true
}

function startPicking() {
  void edit()
  pick()
}

const widths = [3, 4, 6, 8, 12].map(n => ({ label: `${n}/12`, value: n }))
const heights = computed(() => [1, 2, 3, 4].map(n => ({ label: t('atrium.dashboard.rows', { count: n }, n), value: n })))

onBeforeUnmount(() => sortable?.destroy())
</script>

<template>
  <div>
    <div v-if="editable" class="mb-4 flex justify-end gap-2">
      <template v-if="editing">
        <UButton icon="i-lucide-plus" variant="outline" data-testid="atrium-add-widget" @click="pick">
          {{ t('atrium.dashboard.add') }}
        </UButton>
        <UButton variant="ghost" data-testid="atrium-cancel-layout" @click="stop">
          {{ t('atrium.dashboard.cancel') }}
        </UButton>
        <UButton icon="i-lucide-check" :loading="saving" data-testid="atrium-save-layout" @click="submit">
          {{ t('atrium.dashboard.save') }}
        </UButton>
      </template>
      <UButton v-else icon="i-lucide-layout-grid" variant="outline" data-testid="atrium-edit-layout" @click="edit">
        {{ t('atrium.dashboard.edit') }}
      </UButton>
    </div>

    <UEmpty
      v-if="!cells.length"
      icon="i-lucide-layout-grid"
      :title="t('atrium.dashboard.empty')"
      data-testid="atrium-grid-empty"
    >
      <template v-if="editable && !editing" #actions>
        <UButton variant="soft" @click="startPicking">
          {{ t('atrium.dashboard.add_first') }}
        </UButton>
      </template>
    </UEmpty>

    <!-- On a phone every widget takes the full row (beating its inline span). -->
    <div ref="grid" class="grid auto-rows-[8rem] grid-cols-12 gap-3 max-sm:*:col-span-full!" data-testid="atrium-grid">
      <div v-for="(cell, index) in cells" :key="cell.id" :style="span(cell.grid)" class="relative min-w-0">
        <div v-if="editing" class="absolute inset-x-2 top-2 z-10 flex items-center gap-1 rounded-(--ui-radius) bg-default/90 p-1 shadow ring ring-default backdrop-blur">
          <UIcon name="i-lucide-grip-vertical" class="size-4 cursor-grab text-muted" data-drag />
          <span class="truncate text-xs font-medium">{{ cell.title ?? cell.key }}</span>
          <span class="flex-1" />
          <template v-if="cell.component !== null">
            <USelect
              :model-value="atriumWidth(cell.grid)"
              :items="widths"
              size="xs"
              class="w-20"
              @update:model-value="cell.grid.width = Number($event)"
            />
            <USelect
              :model-value="atriumHeight(cell.grid)"
              :items="heights"
              size="xs"
              class="w-24"
              @update:model-value="cell.grid.height = Number($event)"
            />
            <UButton
              v-if="editorOf(cell) || settingsOf(cell)"
              icon="i-lucide-settings-2"
              size="xs"
              :color="settingsErrors[cell.id] ? 'error' : 'neutral'"
              variant="ghost"
              :aria-label="t('atrium.dashboard.widget_settings')"
              data-testid="atrium-widget-settings"
              @click="configure(cell)"
            />
            <UButton
              icon="i-lucide-x"
              size="xs"
              color="error"
              variant="ghost"
              :aria-label="t('atrium.dashboard.remove_widget')"
              data-testid="atrium-remove-widget"
              @click="remove(index)"
            />
          </template>
        </div>
        <AtriumWidget v-if="cell.uuid && byUuid.get(cell.uuid)" :dashboard-uuid="dashboard.uuid" :placement="byUuid.get(cell.uuid)!" />
        <UCard v-else class="h-full">
          <p class="text-sm text-muted">{{ t('atrium.dashboard.pending_widget', { title: cell.title ?? cell.key }) }}</p>
        </UCard>
      </div>
    </div>

    <AtriumWidgetPicker v-model:open="picking" @pick="add" />

    <UModal
      v-if="configured && configuredEditor"
      v-model:open="configuringOpen"
      :title="configured.title ?? configured.key"
      :description="t('atrium.dashboard.widget_settings')"
    >
      <template #body>
        <div data-testid="atrium-widget-settings-editor">
          <component
            :is="configuredEditor"
            :key="configured.id"
            :settings="configured.settings"
            :defaults="definitions.get(configured.key)?.defaults ?? {}"
            :errors="settingsErrors[configured.id] ?? {}"
            :title="configured.title ?? configured.key"
            @apply="applyFromEditor"
          />
        </div>
      </template>
    </UModal>

    <AtriumWidgetSettingsForm
      v-else-if="configured && configuredDefinition"
      :key="configured.id"
      v-model:open="configuringOpen"
      :title="configured.title ?? configured.key"
      :definition="configuredDefinition"
      :settings="configured.settings"
      :errors="settingsErrors[configured.id] ?? {}"
      @apply="applySettings"
    />
  </div>
</template>
