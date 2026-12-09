<script setup lang="ts">
import UAlert from '@nuxt/ui/components/Alert.vue'
import UBadge from '@nuxt/ui/components/Badge.vue'
import UButton from '@nuxt/ui/components/Button.vue'
import UFormField from '@nuxt/ui/components/FormField.vue'
import UInput from '@nuxt/ui/components/Input.vue'
import UModal from '@nuxt/ui/components/Modal.vue'
import USelect from '@nuxt/ui/components/Select.vue'
import USkeleton from '@nuxt/ui/components/Skeleton.vue'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables/useToast.js'
import { atriumFieldErrors } from './atriumFieldErrors'

import type { AtriumDashboard, AtriumDashboardShare, AtriumSharePermission } from '../types/atrium'

type ShareInput = Pick<AtriumDashboardShare, 'audience_type' | 'audience_id' | 'label' | 'permission'>
type ShareChanges = Pick<AtriumDashboardShare, 'label' | 'permission'>

/**
 * The owner's share dialog, opened from the dashboard switcher (AC 26,
 * D-016; internal to the SDK, not exported). It lists the dashboard's
 * shares, each with edit and remove, and a form that adds one: an audience
 * (its alias, `user` by default, and its key), a required typed `label`
 * (D-003) and a permission. Editing a share changes its label and permission
 * only. The calls are useAtriumDashboard's, handed in by the page; a 422
 * shows beside its field.
 */
const props = defineProps<{
  dashboard: AtriumDashboard
  load: () => Promise<AtriumDashboardShare[]>
  store: (input: ShareInput) => Promise<AtriumDashboardShare>
  update: (uuid: string, changes: ShareChanges) => Promise<AtriumDashboardShare>
  remove: (uuid: string) => Promise<void>
}>()

const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const toast = useToast()

const shares = ref<AtriumDashboardShare[]>([])
const loading = ref(false)
const loadFailed = ref(false)
const submitting = ref(false)
const editing = ref<string | null>(null)
const errors = ref<Record<string, string>>({})

const blank = (): ShareInput => ({ audience_type: 'user', audience_id: '', label: '', permission: 'view' })
const form = reactive<ShareInput>(blank())

const permissionLabels = computed<Record<AtriumSharePermission, string>>(() => ({
  view: t('atrium.share.permissions.view'),
  edit: t('atrium.share.permissions.edit')
}))

const permissions = computed(() => (['view', 'edit'] as const).map(value => ({ value, label: permissionLabels.value[value] })))

watch(open, (opened) => {
  if (opened) {
    reset()
    void refresh()
  }
}, { immediate: true })

