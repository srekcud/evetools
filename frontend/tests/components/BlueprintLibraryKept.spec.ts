import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import BlueprintLibraryTab from '@/components/industry/BlueprintLibraryTab.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import type { BlueprintLibrary, BlueprintLibraryEntry } from '@/stores/industry/types'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const LIBRARY_KEY = '/industry/blueprints'
const MARKER = '[data-testid="blueprints-refreshing"]'
const ROWS = '[data-testid="blueprint-row"]'
const LOAD_ERROR = '[data-testid="blueprints-load-error"]'

function blueprint(typeId: number, name: string, kind: BlueprintLibraryEntry['kind'], me: number, te: number, count: number): BlueprintLibraryEntry {
  return {
    typeId,
    name,
    kind,
    me,
    te,
    runs: kind === 'bpc' ? 30 : null,
    scope: 'personal',
    ownerName: 'Aria Solberg',
    locationId: 60_003_760,
    divisionNumber: null,
    divisionName: null,
    count,
    usedByRunningJob: false,
    productTypeId: null,
    productName: null,
  }
}

const KEPT_LIBRARY: BlueprintLibrary = {
  corporationState: 'known',
  blueprints: [
    blueprint(11_535, 'Ishtar Blueprint', 'bpo', 10, 20, 1),
    blueprint(622, 'Caracal Blueprint', 'bpo', 8, 16, 3),
    blueprint(586, 'Rifter Blueprint', 'bpc', 2, 4, 2),
    blueprint(1_999, 'Thorax Blueprint', 'bpo', 6, 12, 1),
  ],
}
const FRESH_LIBRARY: BlueprintLibrary = {
  corporationState: 'known',
  blueprints: [blueprint(11_535, 'Ishtar Blueprint', 'bpo', 10, 20, 2)],
}

const FRESH_READ: GatedRoutes = url => (url === `/api${LIBRARY_KEY}` ? { body: FRESH_LIBRARY } : undefined)
const FAILING_READ: GatedRoutes = url => (url === `/api${LIBRARY_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function openTab(): VueWrapper {
  const pinia = createPinia()
  setActivePinia(pinia)
  return mount(BlueprintLibraryTab, {
    global: { plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    names: wrapper.findAll(ROWS).map(row => row.find('.truncate').text()),
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
    loadError: wrapper.find(LOAD_ERROR).exists(),
  }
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

describe('BlueprintLibraryTab kept library', () => {
  it('shows the kept blueprints with the marker and no skeleton while the server is silent, then the fresh ones without the marker', async () => {
    rememberAnswer(LIBRARY_KEY, KEPT_LIBRARY)

    const wrapper = openTab()
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      names: ['Ishtar Blueprint', 'Caracal Blueprint', 'Rifter Blueprint', 'Thorax Blueprint'],
      marker: true,
      skeleton: false,
      loadError: false,
    })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ names: ['Ishtar Blueprint'], marker: false, skeleton: false, loadError: false })
  })

  it('shows the load error without the kept blueprints when the read fails, and keeps nothing for the next visit', async () => {
    rememberAnswer(LIBRARY_KEY, KEPT_LIBRARY)
    const wrapper = openTab()
    await flushPromises()

    await serve(FAILING_READ)

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: false, loadError: true })
    expect(wrapper.get(LOAD_ERROR).text()).toContain('API error: 500')
    expect(recallAnswer(LIBRARY_KEY)).toBeUndefined()
  })

  it('shows the skeleton without the marker on a first visit', async () => {
    const wrapper = openTab()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: true, loadError: false })
  })

  it('shows the skeleton with no empty message and no marker while the kept library has no blueprint, until the fresh read arrives', async () => {
    rememberAnswer(LIBRARY_KEY, { corporationState: 'known', blueprints: [] } satisfies BlueprintLibrary)

    const wrapper = openTab()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: true, loadError: false })
    expect(wrapper.find('[data-testid="blueprints-empty"]').exists()).toBe(false)

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ names: ['Ishtar Blueprint'], marker: false, skeleton: false, loadError: false })
  })

  it('takes the kept library out of the store when the tab closes before the fresh read arrives, and keeps it for the next visit', async () => {
    rememberAnswer(LIBRARY_KEY, KEPT_LIBRARY)
    const wrapper = openTab()
    await flushPromises()
    const store = useBlueprintsStore()
    expect(store.library).toEqual(KEPT_LIBRARY)

    wrapper.unmount()

    expect(store.library).toBeNull()
    expect(store.isShowingKept).toBe(false)
    expect(recallAnswer(LIBRARY_KEY)).toEqual(KEPT_LIBRARY)
  })
})
