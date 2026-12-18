import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import { axeResults, expectAccessible } from '../src/testing/index'

/*
 * expectAccessible(): axe-core over what a test mounted, at WCAG 2.2 AA.
 */

describe('expectAccessible()', () => {
  it('passes markup with no violations', async () => {
    const wrapper = mount({ render: () => h('form', [h('label', { for: 'q' }, 'Search'), h('input', { id: 'q' }), h('button', { type: 'submit' }, 'Go')]) })

    await expectAccessible(wrapper)
  })

  it('fails with each violation, its rule and the node', async () => {
    const wrapper = mount({ render: () => h('div', [h('button', { class: 'bare' }), h('img', { src: '/a.png' })]) })

    await expect(expectAccessible(wrapper)).rejects.toThrow(/found 2:[\s\S]*button-name[\s\S]*<button class="bare">[\s\S]*image-alt/)
  })

  it('checks a detached wrapper attached, and puts it back', async () => {
    const wrapper = mount({ render: () => h('div', [h('label', { for: 'name' }, 'Name'), h('input', { id: 'name' })]) })

    expect(wrapper.element.isConnected).toBe(false)

    await expectAccessible(wrapper)

    expect(wrapper.element.isConnected).toBe(false)
  })

  it('runs the WCAG 2.2 AA rules, contrast and page regions excepted', async () => {
    const wrapper = mount({ render: () => h('p', 'Text') })
    const results = await axeResults(wrapper)
    const ran = [...results.passes, ...results.inapplicable, ...results.incomplete].map(rule => rule.id)

    expect(results.toolOptions.runOnly).toEqual({ type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] })
    expect(ran).toContain('target-size')
    expect(ran).not.toContain('color-contrast')
    expect(ran).not.toContain('region')
  })

  it('leaves out the hidden inputs Reka UI mirrors a control\'s value in', async () => {
    const wrapper = mount({ render: () => h('div', [h('label', { for: 'plan' }, 'Plan'), h('input', { id: 'plan' }), h('input', { 'data-hidden': '', tabindex: -1 })]) })

    await expectAccessible(wrapper)
  })

  it('takes more rules to switch off', async () => {
    const wrapper = mount({ render: () => h('img', { src: '/a.png' }) })

    await expectAccessible(wrapper, { disable: ['image-alt'] })
  })
})
