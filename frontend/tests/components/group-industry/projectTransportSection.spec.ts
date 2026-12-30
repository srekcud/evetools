import { mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProjectTransportSection from '@/components/group-industry/ProjectTransportSection.vue'
import type { ProjectTransportLegs } from '@/stores/group-industry/types'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { amarrLegPlace, COMPANION_NOW, perimeterLegPlace, projectTransportLegs, transportLeg, transportLegLine } from './companionFixtures'

const NOW = Date.parse(COMPANION_NOW)
const SECTION = '[data-testid="project-section-transport"]'
const TOGGLE = '[data-testid="project-section-toggle-transport"]'
const COUNT = '[data-testid="transport-section-count"]'
const SOURCING_BADGE_CLASSES = ['rounded', 'bg-slate-700', 'text-slate-400', 'text-xs', 'font-medium']
const LONG_STATION_NAME = 'Perimeter VII (Extraordinarily Long Orbit Designation) - Tranquility Trading Tower Annex of the Northern Logistics Consortium'
const LEG = '[data-testid="transport-leg"]'
const LEG_ROUTE = '[data-testid="transport-leg-route"]'
const LEG_LINE = '[data-testid="transport-leg-line"]'
const UNKNOWN = '[data-testid="transport-legs-unknown"]'
const EMPTY = '[data-testid="transport-legs-empty"]'
const UNREADABLE = '[data-testid="transport-legs-unreadable"]'
const CONTAINER_COPY_UNKNOWN = '[data-testid="transport-legs-container-copy-unknown"]'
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

  it('names the unplaceable container copy as the cause when readings miss for that reason', () => {
    const unreadable = [
      { typeId: 34, typeName: 'Tritanium', locationId: 60_003_760, reason: 'container_location_unknown' },
      { typeId: 35, typeName: 'Pyerite', locationId: 60_003_760, reason: 'container_location_unknown' },
    ]

    const wrapper = mountSection(projectTransportLegs({ unreadable }))

    expect(wrapper.findAll(CONTAINER_COPY_UNKNOWN)).toHaveLength(1)
    expect(wrapper.get(CONTAINER_COPY_UNKNOWN).text()).toContain('container')
  })

  it('does not name a container copy when the missing readings have another cause', () => {
    const unreadable = [{ typeId: 34, typeName: 'Tritanium', locationId: null, reason: 'plan_unavailable' }]

    const wrapper = mountSection(projectTransportLegs({ unreadable }))

    expect(wrapper.find(CONTAINER_COPY_UNKNOWN).exists()).toBe(false)
  })

  it('asks the page to toggle on a click of the header, and shows the leg count in the header badge open or collapsed', async () => {
    const legs = projectTransportLegs({ legs: [transportLeg(), amarrToPerimeter()] })
    const expanded = mountSection(legs)
    const collapsed = mountSection(legs, { collapsed: true })

    await expanded.get(TOGGLE).trigger('click')

    expect(expanded.emitted('toggle')).toHaveLength(1)
    expect(expanded.get(TOGGLE).attributes('aria-expanded')).toBe('true')
    expect(expanded.findAll(LEG)).toHaveLength(2)
    expect(expanded.get(COUNT).text()).toBe('2')
    expect(collapsed.get(TOGGLE).attributes('aria-expanded')).toBe('false')
    expect(collapsed.findAll(LEG)).toHaveLength(0)
    expect(collapsed.get(COUNT).text()).toBe('2')
  })

  it('sits in the common section frame, with the count in the badge style of the other sections', () => {
    const wrapper = mountSection(projectTransportLegs({ legs: [transportLeg()] }))
    const frame = wrapper.get(SECTION)

    expect(frame.element.tagName).toBe('DETAILS')
    expect(frame.attributes('data-section')).toBe('transport')
    expect(frame.classes()).toEqual(expect.arrayContaining(['border', 'border-slate-800', 'bg-slate-900/60']))
    expect(wrapper.get(TOGGLE).element.tagName).toBe('SUMMARY')
    expect(wrapper.get(TOGGLE).text()).toContain('Transport')
    expect(wrapper.get(COUNT).classes()).toEqual(expect.arrayContaining(SOURCING_BADGE_CLASSES))
    expect(wrapper.get(COUNT).element.closest('summary')).not.toBeNull()
  })

  it('shows no count badge when there is no leg', () => {
    const wrapper = mountSection(projectTransportLegs())

    expect(wrapper.find(COUNT).exists()).toBe(false)
  })

  it('keeps a long station name inside the frame, truncated, with the full name on hover', () => {
    const leg = transportLeg({ arrival: perimeterLegPlace({ stationName: LONG_STATION_NAME }) })

    const wrapper = mountSection(projectTransportLegs({ legs: [leg] }))
    const destination = wrapper.get(`${LEG_ROUTE} [title="${LONG_STATION_NAME}"]`)

    expect(wrapper.get(SECTION).find(LEG).exists()).toBe(true)
    expect(destination.classes()).toContain('truncate')
    expect(destination.text()).toBe(LONG_STATION_NAME)
  })

  it.each([
    { locale: 'en', labels: ['purchase', 'personal stock', 'project station', 'transfer'] },
    { locale: 'fr', labels: ['achat', 'stock perso', 'station du projet', 'transfert'] },
  ] as const)('says in $locale where each line comes from', ({ locale, labels }) => {
    const leg = transportLeg({
      lines: (['purchase', 'personal_stock', 'project', 'transfer'] as const).map((source, index) => transportLegLine({ typeId: 34 + index, typeName: `Item ${index}`, source })),
    })

    const lines = mountSection(projectTransportLegs({ legs: [leg] }), { locale }).findAll(LEG_LINE)

    expect(lines.map(line => line.get('[data-testid="transport-leg-line-source"]').text())).toEqual(labels)
    expect(lines[0].text()).toContain(locale === 'en' ? 'ready to carry' : 'prêt à porter')
  })

  it('is written in French as well', () => {
    const english = mountSection(projectTransportLegs(), { locale: 'en' }).get(SECTION).text()
    const french = mountSection(projectTransportLegs(), { locale: 'fr' }).get(SECTION).text()

    expect(french).not.toBe(english)
    expect(french).not.toContain('groupIndustry.transportSection')
    expect(english).not.toContain('groupIndustry.transportSection')
  })
})
