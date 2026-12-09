import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import type { AtriumAbilities, AtriumDashboard, AtriumDashboardResponse, AtriumDashboardShare } from '../src/types/atrium'
import fixture from './fixtures/dashboard.json'
import { AtriumDashboardPage } from '../src/index'
import { chooseOption, clearAtriumData, fieldValue, httpError, mockAtriumApi, mockNavigateTo, mountSuspended, setField, settle } from '../src/testing/index'

/*
 * The dashboard switcher's share and clone entries (AC 26, D-016): the owner
 * shares from the switcher, in a dialog that lists, adds, edits and removes
 * shares, each with a required typed label (D-003); anyone who sees the
 * dashboard can clone it.
 */

type Call = [path: string, options?: { method?: string, body?: unknown }]

const { api, toast, navigate } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { method?: string, body?: unknown }) => Promise<unknown>>(),
  toast: { add: vi.fn() },
  navigate: vi.fn()
}))

mockAtriumApi(api)
mockNavigateTo(navigate)
vi.mock('@nuxt/ui/composables/useToast.js', () => ({ useToast: () => toast }))

const UUID = fixture.data.uuid
const COPY = '019ab000-0000-7000-8000-0000000000c0'

const OWNER: AtriumAbilities = { update: true, delete: true, share: true, clone: true }
const VIEWER: AtriumAbilities = { update: false, delete: false, share: false, clone: true }

const ADA: AtriumDashboardShare = { uuid: 'share-1', audience_type: 'user', audience_id: '7', label: 'Ada Lovelace', permission: 'view' }

let current: AtriumDashboardResponse
let shares: AtriumDashboardShare[]
let failStore: unknown = null

function respond(overrides: Partial<AtriumDashboard>, abilities: AtriumAbilities): AtriumDashboardResponse {
  return { data: { ...(structuredClone(fixture.data) as AtriumDashboard), ...overrides }, meta: { abilities } }
}

function serve(): void {
  api.mockImplementation(async (path, options) => {
    const method = options?.method ?? 'GET'
    const body = options?.body as Record<string, unknown> | undefined

    if (path === `/dashboards/${UUID}` && method === 'GET') return current
    if (path === '/dashboards' && method === 'GET') return { data: [current.data] }
    if (path === `/dashboards/${UUID}/shares` && method === 'GET') return { data: shares }

    if (path === `/dashboards/${UUID}/shares` && method === 'POST') {
      if (failStore) throw failStore

      return { data: { uuid: 'share-2', ...body } }
    }

    if (path === `/dashboards/${UUID}/shares/share-1` && method === 'PATCH') return { data: { ...ADA, ...body } }
    if (path === `/dashboards/${UUID}/shares/share-1` && method === 'DELETE') return undefined

    if (path === `/dashboards/${UUID}/clone` && method === 'POST') {
      return { data: { ...current.data, uuid: COPY, name: 'Overview (copy)', is_default: false, is_global: false, owned: true, permission: 'owner', version: 1 } }
    }

    return { data: {} }
  })
}

const calls = (method: string, path: string) =>
  (api.mock.calls as Call[]).filter(([p, options]) => p === path && (options?.method ?? 'GET') === method)

/** Nuxt UI portals the menu and the dialog to the body. */
const body = () => new DOMWrapper(document.body)