async function refresh(): Promise<void> {
  loading.value = true

  try {
    shares.value = await props.load()
    loadFailed.value = false
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

function reset(): void {
  editing.value = null
  errors.value = {}
  Object.assign(form, blank())
}

function edit(share: AtriumDashboardShare): void {
  editing.value = share.uuid
  errors.value = {}
  Object.assign(form, { audience_type: share.audience_type, audience_id: share.audience_id, label: share.label, permission: share.permission })
}

/** Puts `saved` in the list, in place of the share with its uuid. */
function keep(saved: AtriumDashboardShare): void {
  const index = shares.value.findIndex(share => share.uuid === saved.uuid)

  shares.value = index === -1
    ? [...shares.value, saved]
    : shares.value.map(share => share.uuid === saved.uuid ? saved : share)
}

async function submit(): Promise<void> {
  errors.value = {}

  if (form.label.trim() === '') {
    errors.value = { label: t('atrium.share.label_required') }
    return
  }

  submitting.value = true

  try {
    keep(editing.value
      ? await props.update(editing.value, { label: form.label, permission: form.permission })
      : await props.store({ ...form }))
    toast.add({ title: t('atrium.share.saved'), color: 'success' })
    reset()
  } catch (error) {
    const fields = atriumFieldErrors(error)

    if (Object.keys(fields).length === 0) {
      toast.add({ title: t('atrium.share.failed'), color: 'error' })
    }

    errors.value = Object.fromEntries(Object.entries(fields).map(([field, messages]) => [field, messages[0]!]))
  } finally {
    submitting.value = false
  }
}

async function unshare(share: AtriumDashboardShare): Promise<void> {
  try {
    await props.remove(share.uuid)
    shares.value = shares.value.filter(candidate => candidate.uuid !== share.uuid)
    toast.add({ title: t('atrium.share.removed'), color: 'success' })

    if (editing.value === share.uuid) {
      reset()
    }
  } catch {
    toast.add({ title: t('atrium.share.failed'), color: 'error' })
  }
}
</script>

<template>
  <UModal v-model:open="open" :title="t('atrium.share.title', { name: dashboard.name })" :description="t('atrium.share.description')">
    <template #body>
      <div class="space-y-4" data-testid="share-dialog">
        <USkeleton v-if="loading && !shares.length" class="h-10" />
        <UAlert v-else-if="loadFailed" color="error" variant="subtle" :title="t('atrium.share.load_failed')" />
        <p v-else-if="!shares.length" class="text-sm text-muted">
          {{ t('atrium.share.empty') }}
        </p>
        <ul v-else class="divide-y divide-default">
          <li v-for="share in shares" :key="share.uuid" class="flex items-center gap-2 py-2">
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium">{{ share.label }}</p>
              <p class="truncate font-mono text-xs text-muted">{{ share.audience_type }}:{{ share.audience_id }}</p>
            </div>
            <UBadge :label="permissionLabels[share.permission]" color="neutral" variant="outline" />
            <UButton
              icon="i-lucide-pencil"
              size="xs"
              color="neutral"
              variant="ghost"
              :aria-label="t('atrium.share.edit')"
              data-testid="share-edit"
              @click="edit(share)"
            />
            <UButton
              icon="i-lucide-trash"
              size="xs"
              color="error"
              variant="ghost"
              :aria-label="t('atrium.share.remove')"
              data-testid="share-remove"
              @click="unshare(share)"
            />
          </li>
        </ul>

        <form class="space-y-3" novalidate @submit.prevent="submit">
          <UAlert v-if="errors.dashboard" color="error" variant="subtle" :title="errors.dashboard" />
          <div class="grid grid-cols-2 gap-3">
            <UFormField :label="t('atrium.share.audience_type')" :error="errors.audience_type" name="audience_type">
              <UInput v-model="form.audience_type" :disabled="editing !== null" class="w-full" data-testid="share-audience-type" />
            </UFormField>
            <UFormField :label="t('atrium.share.audience_id')" :error="errors.audience_id" name="audience_id">
              <UInput v-model="form.audience_id" :disabled="editing !== null" class="w-full" data-testid="share-audience-id" />
            </UFormField>
          </div>
          <UFormField :label="t('atrium.share.label')" :description="t('atrium.share.label_hint')" :error="errors.label" name="label" required>
            <UInput v-model="form.label" required class="w-full" data-testid="share-label" />
          </UFormField>
          <UFormField :label="t('atrium.share.permission')" :error="errors.permission" name="permission">
            <USelect v-model="form.permission" :items="permissions" class="w-full" data-testid="share-permission" />
          </UFormField>
          <div class="flex justify-end gap-2">
            <template v-if="editing">
              <UButton variant="ghost" color="neutral" data-testid="share-cancel" @click="reset">
                {{ t('atrium.share.cancel') }}
              </UButton>
              <UButton type="submit" icon="i-lucide-check" :loading="submitting" data-testid="share-save">
                {{ t('atrium.share.save') }}
              </UButton>
            </template>
            <UButton v-else type="submit" icon="i-lucide-plus" :loading="submitting" data-testid="share-add">
              {{ t('atrium.share.add') }}
            </UButton>
          </div>
        </form>
      </div>
    </template>
  </UModal>
</template>
