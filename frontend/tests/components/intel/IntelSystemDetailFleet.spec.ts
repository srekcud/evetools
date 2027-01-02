import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelSystemDetail from '@/components/intel/IntelSystemDetail.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { ShipPresence } from '@/intel/shipSightings'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from '../../intel/intelFixtures'

const SYSTEM = {
  solarSystemId: K7_MDS.id,
  solarSystemName: K7_MDS.name,
  regionId: 10000001,
  regionName: 'Aldarin',
  security: -0.4,
  jumps: 3,
  x: 0,
  z: 0,
  x2d: null,
  y2d: null,
}

function mountDetail(fleet: ShipPresence[]) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(IntelSystemDetail, {
    global: { plugins: [i18n] },
    props: {
      system: SYSTEM,
      reports: [{ ...reportOf(K7_MDS, 5 * MINUTE_MS, { pilots: ['Dras Vorn'] }), channel: 'aldarin.intel' }],
      nowMs: NOW_MS,
      avoided: false,
      fleet,
    },
  })
}

describe('intel system detail fleet', () => {
  it('lists the count, type and report age of each ship of the fleet while keeping the system detail', () => {
    const wrapper = mountDetail([
      { ship: 'Sabre', count: 2, at: NOW_MS - 42 * SECOND_MS },
      { ship: 'Loki', count: 1, at: NOW_MS - 3 * MINUTE_MS },
    ])

    const block = wrapper.get('[data-testid="intel-system-fleet"]').text().replace(/\s+/g, ' ')
    expect(block).toContain('2')
    expect(block).toContain('Sabre')
    expect(block).toContain('0:42')
    expect(block).toContain('Loki')
    expect(block).toContain('3:00')
    expect(wrapper.text()).toContain(K7_MDS.name)
    expect(wrapper.text()).toContain('aldarin.intel')
    expect(wrapper.text()).toContain('Dras Vorn')
  })

  it('shows no fleet block for an empty fleet and keeps the system detail', () => {
    const wrapper = mountDetail([])

    expect(wrapper.find('[data-testid="intel-system-fleet"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(K7_MDS.name)
    expect(wrapper.text()).toContain('aldarin.intel')
  })
})