describe('the dashboard switcher\'s share and clone', () => {
  let wrapper: VueWrapper | null = null

  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    toast.add.mockReset()
    navigate.mockReset()
    current = respond({}, OWNER)
    shares = [ADA]
    failStore = null
    serve()
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    document.body.innerHTML = ''
  })

  async function mountPage(): Promise<VueWrapper> {
    wrapper = await mountSuspended(AtriumDashboardPage, { props: { uuid: UUID }, attachTo: document.body })
    await settle()

    return wrapper
  }

  async function openSwitcher(page: VueWrapper): Promise<void> {
    await page.find('[data-testid="atrium-switcher"]').trigger('click')
    await settle()
  }

  async function openShareDialog(): Promise<VueWrapper> {
    const page = await mountPage()

    await openSwitcher(page)
    await body().find('[data-testid="dashboard-share"]').trigger('click')
    await settle()

    return page
  }

  async function click(testid: string, index = 0): Promise<void> {
    await body().findAll(`[data-testid="${testid}"]`)[index]!.trigger('click')
    await settle()
  }

  it('offers the owner share and clone', async () => {
    await openSwitcher(await mountPage())

    expect(body().find('[data-testid="dashboard-share"]').exists()).toBe(true)
    expect(body().find('[data-testid="dashboard-clone"]').exists()).toBe(true)
  })

  it('offers a non-owner clone but not share', async () => {
    current = respond({ owned: false, permission: 'view' }, VIEWER)

    await openSwitcher(await mountPage())

    expect(body().find('[data-testid="dashboard-share"]').exists()).toBe(false)
    expect(body().find('[data-testid="dashboard-clone"]').exists()).toBe(true)
  })

  it('offers no share on a global dashboard, which everyone already sees', async () => {
    current = respond({ is_global: true, owned: false, permission: 'edit' }, OWNER)

    await openSwitcher(await mountPage())

    expect(body().find('[data-testid="dashboard-share"]').exists()).toBe(false)
  })

  it('lists the shares in the share dialog, each with edit and remove', async () => {
    await openShareDialog()

    const dialog = body().find('[data-testid="share-dialog"]')

    expect(dialog.exists()).toBe(true)
    expect(dialog.text()).toContain('Ada Lovelace')
    expect(dialog.text()).toContain('Can view')
    expect(dialog.findAll('[data-testid="share-edit"]')).toHaveLength(1)
    expect(dialog.findAll('[data-testid="share-remove"]')).toHaveLength(1)
    expect(dialog.find('[data-testid="share-add"]').exists()).toBe(true)
  })

  it('adds a share with its audience, typed label and permission', async () => {
    const page = await openShareDialog()

    await setField(page, 'share-audience-id', '9')
    await setField(page, 'share-label', 'Grace Hopper')
    await chooseOption(page, 'share-permission', 'edit')
    await click('share-add')

    expect(calls('POST', `/dashboards/${UUID}/shares`)).toEqual([
      [`/dashboards/${UUID}/shares`, { method: 'POST', body: { audience_type: 'user', audience_id: '9', label: 'Grace Hopper', permission: 'edit' } }]
    ])
    expect(body().find('[data-testid="share-dialog"]').text()).toContain('Grace Hopper')
    expect(body().findAll('[data-testid="share-edit"]')).toHaveLength(2)
  })

  it('requires a label before adding a share', async () => {
    const page = await openShareDialog()

    await setField(page, 'share-audience-id', '9')
    await click('share-add')

    expect(calls('POST', `/dashboards/${UUID}/shares`)).toEqual([])
    expect(body().find('[data-testid="share-dialog"]').text()).toContain('Give this share a label.')
  })

  it('shows the server\'s field errors beside their fields', async () => {
    failStore = Object.assign(httpError(422), {
      data: { message: 'The given data was invalid.', errors: { audience_id: ['No user has this id.'] } }
    })

    const page = await openShareDialog()

    await setField(page, 'share-audience-id', '404')
    await setField(page, 'share-label', 'Nobody')
    await click('share-add')

    expect(body().find('[data-testid="share-dialog"]').text()).toContain('No user has this id.')
    expect(toast.add).not.toHaveBeenCalledWith(expect.objectContaining({ title: 'Share saved' }))
  })

  it('edits a share\'s label and permission', async () => {
    const page = await openShareDialog()

    await click('share-edit')

    expect(fieldValue(page, 'share-label')).toBe('Ada Lovelace')

    await setField(page, 'share-label', 'Ada L.')
    await chooseOption(page, 'share-permission', 'edit')
    await click('share-save')

    expect(calls('PATCH', `/dashboards/${UUID}/shares/share-1`)).toEqual([
      [`/dashboards/${UUID}/shares/share-1`, { method: 'PATCH', body: { label: 'Ada L.', permission: 'edit' } }]
    ])

    const dialog = body().find('[data-testid="share-dialog"]')

    expect(dialog.text()).toContain('Ada L.')
    expect(dialog.text()).toContain('Can edit')
    expect(dialog.find('[data-testid="share-add"]').exists()).toBe(true)
  })

  it('removes a share', async () => {
    await openShareDialog()

    await click('share-remove')

    expect(calls('DELETE', `/dashboards/${UUID}/shares/share-1`)).toHaveLength(1)
    expect(body().find('[data-testid="share-dialog"]').text()).not.toContain('Ada Lovelace')
    expect(body().findAll('[data-testid="share-remove"]')).toHaveLength(0)
  })

  it('clones the dashboard from the switcher and opens the copy', async () => {
    current = respond({ owned: false, permission: 'view' }, VIEWER)

    await openSwitcher(await mountPage())
    await click('dashboard-clone')

    expect(calls('POST', `/dashboards/${UUID}/clone`)).toEqual([[`/dashboards/${UUID}/clone`, { method: 'POST', body: {} }]])
    expect(navigate).toHaveBeenCalledWith(`/d/${COPY}`)
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ title: 'Dashboard cloned' }))
  })
})
