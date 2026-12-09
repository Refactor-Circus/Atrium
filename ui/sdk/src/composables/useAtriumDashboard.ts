import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables/useToast.js'
import { useAsyncData } from '../runtime/asyncData'
import { atriumStatus } from '../utils/atriumStatus'
import { useAtriumApi } from './useAtriumApi'
import type {
  AtriumAbilities,
  AtriumDashboard,
  AtriumDashboardListResponse,
  AtriumDashboardResponse,
  AtriumDashboardShare,
  AtriumDashboardShareListResponse,
  AtriumDashboardShareResponse,
  AtriumLayoutWidget
} from '../types/atrium'

type ShareInput = Pick<AtriumDashboardShare, 'audience_type' | 'audience_id' | 'label' | 'permission'>
type ShareChanges = Partial<Pick<AtriumDashboardShare, 'label' | 'permission'>>

const NO_ABILITIES: AtriumAbilities = { update: false, delete: false, share: false, clone: false }

/**
 * One dashboard by uuid (D-006), or the user's default, and the list for the
 * switcher, with the calls the switcher's share dialog and clone make.
 *
 * Reading never creates a dashboard; a user with none gets their first one
 * here, with an explicit `POST dashboards`. Writes send the `version` the
 * dashboard was loaded at: when someone changed it since (409), the
 * dashboard is reloaded and the user told, instead of overwriting their
 * change.
 */
export function useAtriumDashboard(uuid: MaybeRefOrGetter<string | undefined>) {
  const api = useAtriumApi()
  const toast = useToast()
  const { t } = useI18n()

  const path = (s: string) => `/dashboards/${encodeURIComponent(s)}`

  const page = useAsyncData(
    () => `atrium-dashboard:${toValue(uuid) ?? ''}`,
    async () => {
      const current = toValue(uuid)
      const url = current ? path(current) : '/dashboard'
      const response = await api<AtriumDashboardResponse>(url)

      if (response.data || current) {
        return response
      }

      await api('/dashboards', { method: 'POST', body: { name: t('atrium.dashboard.default_name') } })

      return await api<AtriumDashboardResponse>(url)
    }
  )

  const list = useAsyncData(
    'atrium-dashboards',
    async () => (await api<AtriumDashboardListResponse>('/dashboards')).data
  )

  const dashboard = computed<AtriumDashboard | null>(() => page.data.value?.data ?? null)
  const abilities = computed<AtriumAbilities>(() => page.data.value?.meta?.abilities ?? NO_ABILITIES)

  /** On a 409, reload and tell the user; true when it was one. */
  async function reloadIfStale(error: unknown): Promise<boolean> {
    if (atriumStatus(error) !== 409) {
      return false
    }

    await page.refresh()
    toast.add({ title: t('atrium.dashboard.stale'), color: 'warning', icon: 'i-lucide-refresh-cw' })

    return true
  }

  async function create(name: string): Promise<AtriumDashboard> {
    const created = (await api<{ data: AtriumDashboard }>('/dashboards', { method: 'POST', body: { name } })).data
    await list.refresh()

    return created
  }

  async function rename(name: string): Promise<void> {
    const current = dashboard.value

    if (!current) {
      return
    }

    try {
      page.data.value = await api<AtriumDashboardResponse>(path(current.uuid), { method: 'PUT', body: { name, version: current.version } })
      await list.refresh()
    } catch (error) {
      if (!await reloadIfStale(error)) {
        throw error
      }
    }
  }

  async function remove(): Promise<void> {
    const current = dashboard.value

    if (!current) {
      return
    }

    await api(path(current.uuid), { method: 'DELETE' })
    await list.refresh()
  }

  /**
   * Saves the full layout. Resolves once saved, or once a stale dashboard
   * was reloaded; rejects on any other failure.
   */
  async function saveLayout(widgets: AtriumLayoutWidget[]): Promise<void> {
    const current = dashboard.value

    if (!current) {
      return
    }

    try {
      page.data.value = await api<AtriumDashboardResponse>(`${path(current.uuid)}/layout`, {
        method: 'PUT',
        body: { version: current.version, widgets }
      })
      toast.add({ title: t('atrium.dashboard.saved'), color: 'success' })
    } catch (error) {
      if (!await reloadIfStale(error)) {
        throw error
      }
    }
  }

  /** The loaded dashboard's uuid; share and clone calls need one. */
  function loaded(): string {
    const current = dashboard.value

    if (!current) {
      throw new Error('No dashboard is loaded')
    }

    return current.uuid
  }

  /** The dashboard's shares (`atrium.dashboards.shares.index`); the owner's only. */
  async function shares(): Promise<AtriumDashboardShare[]> {
    return (await api<AtriumDashboardShareListResponse>(`${path(loaded())}/shares`)).data
  }

  /**
   * Shares the dashboard with an audience, under a typed `label` (D-003).
   * Sharing with an audience it is shared with already updates that share
   * (D-014). A 422 is keyed by field.
   */
  async function share(input: ShareInput): Promise<AtriumDashboardShare> {
    return (await api<AtriumDashboardShareResponse>(`${path(loaded())}/shares`, { method: 'POST', body: input })).data
  }

  /** Changes one share's `label` or `permission`, by its uuid. */
  async function updateShare(uuid: string, changes: ShareChanges): Promise<AtriumDashboardShare> {
    return (await api<AtriumDashboardShareResponse>(`${path(loaded())}/shares/${encodeURIComponent(uuid)}`, { method: 'PATCH', body: changes })).data
  }

  /** Removes one share, by its uuid. */
  async function unshare(uuid: string): Promise<void> {
    await api(`${path(loaded())}/shares/${encodeURIComponent(uuid)}`, { method: 'DELETE' })
  }

  /**
   * Copies the dashboard, its placements and their settings, as the user's
   * own; without a `name` the copy is called "{name} (copy)". Resolves with
   * the copy, once the switcher's list holds it.
   */
  async function clone(name?: string): Promise<AtriumDashboard> {
    const copy = (await api<{ data: AtriumDashboard }>(`${path(loaded())}/clone`, { method: 'POST', body: name ? { name } : {} })).data
    await list.refresh()

    return copy
  }

  return { page, list, dashboard, abilities, create, rename, remove, saveLayout, shares, share, updateShare, unshare, clone }
}
