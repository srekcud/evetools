import { mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProjectTransportSection from '@/components/group-industry/ProjectTransportSection.vue'
import type { ProjectTransportLegs } from '@/stores/group-industry/types'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { amarrLegPlace, COMPANION_NOW, perimeterLegPlace, projectTransportLegs, transportLeg, transportLegLine } from './companionFixtures'

const NOW = Date.parse(COMPANION_NOW)
const SECTION = '[data-testid="transport-section"]'
const TOGGLE = '[data-testid="transport-section-toggle"]'
const COUNT = '[data-testid="transport-section-count"]'
const LEG = '[data-testid="transport-leg"]'
const LEG_ROUTE = '[data-testid="transport-leg-route"]'
const LEG_LINE = '[data-testid="transport-leg-line"]'
const UNKNOWN = '[data-testid="transport-legs-unknown"]'
const EMPTY = '[data-testid="transport-legs-empty"]'
const UNREADABLE = '[data-testid="transport-legs-unreadable"]'
const ANY_BUTTON_IN_BODY = '[data-testid="transport-section-body"] button'

function mountSection(legs: ProjectTransportLegs | null, options: { collapsed?: boolean; loading?: boolean; locale?: 'en' | 'fr' } = {}): VueWrapper {
  return mount(ProjectTransportSection, {
    props: { legs, loading: options.loading ?? false, now: NOW, collapsed: options.collapsed ?? false },
    global: { plugins: [createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })] },
  })
}

function amarrToPerimeter() {
  return transportLeg({
    key: 'amarr>perimeter',
    departure: amarrLegPlace(),
    arrival: perimeterLegPlace(),
    volume: 400.25,
    lines: [
      transportLegLine({ typeId: 11_399, typeName: 'Morphite', quantity: 40, state: 'ready', volume: 400 }),
      transportLegLine({ typeId: 34, typeName: 'Tritanium', quantity: 10, state: 'in_production', readyAt: '2026-11-21T14:00:00+00:00', volume: 0.25 }),
    ],
  })
}

describe('transport section of the project page', () => {
  it('writes each leg with its route, volume and one line per type and state, and offers no action', () => {
    const wrapper = mountSection(projectTransportLegs({ legs: [amarrToPerimeter()] }))

    const route = wrapper.get(LEG_ROUTE).text()
    const lines = wrapper.findAll(LEG_LINE).map(line => [line.attributes('data-state'), line.text()])

    expect(wrapper.findAll(LEG)).toHaveLength(1)
    expect(route).toContain('Amarr VIII (Oris) - Emperor Family Academy')
    expect(route).toContain('Perimeter - Tranquility Trading Tower')
    expect(wrapper.get(LEG).text()).toContain('400.25')
    expect(lines.map(([state]) => state)).toEqual(['ready', 'in_production'])
    expect(lines[0][1]).toContain('Morphite')
    expect(lines[0][1]).toContain('40')
    expect(lines[1][1]).toContain('Tritanium')
    expect(wrapper.findAll(ANY_BUTTON_IN_BODY)).toHaveLength(0)
  })

  it('counts the in production line down to its end and says an unknown quantity is unknown', () => {
    const leg = transportLeg({
      lines: [
        transportLegLine({ state: 'in_production', readyAt: '2026-11-21T14:00:00+00:00' }),
        transportLegLine({ typeId: 35, typeName: 'Pyerite', quantity: null, state: 'in_transit', source: 'transfer', volume: null, unknownReason: 'transfer_unreadable' }),
      ],
    })

    const wrapper = mountSection(projectTransportLegs({ legs: [leg] }))
    const [production, transit] = wrapper.findAll(LEG_LINE)

    expect(production.text()).toMatch(/\d/)
    expect(production.text()).not.toContain('Unknown')
    expect(transit.find('[data-unknown="true"]').exists()).toBe(true)
  })

  it('says the legs are unknown, not that there is nothing to move, when they could not be read', () => {
    const wrapper = mountSection(null)

    expect({ unknown: wrapper.find(UNKNOWN).exists(), empty: wrapper.find(EMPTY).exists(), legs: wrapper.findAll(LEG).length }).toEqual({ unknown: true, empty: false, legs: 0 })
  })

  it('says there is nothing to move when the read succeeded with no leg', () => {
    const wrapper = mountSection(projectTransportLegs())

    expect({ unknown: wrapper.find(UNKNOWN).exists(), empty: wrapper.find(EMPTY).exists() }).toEqual({ unknown: false, empty: true })
  })

  it('warns with the number of unreadable lines next to the legs', () => {
    const unreadable = [
      { typeId: 34, typeName: 'Tritanium', locationId: null, reason: 'plan_unavailable' },
      { typeId: 35, typeName: 'Pyerite', locationId: null, reason: 'plan_unavailable' },
    ]

    const wrapper = mountSection(projectTransportLegs({ legs: [transportLeg()], unreadable }))

    expect(wrapper.get(UNREADABLE).text()).toContain('2')
    expect(wrapper.findAll(LEG)).toHaveLength(1)
  })

  it('asks the page to toggle on a click of the title, and shows the leg count in the header once collapsed', async () => {
    const legs = projectTransportLegs({ legs: [transportLeg(), amarrToPerimeter()] })
    const expanded = mountSection(legs)
    const collapsed = mountSection(legs, { collapsed: true })

    await expanded.get(TOGGLE).trigger('click')

    expect(expanded.emitted('toggle')).toHaveLength(1)
    expect(expanded.get(TOGGLE).attributes('aria-expanded')).toBe('true')
    expect(expanded.findAll(LEG)).toHaveLength(2)
    expect(collapsed.get(TOGGLE).attributes('aria-expanded')).toBe('false')
    expect(collapsed.findAll(LEG)).toHaveLength(0)
    expect(collapsed.get(COUNT).text()).toBe('2')
  })

  it('is written in French as well', () => {
    const english = mountSection(projectTransportLegs(), { locale: 'en' }).get(SECTION).text()
    const french = mountSection(projectTransportLegs(), { locale: 'fr' }).get(SECTION).text()

    expect(french).not.toBe(english)
    expect(french).not.toContain('groupIndustry.transportSection')
    expect(english).not.toContain('groupIndustry.transportSection')
  })
})
