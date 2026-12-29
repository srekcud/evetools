import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProjectFlowCard from '@/components/group-industry/ProjectFlowCard.vue'
import type { FlowCard } from '@/components/group-industry/projectFlow'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { flowCard } from './projectFlowFixtures'

enableAutoUnmount(afterEach)

function mountCard(card: FlowCard, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(ProjectFlowCard, { props: { card }, global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] } })
}

function inventionCard(fields: Partial<FlowCard> = {}): FlowCard {
  return flowCard('toLaunch', { typeName: 'Nomad', typeId: 11_176, quantity: 16, activity: 'invention', source: 'invention', bpc: true, ...fields })
}

function headOf(wrapper: VueWrapper): string {
  return wrapper.get('[data-testid="flow-card"] > div').text()
}

describe('ProjectFlowCard invention attempts', () => {
  it('writes the attempts in the state line and leaves the top right of the card empty', () => {
    const wrapper = mountCard(inventionCard())

    expect(wrapper.get('[data-testid="flow-card-attempts"]').text()).toBe('16 attempts')
    expect(headOf(wrapper)).toBe('Nomad')
    expect(wrapper.get('[data-testid="flow-card-source"]').text()).toBe('invention')
  })

  it('writes the number of identical cards in front of the attempts', () => {
    const wrapper = mountCard(inventionCard({ count: 2 }))

    expect(wrapper.get('[data-testid="flow-card-attempts"]').text()).toBe('2 × 16 attempts')
    expect(headOf(wrapper)).toBe('Nomad')
  })

  it('uses the singular for one attempt and the French word in French', () => {
    expect(mountCard(inventionCard({ quantity: 1 })).get('[data-testid="flow-card-attempts"]').text()).toBe('1 attempt')
    expect(mountCard(inventionCard(), 'fr').get('[data-testid="flow-card-attempts"]').text()).toBe('16 tentatives')
  })

  it('announces the attempts instead of a bare number', () => {
    const label = mountCard(inventionCard()).get('[data-testid="flow-card"]').attributes('aria-label')

    expect(label).toContain('16 attempts')
  })

  it('shows no attempts when the number is unknown', () => {
    const wrapper = mountCard(inventionCard({ quantity: null }))

    expect(wrapper.find('[data-testid="flow-card-attempts"]').exists()).toBe(false)
  })

  it('keeps the bare quantity on a manufacturing card to launch', () => {
    const wrapper = mountCard(flowCard('toLaunch', { typeName: 'Nomad', typeId: 11_176, quantity: 16, activity: 'manufacturing' }))

    expect(wrapper.find('[data-testid="flow-card-attempts"]').exists()).toBe(false)
    expect(headOf(wrapper)).toContain('16')
  })

  it('keeps the bare quantity on an invention card that is not to launch', () => {
    const wrapper = mountCard(inventionCard({ state: 'inProduction' }))

    expect(wrapper.find('[data-testid="flow-card-attempts"]').exists()).toBe(false)
    expect(headOf(wrapper)).toContain('16')
  })
})
