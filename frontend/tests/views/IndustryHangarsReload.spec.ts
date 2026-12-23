import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import fr from '@/i18n/locales/fr.json'
import IndustryHangars from '@/views/IndustryHangars.vue'
import { useAuthStore } from '@/stores/auth'
import type { CorpAssetVisibility, User } from '@/types'
import { deferred } from '../deferred'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

const HELM_ID = '0199a1f0-0000-7000-8000-000000571099'
const SALVAGE_DIVISION = 4
const REFINERY_DIVISION = 5
const DRONES_DIVISION = 6
const ROWS = '[data-testid^="hangars-division-"]'
const BUSY = '[aria-busy="true"]'

function directorVisibility(): CorpAssetVisibility {
  return {
    visibleDivisions: [REFINERY_DIVISION],
    restrictedDivisions: { [SALVAGE_DIVISION]: [{ id: HELM_ID, name: 'Helm Pilot' }] },
    shareBlueprintsOfHiddenDivisions: false,
    accessibleDivisions: [REFINERY_DIVISION],
    players: [{ id: HELM_ID, name: 'Helm Pilot' }],
    directorConnected: true,
    allDivisions: { [SALVAGE_DIVISION]: 'Salvage', [REFINERY_DIVISION]: 'Refinery', [DRONES_DIVISION]: 'Drones' },
    isDirector: true,
    configuredByName: 'Test Director',
    updatedAt: '2026-11-07T20:00:00+00:00',
  }
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('IndustryHangars reload', () => {
  it('keeps the divisions table under a busy veil while the visibility reloads after a save', async () => {
    const reloadAnswer = deferred<Response>()
    let visibilityReads = 0
    vi.stubGlobal('fetch', vi.fn((_input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT') {
        return Promise.resolve(new Response('{}', { status: 200 }))
      }
      visibilityReads += 1
      return visibilityReads === 1
        ? Promise.resolve(new Response(JSON.stringify(directorVisibility()), { status: 200 }))
        : reloadAnswer.promise
    }))
    const pinia = createPinia()
    setActivePinia(pinia)
    const authStore = useAuthStore()
    authStore.token = 'test-token'
    authStore.user = { id: 'user-1', authStatus: 'valid', mainCharacter: null, characters: [], corporationId: 98_000_003, corporationName: 'Hangar Corp' } as User
    const wrapper = mount(IndustryHangars, {
      global: {
        plugins: [pinia, createI18n({ legacy: false, locale: 'fr', messages: { fr } })],
        stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, IndustryPageBreadcrumb: true },
      },
    })
    await flushPromises()
    expect(wrapper.find(BUSY).exists()).toBe(false)

    await wrapper.get('[data-testid="visibility-panel-toggle"]').trigger('click')
    await wrapper.get(`[data-testid="division-${DRONES_DIVISION}-mode-all"]`).trigger('click')
    await wrapper.get('[data-testid="save"]').trigger('click')
    await flushPromises()

    expect(visibilityReads).toBe(2)
    expect(wrapper.findAll(ROWS)).toHaveLength(3)
    expect(wrapper.get(BUSY).find(ROWS).exists()).toBe(true)

    reloadAnswer.resolve(new Response(JSON.stringify(directorVisibility()), { status: 200 }))
    await flushPromises()

    expect(wrapper.findAll(ROWS)).toHaveLength(3)
    expect(wrapper.find(BUSY).exists()).toBe(false)
  })
})
