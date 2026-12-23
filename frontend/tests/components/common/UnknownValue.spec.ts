import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import UnknownValue from '@/components/common/UnknownValue.vue'

const TOKEN_EXPIRED_REASON = 'Token expired'

function mountUnknown(props: { loading?: boolean; reason?: string } = {}, locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(UnknownValue, { props, global: { plugins: [i18n] } })
}

describe('UnknownValue', () => {
  it('renders a visible question mark hidden from assistive technology', () => {
    const wrapper = mountUnknown()

    const mark = wrapper.get('[aria-hidden="true"]')
    expect(mark.text()).toBe('?')
    expect(wrapper.text()).not.toContain('—')
  })

  it('frames the mark in amber so it differs from a plain dash', () => {
    const wrapper = mountUnknown()

    const mark = wrapper.get('[aria-hidden="true"]')
    expect(mark.classes().some(name => name.startsWith('border'))).toBe(true)
    expect(mark.classes().some(name => name.includes('amber'))).toBe(true)
  })

  it.each([
    ['en', 'Unknown value'],
    ['fr', 'Valeur inconnue'],
  ] as const)('carries a screen reader text saying the value is unknown (%s)', (locale, label) => {
    const wrapper = mountUnknown({}, locale)

    const readerText = wrapper.get('.sr-only')
    expect(readerText.text()).toBe(label)
    expect(wrapper.get('[title]').attributes('title')).toBe(label)
  })

  it('shows the reason as the tooltip and appends it to the screen reader text', () => {
    const wrapper = mountUnknown({ reason: TOKEN_EXPIRED_REASON })

    expect(wrapper.get('[title]').attributes('title')).toBe(TOKEN_EXPIRED_REASON)
    expect(wrapper.get('.sr-only').text()).toBe(`Unknown value: ${TOKEN_EXPIRED_REASON}`)
  })

  it('keeps the loading skeleton and shows neither mark nor reader text while loading', () => {
    const wrapper = mountUnknown({ loading: true, reason: TOKEN_EXPIRED_REASON })

    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.classes()).toContain('animate-pulse')
    expect(wrapper.find('.sr-only').exists()).toBe(false)
    expect(wrapper.text()).toBe('')
  })
})
