import { defineComponent, ref, type Ref } from 'vue'
import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { usePlanetaryTimers } from '@/composables/usePlanetaryTimers'
import PiColonyCard from '@/components/planetary/PiColonyCard.vue'
import PiFactoryProgress from '@/components/planetary/PiFactoryProgress.vue'
import type { Colony } from '@/stores/planetary'

enableAutoUnmount(afterEach)

const NOW = new Date('2026-12-23T12:00:00Z')
const MS_PER_MINUTE = 60_000
const THRESHOLD_MINUTES = 360
const SOON_ICON = '[data-testid="timer-soon-icon"]'
const SOON_LABEL = '[data-testid="timer-soon-label"]'

function expiryInMinutes(minutes: number): string {
  return new Date(NOW.getTime() + minutes * MS_PER_MINUTE).toISOString()
}

function timersIn(locale: 'en' | 'fr', thresholdMinutes: Ref<number>): ReturnType<typeof usePlanetaryTimers> {
  let timers: ReturnType<typeof usePlanetaryTimers> | null = null
  mount(
    defineComponent({
      setup() {
        timers = usePlanetaryTimers(thresholdMinutes)
        return () => null
      },
    }),
    { global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] } },
  )
  if (timers === null) throw new Error('usePlanetaryTimers was not set up')
  return timers
}

const COLONY: Colony = {
  id: 'colony-soon',
  characterId: 2_119_000_011,
  characterName: 'Ilyra Castell',
  planetId: 40_009_077,
  planetName: 'Jita IV',
  planetType: 'barren',
  solarSystemId: 30_000_142,
  solarSystemName: 'Jita',
  solarSystemSecurity: 0.9,
  upgradeLevel: 3,
  numPins: 4,
  lastUpdate: '2026-12-23T09:00:00+00:00',
  cachedAt: '2026-12-23T09:05:00+00:00',
  extractorCount: 2,
  factoryCount: 2,
  activeExtractors: 2,
  nearestExpiry: null,
  factoryProgress: null,
  status: 'expiring',
  tier: null,
  storageFull: null,
  pins: [],
  routes: [],
}

function mountCard(nearestExpiry: string | null) {
  setActivePinia(createPinia())
  return mount(PiColonyCard, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: { colony: { ...COLONY, nearestExpiry }, expanded: false, thresholdMinutes: THRESHOLD_MINUTES },
  })
}

function mountFactoryProgress(endsAt: string) {
  return mount(PiFactoryProgress, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: {
      progress: {
        finalProductTypeId: 2_393,
        finalProductName: 'Bacteria',
        stockedFinalProduct: 10,
        maxProducts: 40,
        endsAt,
      } as never,
      thresholdMinutes: THRESHOLD_MINUTES,
    },
  })
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(NOW)
})

afterEach(() => {
  vi.useRealTimers()
})

describe('timer status label of an expiring extractor', () => {
  it('carries a Soon label only when the timer is under the threshold', () => {
    const { getTimerInfo } = timersIn('en', ref(THRESHOLD_MINUTES))

    expect({
      expiring: getTimerInfo(expiryInMinutes(300)).statusLabel,
      active: getTimerInfo(expiryInMinutes(420)).statusLabel,
      expired: getTimerInfo(expiryInMinutes(-5)).statusLabel,
    }).toEqual({ expiring: 'Soon', active: null, expired: null })
  })

  it('translates the Soon label in French', () => {
    const { getTimerInfo } = timersIn('fr', ref(THRESHOLD_MINUTES))

    expect(getTimerInfo(expiryInMinutes(300)).statusLabel).toBe('Bientôt')
  })
})

describe('PiColonyCard expiring extractor timer', () => {
  it('shows an alert icon and a screen reader Soon label under the threshold', () => {
    const wrapper = mountCard(expiryInMinutes(300))

    expect({
      icon: wrapper.find(SOON_ICON).exists(),
      label: wrapper.find(SOON_LABEL).text(),
      labelIsScreenReaderOnly: wrapper.find(SOON_LABEL).classes().includes('sr-only'),
    }).toEqual({ icon: true, label: 'Soon', labelIsScreenReaderOnly: true })
  })

  it('keeps the icon out of the accessibility tree', () => {
    const wrapper = mountCard(expiryInMinutes(300))

    expect(wrapper.get(SOON_ICON).attributes('aria-hidden')).toBe('true')
  })

  it('shows neither icon nor label beyond the threshold or once expired', () => {
    const beyondThreshold = mountCard(expiryInMinutes(420))
    const expired = mountCard(expiryInMinutes(-5))

    expect([beyondThreshold, expired].map(card => [card.find(SOON_ICON).exists(), card.find(SOON_LABEL).exists()]))
      .toEqual([[false, false], [false, false]])
  })
})

describe('PiFactoryProgress expiring timer', () => {
  it('shows the icon and the Soon label under the threshold and nothing beyond', () => {
    const expiring = mountFactoryProgress(expiryInMinutes(300))
    const active = mountFactoryProgress(expiryInMinutes(420))

    expect({
      expiring: [expiring.find(SOON_ICON).exists(), expiring.find(SOON_LABEL).text()],
      active: [active.find(SOON_ICON).exists(), active.find(SOON_LABEL).exists()],
    }).toEqual({ expiring: [true, 'Soon'], active: [false, false] })
  })
})
