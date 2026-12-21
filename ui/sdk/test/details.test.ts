import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import { AtriumDetails } from '../src/index'
import { expectAccessible, mountSuspended } from '../src/testing/index'

/*
 * <AtriumDetails> (D-093): a record's facts as a description list, with a
 * per-item slot, links, monospaced values and a placeholder for no value.
 */

const items = [
  { key: 'id', label: 'ID', value: 'run-1', mono: true },
  { key: 'trigger', label: 'Trigger', value: 'api' },
  { key: 'parent', label: 'Parent', value: 'run-0', href: '/impex/runs/run-0' },
  { key: 'finished', label: 'Finished', value: null },
  { key: 'tags', label: 'Tags', wide: true },
  { label: 'Attempts', value: 3, testid: 'run-attempts' }
]

describe('<AtriumDetails>', () => {
  it('lists each label and its value, with a test id per value', async () => {
    const wrapper = await mountSuspended(AtriumDetails, { props: { items } })

    expect(wrapper.element.tagName).toBe('DL')
    expect(wrapper.findAll('dt').map(dt => dt.text())).toEqual(['ID', 'Trigger', 'Parent', 'Finished', 'Tags', 'Attempts'])
    expect(wrapper.find('[data-testid="atrium-details-trigger"]').text()).toBe('api')
    expect(wrapper.find('[data-testid="run-attempts"]').text()).toBe('3')
    expect(wrapper.find('[data-testid="atrium-details-id"]').classes()).toContain('atrium-mono')

    await expectAccessible(wrapper)
  })

  it('links a value with href and shows the placeholder for no value', async () => {
    const wrapper = await mountSuspended(AtriumDetails, { props: { items, empty: 'none' } })

    expect(wrapper.find('[data-testid="atrium-details-parent"] a').attributes('href')).toBe('/impex/runs/run-0')
    expect(wrapper.find('[data-testid="atrium-details-finished"]').text()).toBe('none')
    expect(wrapper.find('[data-testid="atrium-details-tags"]').text()).toBe('none')

    await expectAccessible(wrapper)
  })

  it('renders an item\'s slot in place of its value', async () => {
    const wrapper = await mountSuspended(AtriumDetails, {
      props: { items },
      slots: { tags: ({ item }: { item: { label: string } }) => h('span', { 'data-testid': 'tag' }, `${item.label}: nightly`) }
    })

    expect(wrapper.find('[data-testid="atrium-details-tags"] [data-testid="tag"]').text()).toBe('Tags: nightly')

    await expectAccessible(wrapper)
  })

  it('stacks labels over values in a grid with columns, a wide item spanning it', async () => {
    const wrapper = await mountSuspended(AtriumDetails, { props: { items, columns: 2 }, attrs: { 'data-testid': 'impex-run-details' } })

    expect(wrapper.attributes('data-testid')).toBe('impex-run-details')
    expect(wrapper.classes()).toContain('sm:grid-cols-2')
    expect(wrapper.findAll('dl > div')).toHaveLength(6)
    expect(wrapper.find('[data-testid="atrium-details-tags"]').element.parentElement!.className).toContain('sm:col-span-full')

    await expectAccessible(wrapper)
  })

  it('finds a slot only as the slots\' own property, so inherited names are plain keys (D-094)', async () => {
    const context = [
      { key: 'constructor', label: 'constructor', value: 'Object' },
      { key: 'toString', label: 'toString', value: 'custom' },
      { key: '__proto__', label: '__proto__', value: 'x' },
      { key: 'hasOwnProperty', label: 'hasOwnProperty', value: null }
    ]
    const wrapper = await mountSuspended(AtriumDetails, {
      props: { items: context },
      slots: { toString: () => h('em', { 'data-testid': 'own' }, 'from the slot') }
    })

    expect(wrapper.find('[data-testid="atrium-details-constructor"]').text()).toBe('Object')
    expect(wrapper.find('[data-testid="atrium-details-__proto__"]').text()).toBe('x')
    expect(wrapper.find('[data-testid="atrium-details-hasOwnProperty"]').text()).toBe('—')
    expect(wrapper.find('[data-testid="atrium-details-toString"] [data-testid="own"]').text()).toBe('from the slot')

    await expectAccessible(wrapper)
  })

  it('puts linkTestid on an href item\'s link, the testid staying on its value', async () => {
    const wrapper = await mountSuspended(AtriumDetails, {
      props: { items: [{ key: 'parent', label: 'Parent', value: 'run-0', href: '/impex/runs/run-0', testid: 'parent', linkTestid: 'parent-link' }] }
    })

    const link = wrapper.find('[data-testid="parent-link"]')

    expect(link.element.tagName).toBe('A')
    expect(link.attributes('href')).toBe('/impex/runs/run-0')
    expect(wrapper.find('[data-testid="parent"]').element.tagName).toBe('DD')

    await expectAccessible(wrapper)
  })

  it('wraps each item in a row element marked data-row, with rowAttrs, in either layout', async () => {
    const rows = [
      { key: 'timezone', label: 'Timezone', value: 'UTC', rowAttrs: { 'data-source': 'env' } },
      { label: 'Unkeyed', value: 1 }
    ]

    for (const columns of [1, 2] as const) {
      const wrapper = await mountSuspended(AtriumDetails, { props: { items: rows, columns } })
      const row = wrapper.find('[data-row="timezone"]')

      expect(row.element.tagName).toBe('DIV')
      expect(row.attributes('data-source')).toBe('env')
      expect(row.find('dt').text()).toBe('Timezone')
      expect(row.find('dd').text()).toBe('UTC')
      expect(wrapper.findAll('dl > div')).toHaveLength(2)
      expect(wrapper.findAll('dl > div')[1]!.attributes('data-row')).toBeUndefined()
    }

    const single = await mountSuspended(AtriumDetails, { props: { items: rows } })
    expect(single.find('[data-row="timezone"]').classes()).toContain('contents')

    await expectAccessible(single)
  })
})
