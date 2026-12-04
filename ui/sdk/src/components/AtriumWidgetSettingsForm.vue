<script setup lang="ts">
import UAlert from '@nuxt/ui/components/Alert.vue'
import UButton from '@nuxt/ui/components/Button.vue'
import UFormField from '@nuxt/ui/components/FormField.vue'
import UInput from '@nuxt/ui/components/Input.vue'
import UInputNumber from '@nuxt/ui/components/InputNumber.vue'
import UModal from '@nuxt/ui/components/Modal.vue'
import USwitch from '@nuxt/ui/components/Switch.vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { AtriumWidgetDefinition } from '../types/atrium'

/**
 * One placement's settings, in edit mode (AC 26, D-016; internal to the
 * SDK, not exported): a field per setting the widget validates or has a
 * default for, filled with the placement's value or else the default. A
 * number default gives a number field, a boolean one a switch, anything else
 * text; a cleared text field drops the value, so the default applies again.
 * Apply hands the settings back to the grid, which sends them with the
 * layout. `errors` are the server's, by setting key, from a 422 keyed
 * `widgets.{i}.settings.{key}`.
 */
const props = defineProps<{
  title: string
  definition: AtriumWidgetDefinition
  settings: Record<string, unknown>
  errors: Record<string, string[]>
}>()

const emit = defineEmits<{ apply: [settings: Record<string, unknown>] }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

type Kind = 'number' | 'boolean' | 'text'

interface Field {
  key: string
  required: boolean
  kind: Kind
}

const fields = computed<Field[]>(() => {
  const required = new Map(props.definition.settings.map(setting => [setting.key, setting.required]))
  const keys = [...new Set([...required.keys(), ...Object.keys(props.definition.defaults)])]

  return keys.map(key => ({ key, required: required.get(key) ?? false, kind: kindOf(props.definition.defaults[key] ?? props.settings[key]) }))
})

/** Errors for no field of the form, such as a nested rule's. */
const stray = computed(() => Object.entries(props.errors)
  .filter(([key]) => !fields.value.some(field => field.key === key))
  .map(([, messages]) => messages[0]))

const draft = ref<Record<string, unknown>>({})

watch(open, (opened) => {
  if (opened) {
    draft.value = Object.fromEntries(fields.value.map(field => [field.key, initial(field)]))
  }
}, { immediate: true })

function kindOf(value: unknown): Kind {
  return typeof value === 'number' ? 'number' : typeof value === 'boolean' ? 'boolean' : 'text'
}

function initial(field: Field): unknown {
  const value = props.settings[field.key] ?? props.definition.defaults[field.key]

  if (field.kind !== 'text') {
    return value
  }

  return value === undefined || value === null ? '' : typeof value === 'object' ? JSON.stringify(value) : String(value)
}

/** A text field's value as stored: JSON when it was a structure, else the string. */
function parsed(text: string, was: unknown): unknown {
  if (typeof was === 'object' && was !== null) {
    try {
      return JSON.parse(text)
    } catch {
      return text
    }
  }

  return text
}

function apply(): void {
  const settings: Record<string, unknown> = { ...props.settings }

  for (const field of fields.value) {
    const value = draft.value[field.key]

    if (value === undefined || value === null || (field.kind === 'text' && value === '')) {
      delete settings[field.key]
    } else {
      settings[field.key] = field.kind === 'text' ? parsed(String(value), props.settings[field.key] ?? props.definition.defaults[field.key]) : value
    }
  }

  emit('apply', settings)
  close()
}

function close(): void {
  open.value = false
}
</script>

<template>
  <UModal v-model:open="open" :title="t('atrium.settings_form.title', { title })" :description="t('atrium.settings_form.description')">
    <template #body>
      <form class="space-y-3" novalidate data-testid="widget-settings-form" @submit.prevent="apply">
        <UAlert
          v-if="Object.keys(errors).length"
          color="error"
          variant="subtle"
          :title="t('atrium.settings_form.invalid')"
          :description="stray.join(' ') || undefined"
        />
        <UFormField
          v-for="field in fields"
          :key="field.key"
          :label="field.key"
          :name="field.key"
          :required="field.required"
          :error="errors[field.key]?.[0]"
        >
          <UInputNumber
            v-if="field.kind === 'number'"
            :model-value="draft[field.key] as number | null"
            class="w-full"
            :data-testid="`widget-setting-${field.key}`"
            @update:model-value="draft[field.key] = $event"
          />
          <USwitch
            v-else-if="field.kind === 'boolean'"
            :model-value="draft[field.key] as boolean"
            :data-testid="`widget-setting-${field.key}`"
            @update:model-value="draft[field.key] = $event"
          />
          <UInput
            v-else
            :model-value="draft[field.key] as string"
            class="w-full"
            :data-testid="`widget-setting-${field.key}`"
            @update:model-value="draft[field.key] = $event"
          />
        </UFormField>
        <div class="flex justify-end gap-2">
          <UButton variant="ghost" color="neutral" data-testid="widget-settings-cancel" @click="close">
            {{ t('atrium.settings_form.cancel') }}
          </UButton>
          <UButton type="submit" icon="i-lucide-check" data-testid="widget-settings-apply">
            {{ t('atrium.settings_form.apply') }}
          </UButton>
        </div>
      </form>
    </template>
  </UModal>
</template>
