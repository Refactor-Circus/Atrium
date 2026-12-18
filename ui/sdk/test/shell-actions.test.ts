import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import AtriumTopbar from '../src/components/AtriumTopbar.vue'
import { resetAtrium, useAtrium } from '../src/index'
import type { AtriumShellAction } from '../src/types/atrium'
import { expectAccessible, inApp, mockAtriumApi, mountSuspended, shell, useShell, useTestModule } from '../src/testing/index'
import integrationsShell from './fixtures/shell-integrations.json'

/*
 * The integrations' global actions (the shell's `actions`): a top-bar button
 * for each action whose component a module registered, opening it in a
 * slide-over it closes by emitting `close`.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: unknown) => Promise<unknown>>()
}))

mockAtriumApi(api)

const send: AtriumShellAction = { key: 'heckler.send', integration: 'heckler', label: 'Send feedback', icon: 'i-lucide-message-square-plus', component: 'heckler.send' }
const invite: AtriumShellAction = { key: 'roster.invite', integration: 'roster', label: 'Invite someone', icon: null, component: 'roster.invite-dialog' }

const SendFeedback = defineComponent({
  props: { action: { type: Object, required: true } },
  emits: ['close'],
  setup: (props, { emit }) => () => h('div', { 'data-testid': 'send-feedback' }, [
    h('span', (props.action as AtriumShellAction).key),
    h('button', { 'data-testid': 'send-feedback-done', onClick: () => emit('close') }, 'Done')
  ])
})

async function flush(): Promise<void> {
  for (let i = 0; i < 3; i++) {
    await flushPromises()
    await new Promise(resolve => setTimeout(resolve, 0))
  }
}

describe('the shell actions in the top bar', () => {
  let wrapper: VueWrapper | null = null

  beforeEach(() => {
    resetAtrium()
    api.mockReset()
    api.mockResolvedValue({ data: [] })
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    document.body.innerHTML = ''
  })

  async function mountTopbar(actions: AtriumShellAction[]): Promise<VueWrapper> {
    await useShell(shell({ actions }))
    wrapper = await mountSuspended(inApp(AtriumTopbar), { attachTo: document.body })
    await flush()

    return wrapper
  }

  it('shows a button for each listed action whose component is registered, and none for the rest', async () => {
    useAtrium().shellAction('heckler.send', SendFeedback)

    const topbar = await mountTopbar([send, invite])

    expect(topbar.find('[data-testid="atrium-shell-action-heckler.send"]').exists()).toBe(true)
    expect(topbar.find('[data-testid="atrium-shell-action-heckler.send"]').attributes('aria-label')).toBe('Send feedback')
    expect(topbar.find('[data-testid="atrium-shell-action-roster.invite"]').exists()).toBe(false)

    await expectAccessible(topbar)
  })

  it('shows nothing when the shell lists no actions', async () => {
    useAtrium().shellAction('heckler.send', SendFeedback)

    const topbar = await mountTopbar([])

    expect(topbar.find('[data-testid="atrium-shell-actions"]').exists()).toBe(false)

    await expectAccessible(topbar)
  })

  it('opens the action\'s component in a slide-over titled with its label, and closes it on close', async () => {
    useTestModule({ key: 'heckler', integration: null, shellActions: { 'heckler.send': SendFeedback } })

    const topbar = await mountTopbar([send])

    expect(document.body.querySelector('[data-testid="send-feedback"]')).toBeNull()

    await topbar.find('[data-testid="atrium-shell-action-heckler.send"]').trigger('click')
    await flush()

    const panel = document.body.querySelector('[data-testid="send-feedback"]')

    expect(panel?.textContent).toContain('heckler.send')
    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain('Send feedback')

    ;(document.body.querySelector('[data-testid="send-feedback-done"]') as HTMLButtonElement).click()
    await flush()

    expect(document.body.querySelector('[data-testid="send-feedback"]')).toBeNull()

    await expectAccessible(topbar)
  })

  it('reads the actions the PHP suite sends (shell-integrations fixture)', () => {
    expect(integrationsShell.data.actions satisfies AtriumShellAction[]).toEqual([
      { key: 'cortex.send', integration: 'cortex', label: 'Send to Cortex', icon: 'i-lucide-send', component: 'cortex.send' }
    ])
  })
})
