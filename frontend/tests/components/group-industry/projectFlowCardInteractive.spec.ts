import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectFlowCard from '@/components/group-industry/ProjectFlowCard.vue'
import ProjectFlowGrid from '@/components/group-industry/ProjectFlowGrid.vue'
import { COMPONENT_X, flowCard, flowGrid, flowRow } from './projectFlowFixtures'

enableAutoUnmount(afterEach)

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
const CARD = '[data-testid="flow-card"]'

function sourceCard() {
  return flowCard('out', { ...COMPONENT_X, quantity: 40, key: 'out:11540:azbel' })
}

describe('ProjectFlowCard interactive', () => {
  it('is not a button, not focusable and has no pointer by default', () => {
    const card = mount(ProjectFlowCard, { props: { card: sourceCard() }, global: { plugins: [i18n] } }).get(CARD)

    expect(card.attributes('role')).toBeUndefined()
    expect(card.attributes('tabindex')).toBeUndefined()
    expect(card.attributes('aria-pressed')).toBeUndefined()
    expect(card.classes()).not.toContain('cursor-pointer')
  })

  it('does not emit select on a click or a key when it is not interactive', async () => {
    const wrapper = mount(ProjectFlowCard, { props: { card: sourceCard() }, global: { plugins: [i18n] } })

    await wrapper.get(CARD).trigger('click')
    await wrapper.get(CARD).trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('select')).toBeUndefined()
  })

  it('is a focusable pressed-state button with a pointer when interactive', () => {
    const card = mount(ProjectFlowCard, { props: { card: sourceCard(), interactive: true, selected: true }, global: { plugins: [i18n] } }).get(CARD)

    expect(card.attributes('role')).toBe('button')
    expect(card.attributes('tabindex')).toBe('0')
    expect(card.attributes('aria-pressed')).toBe('true')
    expect(card.classes()).toContain('cursor-pointer')
  })

  it('stays interactive in the project grid', () => {
    const grid = flowGrid([flowRow({ key: 'station:a', name: 'Azbel' }, { out: [sourceCard()] })])
    const card = mount(ProjectFlowGrid, { props: { grid, personalUse: false }, global: { plugins: [i18n] } }).get(CARD)

    expect(card.attributes('role')).toBe('button')
    expect(card.attributes('tabindex')).toBe('0')
  })
})
