import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelMapSvg from '@/components/intel/IntelMapSvg.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { ShipPresence, TrailStep } from '@/intel/shipSightings'
import type { IntelMapSystem } from '@/types/intel'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS } from '../../intel/intelFixtures'

const FOUR_M_HGL = { id: 30005, name: '4M-HGL' }
const UNPLACED_SYSTEM = MJ_5F9

function mapSystem(ref: { id: number; name: string }, x: number | null, z: number | null): IntelMapSystem {
  return { solarSystemId: ref.id, solarSystemName: ref.name, regionId: 10000001, regionName: 'Aldarin', security: -0.4, jumps: 1, x, z, x2d: null, y2d: null }
}

const SYSTEMS = [
  mapSystem(K7_MDS, 0, 0),
  mapSystem(ZERO_P_F3K, 400, 0),
  mapSystem(UNPLACED_SYSTEM, null, null),
  mapSystem(FOUR_M_HGL, 400, 300),
]

function mountMap(extraProps: { fleetBySystem?: Map<number, ShipPresence[]>; trail?: TrailStep[] } = {}) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(IntelMapSvg, {
    global: { plugins: [i18n] },
    props: {
      systems: SYSTEMS,
      links: [],
      latestReportBySystem: new Map(),
      statsBySystem: new Map(),
      ownCharacterNamesBySystem: new Map(),
      nowMs: NOW_MS,
      originId: null,
      selectedId: null,
      avoidedIds: [],
      showBridges: true,
      showOwnCharacters: true,
      showKills: false,
      showJumps: false,
      ...extraProps,
    },
  })
}

describe('intel map ships', () => {
  it('writes the fleet of a system under its name with two types at most, then the rest, and a count of one without a number', () => {
    const presence: ShipPresence[] = [
      { ship: 'Sabre', count: 2, at: NOW_MS - MINUTE_MS },
      { ship: 'Loki', count: 1, at: NOW_MS - 2 * MINUTE_MS },
      { ship: 'Heron', count: 1, at: NOW_MS - 3 * MINUTE_MS },
    ]

    const wrapper = mountMap({ fleetBySystem: new Map([[K7_MDS.id, presence]]) })

    expect(wrapper.get(`[data-testid="intel-map-fleet-${K7_MDS.id}"]`).text().replace(/\s+/g, ' ')).toBe('2 Sabre, Loki +1')
    expect(wrapper.find(`[data-testid="intel-map-fleet-${ZERO_P_F3K.id}"]`).exists()).toBe(false)
  })

  it('ignores an unplaced system of a trail and draws badges and the dashed line only for placed systems', () => {
    const trail: TrailStep[] = [
      { order: 1, system: K7_MDS },
      { order: 2, system: ZERO_P_F3K },
      { order: 3, system: UNPLACED_SYSTEM },
      { order: 4, system: FOUR_M_HGL },
    ]

    const wrapper = mountMap({ trail })

    const badgeOrders = wrapper.findAll('[data-testid^="intel-map-trail-badge-"]').map(badge => badge.text())
    expect(badgeOrders).toEqual(['1', '2', '4'])
    expect(wrapper.find('[data-testid="intel-map-trail-badge-3"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="intel-map-trail-line"]')).toHaveLength(1)
  })

  it('renders the same map without a fleet or a trail as with empty ones', () => {
    const plain = mountMap()
    const empty = mountMap({ fleetBySystem: new Map(), trail: [] })

    for (const wrapper of [plain, empty]) {
      expect(wrapper.find('[data-testid^="intel-map-fleet-"]').exists()).toBe(false)
      expect(wrapper.find('[data-testid^="intel-map-trail-"]').exists()).toBe(false)
      expect(wrapper.text()).toContain(K7_MDS.name)
    }
    expect(empty.find('svg').html()).toBe(plain.find('svg').html())
  })
})
