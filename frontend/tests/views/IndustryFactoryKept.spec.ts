import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useFactoryStore } from '@/stores/industry/factory'
import type { BlueprintLibrary, BlueprintLibraryEntry, FactoryProjectStockLine, FactoryStation, PersonalStockContainer, SlotTrackerData } from '@/stores/industry/types'
import IndustryFactory from '@/views/IndustryFactory.vue'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'
import { KNOWN_CONTAINER, PROJECT_STOCK, RAITARU_ALPHA, SLOT_CHARACTERS, UNKNOWN_CONTAINER, UNLOCATED_BETA } from '../industryFactoryFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ params: {}, query: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

const STATIONS_KEY = '/industry/factory/stations'
const PROJECT_STOCK_KEY = '/industry/factory/project-stock'
const CONTAINERS_KEY = '/industry/settings/personal-stock-containers'
const SLOTS_KEY = '/industry/slots'
const LIBRARY_KEY = '/industry/blueprints'
const EMPTY_MESSAGES = ['factory-stations-empty', 'factory-project-stock-empty', 'factory-container-empty']
const MARKER = '[data-testid="factory-refreshing"]'
const LOADING = 'Loading...'

const AZBEL_GAMMA: FactoryStation = { ...RAITARU_ALPHA, id: 'station-azbel-gamma', name: 'Azbel Gamma', structureType: 'azbel', linesInUse: 6, projects: [] }
const MEXALLON_LINE: FactoryProjectStockLine = {
  id: 'rifter:36:reserved',
  projectId: 'rifter',
  projectName: 'Rifter batch',
  projectStatus: 'in_progress',
  typeId: 36,
  typeName: 'Mexallon',
  state: 'reserved',
  quantity: 45,
}
const PERSO_C: PersonalStockContainer = { ...KNOWN_CONTAINER, id: 'container-perso-c', itemId: 1_132_401_000_077, name: 'Perso C', itemCount: 11 }
const KEPT_SLOTS: SlotTrackerData = {
  globalKpis: {
    manufacturing: { used: 5, max: 8, percent: 62 },
    reaction: { used: 3, max: 5, percent: 60 },
    science: { used: 2, max: 4, percent: 50 },
  },
  characters: SLOT_CHARACTERS,
  timeline: [],
  skillsMayBeStale: false,
  unknownSkillsCharacterCount: 1,
  jobsSyncedAt: null,
  jobsSyncIntervalSeconds: 1800,
  assetsReadState: 'ok',
  assetsStaleAfterHours: 48,
}

const BLUEPRINT_IN_JOB: BlueprintLibraryEntry = {
  typeId: 11_535,
  name: 'Ishtar Blueprint',
  kind: 'bpo',
  me: 10,
  te: 20,
  runs: null,
  scope: 'personal',
  ownerName: 'Aria Solberg',
  locationId: 60_003_760,
  divisionNumber: null,
  divisionName: null,
  count: 1,
  usedByRunningJob: true,
  productTypeId: null,
  productName: null,
}
const KEPT_LIBRARY: BlueprintLibrary = { corporationState: 'known', blueprints: [BLUEPRINT_IN_JOB] }

const FRESH_READS: GatedRoutes = url => {
  if (url === `/api${STATIONS_KEY}`) return { body: [AZBEL_GAMMA] }
  if (url === `/api${PROJECT_STOCK_KEY}`) return { body: [MEXALLON_LINE] }
  if (url === `/api${CONTAINERS_KEY}`) return { body: [PERSO_C] }
  return undefined
}
const STATIONS_FAILING: GatedRoutes = url => {
  if (url === `/api${STATIONS_KEY}`) return { status: 500 }
  return FRESH_READS(url)
}

let backend: ReturnType<typeof gatedBackend>

function keepFactoryReads(): void {
  rememberAnswer(STATIONS_KEY, [RAITARU_ALPHA, UNLOCATED_BETA])
  rememberAnswer(PROJECT_STOCK_KEY, PROJECT_STOCK)
  rememberAnswer(CONTAINERS_KEY, [KNOWN_CONTAINER, UNKNOWN_CONTAINER])
}

function openFactory(): VueWrapper {
  return openFactoryOn(createPinia())
}

function openFactoryOn(pinia: Pinia): VueWrapper {
  setActivePinia(pinia)
  return mount(IndustryFactory, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, RouterLink: RouterLinkStub },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    stations: wrapper.findAll('[data-testid="factory-station-row"]').map(row => row.get('.font-medium').text()),
    stockLines: wrapper.findAll('[data-testid="factory-project-stock-row"]').map(row => row.findAll('td').slice(0, 2).map(cell => cell.text())),
    containers: wrapper.findAll('[data-testid="factory-container-row"]').map(row => row.get('td').text()),
    marker: wrapper.find(MARKER).exists(),
  }
}

