import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiColonyCard from '@/components/planetary/PiColonyCard.vue'
import type { Colony, Pin, Route } from '@/stores/planetary'
import { expectNoneOf, type TestLocale } from '../../localeTexts'

const NOW = new Date('2026-11-26T09:00:00+00:00')
const BACTERIA_TYPE_ID = 2_393
const EXTRACTOR_PIN_ID = 1
const STORAGE_PIN_ID = 10
const FACTORY_PIN_ID = 20

function pinOf(overrides: Partial<Pin>): Pin {
  return {
    pinId: EXTRACTOR_PIN_ID,
    typeId: 2_848,
    typeName: 'Barren Extractor Control Unit',
    pinCategory: 'extractor',
    capacity: null,
    schematicId: null,
    schematicName: null,
    schematicCycleTime: null,
    schematicInputs: [],
    schematicOutput: null,
    installTime: null,
    expiryTime: null,
    extractorProductTypeId: null,
    extractorProductName: null,
    extractorCycleTime: null,
    extractorQtyPerCycle: null,
    extractorNumHeads: null,
    contents: [],
    dailyOutput: null,
    outputTier: null,
    ...overrides,
  }
}

const EXTRACTOR_PIN = pinOf({
  installTime: '2026-11-26T08:00:00+00:00',
  expiryTime: '2026-11-26T10:00:00+00:00',
  extractorProductTypeId: BACTERIA_TYPE_ID,
  extractorProductName: 'Bacteria',
  extractorCycleTime: 1_800,
  extractorQtyPerCycle: 4_400,
  extractorNumHeads: 8,
  outputTier: 'P0',
})
const STORAGE_PIN = pinOf({ pinId: STORAGE_PIN_ID, typeId: 2_257, typeName: 'Storage Facility', pinCategory: 'storage', capacity: 12_000 })
const FACTORY_PIN = pinOf({ pinId: FACTORY_PIN_ID, typeId: 2_473, typeName: 'Basic Industry Facility', pinCategory: 'factory', schematicId: 131, schematicCycleTime: 3_600 })

const INCOMING_ROUTE: Route = { routeId: 1, sourcePinId: EXTRACTOR_PIN_ID, destinationPinId: STORAGE_PIN_ID, contentTypeId: BACTERIA_TYPE_ID, contentTypeName: 'Bacteria', contentVolume: 0.01, quantity: 4_400, waypoints: [] }
const OUTGOING_ROUTE: Route = { routeId: 2, sourcePinId: STORAGE_PIN_ID, destinationPinId: FACTORY_PIN_ID, contentTypeId: BACTERIA_TYPE_ID, contentTypeName: 'Bacteria', contentVolume: 0.01, quantity: 300, waypoints: [] }

const COLONY: Colony = {
  id: 'colony-barren-flows',
  characterId: 2_119_000_011,
  characterName: 'Ilyra Castell',
  planetId: 40_009_077,
  planetName: 'Jita IV',
  planetType: 'barren',
  solarSystemId: 30_000_142,
  solarSystemName: 'Jita',
  solarSystemSecurity: 0.9,
  upgradeLevel: 3,
  tier: null,
  storageFull: null,
  numPins: 3,
  lastUpdate: '2026-11-26T07:00:00+00:00',
  cachedAt: '2026-11-26T07:00:00+00:00',
  extractorCount: 1,
  factoryCount: 1,
  activeExtractors: 1,
  nearestExpiry: '2026-11-26T10:00:00+00:00',
  factoryProgress: null,
  status: 'active',
  pins: [EXTRACTOR_PIN, STORAGE_PIN, FACTORY_PIN],
  routes: [INCOMING_ROUTE, OUTGOING_ROUTE],
}

function cardText(locale: TestLocale): string {
  setActivePinia(createPinia())
  return mount(PiColonyCard, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
    props: { colony: COLONY, expanded: true },
  }).text()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(NOW)
})

afterEach(() => {
  vi.useRealTimers()
})

describe('PiColonyCard in french', () => {
  it('spells out the installations and the update age in french and keeps the daily flows in french', () => {
    const text = cardText('fr')

    expect(text).toMatch(/3\s*installations/)
    expect(text).toMatch(/mis à jour/)
    expect(text).toMatch(/jour/)
    expectNoneOf(text, ['inst.', 'MAJ'])
  })
})

describe('PiColonyCard in english', () => {
  it('shows installations, update age and daily flows in english with no french shortcut', () => {
    const text = cardText('en')

    expect(text).toMatch(/3\s*install/i)
    expect(text).toMatch(/updated/i)
    expect(text).toMatch(/\/day|per day/)
    expectNoneOf(text, ['inst.', 'MAJ', '/jour'])
  })
})
