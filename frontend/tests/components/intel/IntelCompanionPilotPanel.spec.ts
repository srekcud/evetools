import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelCompanionPilotPanel from '@/components/intel/IntelCompanionPilotPanel.vue'
import IntelPilotCard from '@/components/intel/IntelPilotCard.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { NOW_MS } from '../../intel/intelFixtures'
import { cardOf, rowOf, summaryOf } from '../../intel/pilotDangerFixtures'

enableAutoUnmount(afterEach)

function globalOptions(locale: 'en' | 'fr' = 'en') {
  return { plugins: [createPinia(), createI18n({ legacy: false, locale, messages: { en, fr } })] }
}

const row = rowOf('Aria Voss', 9001)
const summary = summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 })

function mountPanel(total = 3, locale: 'en' | 'fr' = 'en', attachTo?: HTMLElement) {
  return mount(IntelCompanionPilotPanel, {
    props: { row, position: { index: 1, total }, nowMs: NOW_MS, summary, card: cardOf(9001) },
    global: globalOptions(locale),
    attachTo,
  })
}

function orderOf(wrapper: ReturnType<typeof mountPanel>, testId: string): number {
  const classes = wrapper.get(`[data-testid="${testId}"]`).classes()
  const order = classes.find(name => name.startsWith('order-'))
  return order === undefined ? Number.NaN : Number(order.slice('order-'.length))
}

describe('intel companion pilot panel', () => {
  it('shows the position among the pilots and a way back to the reports', () => {
    const wrapper = mountPanel(3, 'en')

    expect(wrapper.get('[data-testid="intel-companion-pilot-position"]').text()).toBe('pilot 1 / 3')
    expect(wrapper.get('[data-testid="intel-companion-pilot-back"]').text()).toContain('Reports')
    expect(mountPanel(3, 'fr').get('[data-testid="intel-companion-pilot-back"]').text()).toContain('Rapports')
  })

  it('closes from the back button and from Escape, and moves to the next pilot', async () => {
    const wrapper = mountPanel()

    await wrapper.get('[data-testid="intel-companion-pilot-back"]').trigger('click')
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.get('[data-testid="intel-companion-pilot-next"]').trigger('click')

    expect(wrapper.emitted('close')).toHaveLength(2)
    expect(wrapper.emitted('next')).toHaveLength(1)
  })

  it('stops listening to Escape once the panel is gone', () => {
    const wrapper = mountPanel()
    const emitted = wrapper.emitted()
    wrapper.unmount()

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))

    expect(emitted.close).toBeUndefined()
  })

  it('offers no next pilot when there is only one', () => {
    expect(mountPanel(1).find('[data-testid="intel-companion-pilot-next"]').exists()).toBe(false)
  })

  it('puts the hotdrop hints before the combat profile and the public profile, which are collapsible', () => {
    const wrapper = mountPanel()
    const combat = wrapper.get('[data-testid="intel-pilot-combat"]')
    const profile = wrapper.get('[data-testid="intel-pilot-profile"]')

    expect(combat.element.tagName).toBe('DETAILS')
    expect(combat.attributes('open')).toBeDefined()
    expect(profile.element.tagName).toBe('DETAILS')
    expect(profile.attributes('open')).toBeUndefined()
    expect(combat.get('summary').text()).toBe('Combat profile')
    expect(orderOf(wrapper, 'intel-pilot-hotdrop')).toBeLessThan(orderOf(wrapper, 'intel-pilot-combat'))
    expect(orderOf(wrapper, 'intel-pilot-combat')).toBeLessThan(orderOf(wrapper, 'intel-pilot-profile'))
  })

  it('lists the destroyed, lost and recent figures before what intel saw, then the hotdrop hints', () => {
    const wrapper = mountPanel()
    const body = wrapper.get('[data-testid="intel-pilot-card-body"]')
    const figures = body.findAll(':scope > div').find(block => block.text().includes('137'))

    expect(figures?.classes()).toContain('order-3')
    expect(orderOf(wrapper, 'intel-pilot-hotdrop')).toBeGreaterThan(5)
  })

  it('moves the focus to the back button on open and gives it back to the opener on close', async () => {
    const host = document.createElement('div')
    const opener = document.createElement('button')
    document.body.append(host, opener)
    opener.focus()

    const wrapper = mountPanel(3, 'en', host)
    expect(document.activeElement).toBe(wrapper.get('[data-testid="intel-companion-pilot-back"]').element)

    wrapper.unmount()
    await nextTick()
    await nextTick()

    expect(document.activeElement).toBe(opener)
    host.remove()
    opener.remove()
  })

  it('keeps the card of the pilots page unchanged: no collapsible section and the original order', () => {
    const wrapper = mount(IntelPilotCard, { props: { row, nowMs: NOW_MS, summary, card: cardOf(9001) }, global: globalOptions() })

    expect(wrapper.get('[data-testid="intel-pilot-combat"]').element.tagName).toBe('DIV')
    expect(wrapper.get('[data-testid="intel-pilot-profile"]').element.tagName).toBe('DIV')
    expect(wrapper.findAll('*').some(element => element.classes().some(name => /^order-\d+$/.test(name)))).toBe(false)
    expect(wrapper.find('summary').exists()).toBe(false)
  })
})