function loadingSections(wrapper: VueWrapper): string[] {
  return ['factory-stations', 'factory-project-stock', 'factory-personal-stock']
    .filter(section => wrapper.get(`[data-testid="${section}"]`).text().includes(LOADING))
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  sessionStorage.clear()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('IndustryFactory kept reads', () => {
  it('shows the kept stations, project stock and containers with the marker and no loading text while the server is silent, then the fresh ones without the marker', async () => {
    keepFactoryReads()

    const wrapper = openFactory()
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      stations: ['Raitaru Alpha', 'Unlocated Beta'],
      stockLines: [['Tritanium', '60'], ['Pyerite', '80'], ['Pyerite', '15']],
      containers: ['Perso A', 'Perso B'],
      marker: true,
    })
    expect(loadingSections(wrapper)).toEqual([])
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({
      stations: ['Azbel Gamma'],
      stockLines: [['Mexallon', '45']],
      containers: ['Perso C'],
      marker: false,
    })
  })

  it('sets the store error without the kept stations when their read fails, and keeps nothing of them for the next visit', async () => {
    keepFactoryReads()
    const wrapper = openFactory()
    await flushPromises()

    await serve(STATIONS_FAILING)

    const store = useFactoryStore()
    expect(store.error).toBe('API error: 500')
    expect(store.stations).toBeNull()
    expect(wrapper.get('[data-testid="factory-stations-error"]').text()).toBe('API error: 500')
    expect(recallAnswer(STATIONS_KEY)).toBeUndefined()
    expect(shown(wrapper)).toEqual({ stations: [], stockLines: [['Mexallon', '45']], containers: ['Perso C'], marker: false })
  })

  it('shows the loading text without the marker on a first visit', async () => {
    const wrapper = openFactory()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ stations: [], stockLines: [], containers: [], marker: false })
    expect(loadingSections(wrapper)).toEqual(['factory-stations', 'factory-project-stock', 'factory-personal-stock'])
  })

  it('shows the marker when only the player lines come from the kept slots answer', async () => {
    rememberAnswer(SLOTS_KEY, KEPT_SLOTS)

    const wrapper = openFactory()
    await flushPromises()

    expect(wrapper.findAll('[data-testid="factory-player-row"]').map(row => row.get('td').text())).toEqual(['Aria Solberg', 'Brann Holt'])
    expect(shown(wrapper)).toEqual({ stations: [], stockLines: [], containers: [], marker: true })
    expect(loadingSections(wrapper)).toEqual(['factory-stations', 'factory-project-stock', 'factory-personal-stock'])
  })

  it('takes the kept reads out of the store when the page closes before the fresh ones arrive, and keeps them for the next visit', async () => {
    keepFactoryReads()
    const wrapper = openFactory()
    await flushPromises()
    const store = useFactoryStore()
    expect(store.stations).toEqual([RAITARU_ALPHA, UNLOCATED_BETA])

    wrapper.unmount()

    expect(store.stations).toBeNull()
    expect(store.projectStock).toBeNull()
    expect(store.personalContainers).toBeNull()
    expect(store.isShowingKeptFactory).toBe(false)
    expect(recallAnswer(STATIONS_KEY)).toEqual([RAITARU_ALPHA, UNLOCATED_BETA])
    expect(recallAnswer(PROJECT_STOCK_KEY)).toEqual(PROJECT_STOCK)
    expect(recallAnswer(CONTAINERS_KEY)).toEqual([KNOWN_CONTAINER, UNKNOWN_CONTAINER])
  })

  it('keeps the three sections on the loading text with no empty message and no marker when the kept stations, project stock and containers are empty lists', async () => {
    rememberAnswer(STATIONS_KEY, [])
    rememberAnswer(PROJECT_STOCK_KEY, [])
    rememberAnswer(CONTAINERS_KEY, [])

    const wrapper = openFactory()
    await flushPromises()

    expect(loadingSections(wrapper)).toEqual(['factory-stations', 'factory-project-stock', 'factory-personal-stock'])
    expect(EMPTY_MESSAGES.filter(testId => wrapper.find(`[data-testid="${testId}"]`).exists())).toEqual([])
    expect(shown(wrapper)).toEqual({ stations: [], stockLines: [], containers: [], marker: false })
  })

  it('keeps the stations read in memory over the kept answer when the page is opened again', async () => {
    const pinia = createPinia()
    backend.serve(FRESH_READS)
    const firstVisit = openFactoryOn(pinia)
    await flushPromises()
    firstVisit.unmount()
    backend.hold()
    rememberAnswer(STATIONS_KEY, [RAITARU_ALPHA])

    const wrapper = openFactoryOn(pinia)
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      stations: ['Azbel Gamma'],
      stockLines: [['Mexallon', '45']],
      containers: ['Perso C'],
      marker: false,
    })
  })

  it('keeps the marker while only some of the kept factory reads are fresh, and when only the kept blueprint library is shown', async () => {
    keepFactoryReads()
    const partial = openFactory()
    await flushPromises()

    await serve(url => (url === `/api${STATIONS_KEY}` ? { body: [AZBEL_GAMMA] } : undefined))

    expect(shown(partial)).toEqual({
      stations: ['Azbel Gamma'],
      stockLines: [['Tritanium', '60'], ['Pyerite', '80'], ['Pyerite', '15']],
      containers: ['Perso A', 'Perso B'],
      marker: true,
    })
    partial.unmount()

    forgetAllAnswers()
    backend = gatedBackend()
    rememberAnswer(LIBRARY_KEY, KEPT_LIBRARY)
    const libraryOnly = openFactory()
    await flushPromises()

    expect(libraryOnly.get(MARKER).text()).toBe('Updating…')
    expect(libraryOnly.findAll('[data-testid="factory-blueprint-row"]').map(row => row.get('td').text())).toEqual(['Ishtar Blueprint'])
  })
})
