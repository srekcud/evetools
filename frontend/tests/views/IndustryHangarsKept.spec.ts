import { defineComponent } from 'vue'
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { useCorporationAssetVisibility } from '@/composables/useCorporationAssetVisibility'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useAuthStore } from '@/stores/auth'
import type { CorpAssetVisibility, User } from '@/types'
import IndustryHangars from '@/views/IndustryHangars.vue'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

const VISIBILITY_KEY = '/me/corporation/assets/visibility'
const MARKER = '[data-testid="hangars-refreshing"]'
const ROWS = '[data-testid^="hangars-division-"]'
const ROW_NAME = 'td .text-slate-200'
const LOAD_ERROR = '[data-testid="hangars-error"]'
const EMPTY = '[data-testid="hangars-empty"]'
const OVERLAY = '[data-testid="loading-overlay"]'
const PANEL_TOGGLE = '[data-testid="visibility-panel-toggle"]'
const BOB_ID = '0199a1f0-0000-7000-8000-000000571011'
const MINERALS_DIVISION = 1
const FUEL_DIVISION = 2
const BLUEPRINTS_DIVISION = 4
const SALVAGE_DIVISION = 5

function visibility(overrides: Partial<CorpAssetVisibility>): CorpAssetVisibility {
  return {
    visibleDivisions: [],
    restrictedDivisions: {},
    shareBlueprintsOfHiddenDivisions: true,
    accessibleDivisions: [],
    players: [{ id: BOB_ID, name: 'Bob Tamm' }],
    directorConnected: true,
    allDivisions: {},
    isDirector: false,
    configuredByName: 'Aria Solberg',
    updatedAt: '2026-11-07T20:00:00+00:00',
    ...overrides,
  }
}

const KEPT_DIRECTOR_VISIBILITY = visibility({
  visibleDivisions: [FUEL_DIVISION],
  restrictedDivisions: { [MINERALS_DIVISION]: [{ id: BOB_ID, name: 'Bob Tamm' }] },
  allDivisions: { [MINERALS_DIVISION]: 'Minerals', [FUEL_DIVISION]: 'Fuel' },
  isDirector: true,
})
const FRESH_DIRECTOR_VISIBILITY = visibility({
  visibleDivisions: [BLUEPRINTS_DIVISION],
  allDivisions: { [BLUEPRINTS_DIVISION]: 'Blueprints', [SALVAGE_DIVISION]: 'Salvage' },
  isDirector: true,
})
const SAVED_DIRECTOR_VISIBILITY = visibility({
  visibleDivisions: [BLUEPRINTS_DIVISION, SALVAGE_DIVISION],
  allDivisions: { [BLUEPRINTS_DIVISION]: 'Blueprints', [SALVAGE_DIVISION]: 'Salvage' },
  isDirector: true,
})

