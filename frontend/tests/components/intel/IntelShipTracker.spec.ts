import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelShipTracker from '@/components/intel/IntelShipTracker.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { TrackedShip } from '@/intel/shipSightings'
import { K7_MDS, ZERO_P_F3K } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS } from '../../intel/intelFixtures'

const FOUR_M_HGL = { id: 30005, name: '4M-HGL' }

const FOUR_M_LEG_AT = NOW_MS - (12 * MINUTE_MS + 30 * SECOND_MS)
const K7_LEG_AT = NOW_MS - 42 * SECOND_MS

const SABRE: TrackedShip = {
  ship: 'Sabre',
  count: 3,
  lastAt: K7_LEG_AT,
  lastSystem: K7_MDS,
  legs: [
    { system: FOUR_M_HGL, firstAt: FOUR_M_LEG_AT, lastAt: FOUR_M_LEG_AT, count: 1, pilots: ['Rico Hale'], gapSeconds: null },
    { system: K7_MDS, firstAt: K7_LEG_AT, lastAt: K7_LEG_AT, count: 3, pilots: ['Ines Valk', 'Bram Oto'], gapSeconds: 708 },
  ],
}

const LOKI_AT = NOW_MS - (7 * MINUTE_MS + 5 * SECOND_MS)

const LOKI: TrackedShip = {
  ship: 'Loki',
  count: 4,
  lastAt: LOKI_AT,
  lastSystem: ZERO_P_F3K,
  legs: [{ system: ZERO_P_F3K, firstAt: LOKI_AT, lastAt: LOKI_AT, count: 4, pilots: ['Cara Denn'], gapSeconds: null }],
}

function mountTracker(tracked: TrackedShip[], selectedShip: string | null = null) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(IntelShipTracker, { global: { plugins: [i18n] }, props: { tracked, selectedShip, nowMs: NOW_MS } })
}

function normalizedText(wrapper: { text: () => string }): string {
  return wrapper.text().replace(/\s+/g, ' ')
}

describe('intel ship tracker', () => {
  it('lists one row per ship with its count, last system and age in the given order, and shows the empty state without ship', () => {
    const wrapper = mountTracker([SABRE, LOKI])

    const rows = wrapper.findAll('[data-testid^="intel-ship-row-"]')
    expect(rows.map(row => row.attributes('data-testid'))).toEqual(['intel-ship-row-sabre', 'intel-ship-row-loki'])
    expect(normalizedText(rows[0])).toContain('Sabre')
    expect(normalizedText(rows[0])).toContain('3')
    expect(normalizedText(rows[0])).toContain(K7_MDS.name)
    expect(normalizedText(rows[0])).toContain('0:42')
    expect(normalizedText(rows[1])).toContain('Loki')
    expect(normalizedText(rows[1])).toContain('4')
    expect(normalizedText(rows[1])).toContain(ZERO_P_F3K.name)
    expect(normalizedText(rows[1])).toContain('7:05')
    expect(wrapper.find('[data-testid="intel-ship-tracker-empty"]').exists()).toBe(false)

    const empty = mountTracker([])
    expect(empty.find('[data-testid="intel-ship-tracker-empty"]').exists()).toBe(true)
    expect(empty.find('[data-testid^="intel-ship-row-"]').exists()).toBe(false)
  })

  it('emits the ship name on a click, emits null on the already selected ship, and marks only the selected row as pressed', async () => {
    const idle = mountTracker([SABRE, LOKI])
    expect(idle.get('[data-testid="intel-ship-row-sabre"]').attributes('aria-pressed')).toBe('false')
    await idle.get('[data-testid="intel-ship-row-sabre"]').trigger('click')
    expect(idle.emitted('select')).toEqual([['Sabre']])

    const selected = mountTracker([SABRE, LOKI], 'Sabre')
    expect(selected.get('[data-testid="intel-ship-row-sabre"]').attributes('aria-pressed')).toBe('true')
    expect(selected.get('[data-testid="intel-ship-row-loki"]').attributes('aria-pressed')).toBe('false')
    await selected.get('[data-testid="intel-ship-row-sabre"]').trigger('click')
    await selected.get('[data-testid="intel-ship-row-loki"]').trigger('click')
    expect(selected.emitted('select')).toEqual([[null], ['Loki']])
  })

  it('unfolds the numbered legs of the selected ship only, with system, pilots, age and the silent gap of every leg after the first', () => {
    const wrapper = mountTracker([SABRE, LOKI], 'Sabre')

    expect(wrapper.findAll('[data-testid="intel-ship-legs"]')).toHaveLength(1)
    const first = normalizedText(wrapper.get('[data-testid="intel-ship-leg-1"]'))
    const second = normalizedText(wrapper.get('[data-testid="intel-ship-leg-2"]'))
    expect(wrapper.find('[data-testid="intel-ship-leg-3"]').exists()).toBe(false)
    expect(first).toContain(FOUR_M_HGL.name)
    expect(first).toContain('Rico Hale')
    expect(first).toContain('12:30')
    expect(first).not.toContain('11:48')
    expect(second).toContain(K7_MDS.name)
    expect(second).toContain('Ines Valk')
    expect(second).toContain('Bram Oto')
    expect(second).toContain('0:42')
    expect(second).toContain('+ 11:48')

    expect(mountTracker([SABRE, LOKI]).find('[data-testid="intel-ship-legs"]').exists()).toBe(false)
  })
})
