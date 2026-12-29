import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import AssetsFilterBar from '@/components/assets/AssetsFilterBar.vue'
import Assets from '@/views/Assets.vue'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { useAuthStore } from '@/stores/auth'
import type { User } from '@/types'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ replace: vi.fn() })) as never,
}))

const PILOT_X = '00000000-0000-4000-8000-0000000000c1'
const PILOT_Y = '00000000-0000-4000-8000-0000000000c2'
const SUMMARY_X = `/api/me/characters/${PILOT_X}/assets/locations`
const SUMMARY_Y = `/api/me/characters/${PILOT_Y}/assets/locations`
const SUMMARY_CORPORATION = '/api/me/corporation/assets/locations'
const MARKER = '[data-testid="assets-reloading"]'

function summary(...locationNames: string[]) {
  return {
    id: 'owner',
    itemCount: 100_000,
    typeCount: locationNames.length,
    systemCount: 1,
    locationCount: locationNames.length,
    lastSyncedAt: '2026-11-13T10:00:00+00:00',
    nextRefreshAt: null,
    locations: locationNames.map((locationName, index) => ({
      locationId: 60_000_000 + index,
      locationType: 'station',
      locationName,
      solarSystemName: 'Jita',
      itemCount: 100_000,
      shipCount: 0,
      divisions: [],
      cachedAt: '2026-11-13T10:00:00+00:00',
    })),
  }
}

function summaryServing(url: string, locationNames: string[]): GatedRoutes {
  return requested => (requested === url ? { body: summary(...locationNames) } : undefined)
}

function summaryFailing(url: string, status: number): GatedRoutes {
  return requested => (requested === url ? { status } : undefined)
}

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

function character(id: string, isMain: boolean) {
  return { id, eveCharacterId: isMain ? 2112000001 : 2112000002, name: isMain ? 'Pilot X' : 'Pilot Y', corporationId: 98000001, corporationName: 'Test Corp', isMain, hasValidToken: true, lastSyncAt: null }
}

async function openPage(): Promise<VueWrapper> {
  current?.unmount()
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  const pinia = createPinia()
  setActivePinia(pinia)
  const authStore = useAuthStore()
  authStore.token = 'token-a'
  authStore.user = {
    id: '00000000-0000-4000-8000-0000000000u1',
    authStatus: 'valid',
    mainCharacter: null,
    characters: [character(PILOT_X, true), character(PILOT_Y, false)],
    corporationId: 98000001,
    corporationName: 'Test Corp',
  } as unknown as User
  current = mount(Assets, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        PatrimoineModuleTabs: true,
        OpenInGameButton: true,
        AssetDistributionChart: true,
        CorpVisibilityPanel: true,
      },
    },
  })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

async function choose(wrapper: VueWrapper, event: 'update:selected-character-id' | 'update:view-mode', value: string): Promise<void> {
  wrapper.findComponent(AssetsFilterBar).vm.$emit(event, value)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    locations: wrapper.findAll('[data-testid="location-group"] h3').map(title => title.text()),
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(LoadingSkeleton).exists(),
  }
}

const WAITING_FIRST_ANSWER = { locations: [], marker: false, skeleton: true }

function kept(...locations: string[]) {
  return { locations, marker: true, skeleton: false }
}

async function visitThenReturn(): Promise<VueWrapper> {
  await openPage()
  await serve(summaryServing(SUMMARY_X, ['Jita Hub']))
  return openPage()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('Assets kept summary', () => {
  it('shows the kept locations of the character before the answer, then the fresh ones without the marker', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(kept('Jita Hub'))

    await serve(summaryServing(SUMMARY_X, ['Amarr Hub']))

    expect(shown(wrapper)).toEqual({ locations: ['Amarr Hub'], marker: false, skeleton: false })
  })

  it('never shows the kept locations of one character for another', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(kept('Jita Hub'))

    await choose(wrapper, 'update:selected-character-id', PILOT_Y)

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
    await serve(summaryServing(SUMMARY_Y, ['Dodixie Hub']))
    await choose(wrapper, 'update:selected-character-id', PILOT_X)
    expect(shown(wrapper)).toEqual(kept('Jita Hub'))
  })

  it('shows the error without the kept locations when the reread fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(kept('Jita Hub'))

    await serve(summaryFailing(SUMMARY_X, 500))

    expect(wrapper.text()).toContain(en.assets.loadFailed)
    expect(shown(wrapper).locations).toEqual([])
    expect(shown(wrapper).marker).toBe(false)
    expect(shown(await openPage())).toEqual(WAITING_FIRST_ANSWER)
  })

  it('shows the kept corporation summary, then forgets it when the server refuses the reread with 403', async () => {
    const first = await openPage()
    await choose(first, 'update:view-mode', 'corporation')
    await serve(summaryServing(SUMMARY_CORPORATION, ['Corp Keep']))
    const wrapper = await openPage()
    await choose(wrapper, 'update:view-mode', 'corporation')
    expect(shown(wrapper)).toEqual(kept('Corp Keep'))

    await serve(summaryFailing(SUMMARY_CORPORATION, 403))

    expect(shown(wrapper).locations).toEqual([])
    const next = await openPage()
    await choose(next, 'update:view-mode', 'corporation')
    expect(shown(next)).toEqual(WAITING_FIRST_ANSWER)
  })
})
