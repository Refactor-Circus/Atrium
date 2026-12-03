<script setup lang="ts">
import AtriumDashboardGrid from './AtriumDashboardGrid.vue'
import AtriumShareDialog from './AtriumShareDialog.vue'
import UAlert from '@nuxt/ui/components/Alert.vue'
import UButton from '@nuxt/ui/components/Button.vue'
import UDashboardNavbar from '@nuxt/ui/components/DashboardNavbar.vue'
import UDashboardPanel from '@nuxt/ui/components/DashboardPanel.vue'
import UDropdownMenu from '@nuxt/ui/components/DropdownMenu.vue'
import UInput from '@nuxt/ui/components/Input.vue'
import UModal from '@nuxt/ui/components/Modal.vue'
import USkeleton from '@nuxt/ui/components/Skeleton.vue'
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables/useToast.js'
import { useAtriumDashboard } from '../composables/useAtriumDashboard'
import { useHead } from '@unhead/vue'
import { navigateTo } from '../runtime/context'

import type { DropdownMenuItem } from '@nuxt/ui'

/**
 * The dashboard screen: the switcher, and the dashboard's grid. Without a
 * uuid (D-006) it shows the user's default dashboard, creating their first one when
 * they have none (useAtriumDashboard). The switcher also offers the owner
 * the share dialog (not on a global dashboard, which everyone sees), and
 * anyone who sees the dashboard a clone of it (AC 26).
 */
const props = defineProps<{ uuid?: string }>()

const { t } = useI18n()
const toast = useToast()
const {
  page, list, dashboard, abilities, create, remove, saveLayout,
  shares, share, updateShare, unshare, clone
} = useAtriumDashboard(() => props.uuid)

useHead({ title: () => dashboard.value?.name ?? t('atrium.dashboard.title') })

const naming = ref(false)
const newName = ref('')
const sharing = ref(false)

const shareable = computed(() => dashboard.value !== null && dashboard.value.owned && !dashboard.value.is_global && abilities.value.share)

const actions = computed<DropdownMenuItem[]>(() => [
  ...(shareable.value ? [{ label: t('atrium.dashboard.share'), icon: 'i-lucide-share-2', slot: 'share', onSelect: () => { sharing.value = true } }] : []),
  ...(dashboard.value && abilities.value.clone ? [{ label: t('atrium.dashboard.clone'), icon: 'i-lucide-copy', slot: 'clone', onSelect: () => { void duplicate() } }] : [])
])

const switcher = computed<DropdownMenuItem[][]>(() => [
  (list.data.value ?? []).map(d => ({
    label: d.name,
    to: d.is_default ? '/' : `/d/${encodeURIComponent(d.uuid)}`,
    icon: d.uuid === dashboard.value?.uuid ? 'i-lucide-check' : undefined
  })),
  ...(actions.value.length ? [actions.value] : []),
  [{ label: t('atrium.dashboard.new'), icon: 'i-lucide-plus', onSelect: () => { naming.value = true } }]
])

async function duplicate() {
  let copy

  try {
    copy = await clone()
  } catch {
    toast.add({ title: t('atrium.dashboard.clone_failed'), color: 'error' })
    return
  }

  toast.add({ title: t('atrium.dashboard.cloned'), color: 'success' })
  await navigateTo(`/d/${encodeURIComponent(copy.uuid)}`)
}

async function submitNew() {
  const created = await create(newName.value || t('atrium.dashboard.untitled'))

  naming.value = false
  newName.value = ''
  await navigateTo(`/d/${encodeURIComponent(created.uuid)}`)
}

async function destroy() {
  await remove()
  await navigateTo('/')
}
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="dashboard?.name ?? t('atrium.dashboard.title')">
        <template #right>
          <UDropdownMenu :items="switcher">
            <UButton
              icon="i-lucide-layout-dashboard"
              color="neutral"
              variant="outline"
              trailing-icon="i-lucide-chevron-down"
              data-testid="atrium-switcher"
            >
              {{ t('atrium.dashboard.switcher') }}
            </UButton>
            <template #share-label>
              <span data-testid="dashboard-share">{{ t('atrium.dashboard.share') }}</span>
            </template>
            <template #clone-label>
              <span data-testid="dashboard-clone">{{ t('atrium.dashboard.clone') }}</span>
            </template>
          </UDropdownMenu>
          <UButton
            v-if="dashboard && abilities.delete && uuid"
            icon="i-lucide-trash"
            color="error"
            variant="ghost"
            :aria-label="t('atrium.dashboard.delete')"
            @click="destroy"
          />
        </template>
      </UDashboardNavbar>
    </template>

    <template #body>
      <div v-if="page.status.value === 'pending'" class="grid grid-cols-12 gap-4">
        <USkeleton v-for="n in 4" :key="n" class="col-span-3 h-32" />
      </div>
      <UAlert v-else-if="page.error.value" color="error" :title="t('atrium.dashboard.load_failed')" />
      <AtriumDashboardGrid
        v-else-if="dashboard"
        :key="`${dashboard.uuid}:${dashboard.version}`"
        :dashboard="dashboard"
        :editable="abilities.update"
        :save="saveLayout"
      />

      <UModal v-model:open="naming" :title="t('atrium.dashboard.new')">
        <template #body>
          <form class="flex gap-2" @submit.prevent="submitNew">
            <UInput v-model="newName" :placeholder="t('atrium.dashboard.name')" autofocus class="flex-1" />
            <UButton type="submit">{{ t('atrium.dashboard.create') }}</UButton>
          </form>
        </template>
      </UModal>

      <AtriumShareDialog
        v-if="dashboard && shareable"
        v-model:open="sharing"
        :dashboard="dashboard"
        :load="shares"
        :store="share"
        :update="updateShare"
        :remove="unshare"
      />
    </template>
  </UDashboardPanel>
</template>
