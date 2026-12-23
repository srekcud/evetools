import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DataFreshness from '@/components/common/DataFreshness.vue'
import { dataFreshnessLevel, type DataFreshnessSource, type DataFreshnessState } from '@/utils/dataFreshness'

const NOW = '2026-12-23T12:00:00Z'
const PI_INTERVAL = 1_800
const HOURLY_INTERVAL = 3_600

function mountFreshness(source: DataFreshnessSource, freshness: DataFreshnessState | null, locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(DataFreshness, { props: { source, freshness }, global: { plugins: [i18n] } }).get('[data-testid="data-freshness"]')
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date(NOW))
})

afterEach(() => {
  vi.useRealTimers()
})

describe('DataFreshness module sources', () => {
  it.each([
    ['pi-colonies', 'Planetary colonies', 'Colonies planétaires'],
    ['mining', 'Mining', 'Minage'],
    ['pve', 'PVE', 'PVE'],
    ['assets', 'Assets', 'Inventaire'],
  ] as const)('%s is labelled in English and French', (source, english, french) => {
    const state = { lastSuccessAt: '2026-12-23T11:48:00Z', expectedInterval: HOURLY_INTERVAL, lastRunFailed: false }

    expect(mountFreshness(source, state).text()).toBe(`${english} · 12min ago`)
    expect(mountFreshness(source, state, 'fr').text()).toContain(french)
  })

  it('shows an unknown date for a module never synced, and keeps the line visible', () => {
    const badge = mountFreshness('pve', { lastSuccessAt: null, expectedInterval: HOURLY_INTERVAL, lastRunFailed: false })

    expect(badge.text()).toBe('PVE · unknown date')
    expect(badge.attributes('data-level')).toBe('unknown')
  })

  it('turns stale for PI after three times its 30 minute interval', () => {
    const badge = mountFreshness('pi-colonies', { lastSuccessAt: '2026-12-23T10:00:00Z', expectedInterval: PI_INTERVAL, lastRunFailed: false })

    expect(badge.attributes('data-level')).toBe('stale')
  })

  it('shows an on-demand source with a known date as manual, never as stale', () => {
    const badge = mountFreshness('assets', { lastSuccessAt: '2026-12-20T12:00:00Z', expectedInterval: null, lastRunFailed: false })

    expect(badge.attributes('data-level')).toBe('manual')
    expect(badge.text()).toBe('Assets · 3d ago')
    expect(badge.classes()).toContain('text-slate-400')
  })

  it('keeps an on-demand source with no readable date unknown', () => {
    const badge = mountFreshness('assets', { lastSuccessAt: null, expectedInterval: null, lastRunFailed: false })

    expect(badge.attributes('data-level')).toBe('unknown')
    expect(badge.text()).toBe('Assets · unknown date')
  })

  it('computes the manual level in the util', () => {
    const now = new Date(NOW)

    expect(dataFreshnessLevel({ lastSuccessAt: '2026-12-01T00:00:00Z', expectedInterval: null, lastRunFailed: false }, now)).toBe('manual')
    expect(dataFreshnessLevel({ lastSuccessAt: 'not a date', expectedInterval: null, lastRunFailed: false }, now)).toBe('unknown')
  })
})
