import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { parseMarkdown } from '@/markdown'

import MarkdownText from '../MarkdownText.vue'

describe('MarkdownText', () => {
  it('renders headings, lists, bold and code', () => {
    const wrapper = mount(MarkdownText, { props: { text: '## Waar\nOp **Meldingen**\n\n1. een\n2. twee\n\n- `x`' } })
    expect(wrapper.find('h4').text()).toBe('Waar')
    expect(wrapper.find('strong').text()).toBe('Meldingen')
    expect(wrapper.findAll('ol li')).toHaveLength(2)
    expect(wrapper.find('ul li code').text()).toBe('x')
    expect(wrapper.text()).not.toContain('##')
  })

  it('never outputs raw HTML', () => {
    const wrapper = mount(MarkdownText, { props: { text: '<img src=x onerror=alert(1)> <script>alert(1)</script>' } })
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.find('script').exists()).toBe(false)
    expect(wrapper.text()).toContain('<img')
  })

  it('links only http(s)', () => {
    const wrapper = mount(MarkdownText, { props: { text: '[ok](https://a.nl/x) [bad](javascript:alert(1))' } })
    const links = wrapper.findAll('a')
    expect(links).toHaveLength(1)
    expect(links[0]?.attributes('rel')).toBe('noopener noreferrer')
    expect(wrapper.text()).toContain('[bad](javascript:alert(1))')
  })

  it('parses fenced code verbatim', () => {
    expect(parseMarkdown('```\n**a**\n```')).toEqual([{ type: 'code', text: '**a**' }])
  })
})
