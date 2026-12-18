<script setup lang="ts">
import UButton from '@nuxt/ui/components/Button.vue'
import USlideover from '@nuxt/ui/components/Slideover.vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAtrium } from '../registry'
import { useAtriumShellStore } from '../stores/atriumShell'
import type { AtriumShellAction } from '../types/atrium'

/**
 * The active integrations' global actions (the shell's `actions`), in the top
 * bar: one button for each action whose component a module registered
 * (`shellActions`, `useAtrium().shellAction()`), opening that component in a
 * slide-over titled with the action's label. The component gets `action` and
 * closes the slide-over by emitting `close`. An action with no component
 * registered shows nothing.
 */
const { t } = useI18n()
const atrium = useAtrium()
const store = useAtriumShellStore()

const actions = computed<AtriumShellAction[]>(() => (store.shell?.actions ?? []).filter(action => atrium.shellActions.has(action.component)))
const current = ref<AtriumShellAction | null>(null)
const component = computed(() => current.value ? atrium.shellActions.get(current.value.component) ?? null : null)

const open = computed({
  get: () => current.value !== null,
  set: (value: boolean) => {
    if (!value) {
      current.value = null
    }
  }
})

function start(action: AtriumShellAction) {
  current.value = action
}

function close() {
  current.value = null
}
</script>

<template>
  <div v-if="actions.length" class="flex items-center gap-1" role="group" :aria-label="t('atrium.shell.actions')" data-testid="atrium-shell-actions">
    <UButton
      v-for="action in actions"
      :key="action.key"
      :icon="action.icon ?? undefined"
      :label="action.icon ? undefined : action.label"
      :aria-label="action.label"
      color="neutral"
      variant="ghost"
      size="sm"
      :data-testid="`atrium-shell-action-${action.key}`"
      @click="start(action)"
    />

    <USlideover v-model:open="open" :title="current?.label ?? ''" :data-testid="'atrium-shell-action-panel'">
      <template #body>
        <component :is="component" v-if="component && current" :action="current" @close="close" />
      </template>
    </USlideover>
  </div>
</template>