function answering(body: CorpAssetVisibility): GatedRoutes {
  return url => (url === `/api${VISIBILITY_KEY}` ? { body } : undefined)
}
const FAILING_READ: GatedRoutes = url => (url === `/api${VISIBILITY_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function prepareSession(): ReturnType<typeof createPinia> {
  const pinia = createPinia()
  setActivePinia(pinia)
  const authStore = useAuthStore()
  authStore.token = 'token-a'
  authStore.user = { id: 'user-1', authStatus: 'valid', mainCharacter: null, characters: [], corporationId: 98_000_004, corporationName: 'Kept Corp' } as User
  return pinia
}

function openHangars(): VueWrapper {
  const pinia = prepareSession()
  return mount(IndustryHangars, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, IndustryPageBreadcrumb: true },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    divisions: wrapper.findAll(ROWS).map(row => row.get(ROW_NAME).text()),
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
    overlay: wrapper.find(OVERLAY).exists(),
    loadError: wrapper.find(LOAD_ERROR).exists(),
    editPanel: wrapper.find(PANEL_TOGGLE).exists(),
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('IndustryHangars kept visibility', () => {
  it('shows the kept divisions with the marker, no skeleton, no loading veil and no edit panel while the server is silent, then the fresh ones with the edit panel', async () => {
    rememberAnswer(VISIBILITY_KEY, KEPT_DIRECTOR_VISIBILITY)

    const wrapper = openHangars()
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      divisions: ['Minerals', 'Fuel'],
      marker: true,
      skeleton: false,
      overlay: false,
      loadError: false,
      editPanel: false,
    })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(answering(FRESH_DIRECTOR_VISIBILITY))

    expect(shown(wrapper)).toEqual({
      divisions: ['Blueprints', 'Salvage'],
      marker: false,
      skeleton: false,
      overlay: false,
      loadError: false,
      editPanel: true,
    })
  })

  it('shows the load error without the kept divisions when the read fails, and keeps nothing for the next visit', async () => {
    rememberAnswer(VISIBILITY_KEY, KEPT_DIRECTOR_VISIBILITY)
    const wrapper = openHangars()
    await flushPromises()

    await serve(FAILING_READ)

    expect(shown(wrapper)).toEqual({
      divisions: [],
      marker: false,
      skeleton: false,
      overlay: false,
      loadError: true,
      editPanel: false,
    })
    expect(recallAnswer(VISIBILITY_KEY)).toBeUndefined()
  })

  it('shows the skeleton without the marker on a first visit, and with no empty message while the kept visibility has no division, until the fresh read arrives', async () => {
    const firstVisit = openHangars()
    await flushPromises()

    expect(shown(firstVisit)).toEqual({ divisions: [], marker: false, skeleton: true, overlay: false, loadError: false, editPanel: false })

    firstVisit.unmount()
    rememberAnswer(VISIBILITY_KEY, visibility({ allDivisions: {}, isDirector: true }))
    const wrapper = openHangars()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ divisions: [], marker: false, skeleton: true, overlay: false, loadError: false, editPanel: false })
    expect(wrapper.find(EMPTY).exists()).toBe(false)

    await serve(answering(FRESH_DIRECTOR_VISIBILITY))

    expect(shown(wrapper).divisions).toEqual(['Blueprints', 'Salvage'])
  })

  it('updates the kept visibility with the visibility read again after a director saves', async () => {
    const wrapper = openHangars()
    await serve(answering(FRESH_DIRECTOR_VISIBILITY))
    expect(recallAnswer(VISIBILITY_KEY)).toEqual(FRESH_DIRECTOR_VISIBILITY)

    await wrapper.get(PANEL_TOGGLE).trigger('click')
    await wrapper.get(`[data-testid="division-${SALVAGE_DIVISION}-mode-all"]`).trigger('click')
    backend.serve(answering(SAVED_DIRECTOR_VISIBILITY))
    await wrapper.get('[data-testid="save"]').trigger('click')
    await flushPromises()

    expect(recallAnswer(VISIBILITY_KEY)).toEqual(SAVED_DIRECTOR_VISIBILITY)
    expect(shown(wrapper).marker).toBe(false)
  })
})

function useVisibilityOnItsOwn(): () => ReturnType<typeof useCorporationAssetVisibility> {
  const pinia = prepareSession()
  let owner: ReturnType<typeof useCorporationAssetVisibility> | null = null
  mount(defineComponent({
    setup() {
      owner = useCorporationAssetVisibility()
      return () => null
    },
  }), { global: { plugins: [pinia] } })
  return () => owner as ReturnType<typeof useCorporationAssetVisibility>
}

describe('useCorporationAssetVisibility used on its own', () => {
  it('never shows a kept visibility without being asked to, and only the fresh one once read', async () => {
    rememberAnswer(VISIBILITY_KEY, KEPT_DIRECTOR_VISIBILITY)
    const owner = useVisibilityOnItsOwn()

    void owner().fetchVisibility()
    await flushPromises()

    expect(owner().visibility.value).toBeNull()

    await serve(answering(FRESH_DIRECTOR_VISIBILITY))

    expect(owner().visibility.value).toEqual(FRESH_DIRECTOR_VISIBILITY)
  })

  it('shows the kept visibility when asked to and takes it out again, leaving the entry', () => {
    rememberAnswer(VISIBILITY_KEY, KEPT_DIRECTOR_VISIBILITY)
    const owner = useVisibilityOnItsOwn()

    owner().showKeptVisibility()

    expect(owner().visibility.value).toEqual(KEPT_DIRECTOR_VISIBILITY)
    expect(owner().isShowingKept.value).toBe(true)

    owner().dropKeptVisibility()

    expect(owner().visibility.value).toBeNull()
    expect(owner().isShowingKept.value).toBe(false)
    expect(recallAnswer(VISIBILITY_KEY)).toEqual(KEPT_DIRECTOR_VISIBILITY)
  })
})
