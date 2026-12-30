import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import IndustryWorkshop from '@/components/industry/IndustryWorkshop.vue'
import { apiRequest } from '@/services/api'
import { useIndustryWorkshopProjectsStore } from '@/stores/industry/workshopProjects'
import { useSyncStore } from '@/stores/sync'
import { slotTrackerWithoutCharacters } from '../../industrySlotsFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const WORKSHOP_PROJECTS_ENDPOINT = '/industry/workshop-projects'
const NYX_PROJECT_ID = '0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1'

function workshopProjectsReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === WORKSHOP_PROJECTS_ENDPOINT).length
}

function jobDelivered(second: string) {
  return {
    syncType: 'industry-project',
    status: 'notification' as never,
    progress: null,
    message: 'Nyx job delivered',
    data: { projectId: NYX_PROJECT_ID },
    timestamp: `2026-12-30T10:00:${second}+00:00`,
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === '/industry/actions' || endpoint === '/industry/projects' || endpoint === WORKSHOP_PROJECTS_ENDPOINT) return []
    if (endpoint === '/industry/slots') return slotTrackerWithoutCharacters([], null)
    return new Promise(() => {})
  }) as never)
  setActivePinia(createPinia())
})

describe('IndustryWorkshop after job synchronisations', () => {
  it('reads the workshop projects once when it is opened after a missed synchronisation, and once more for each synchronisation while it is shown', async () => {
    useIndustryWorkshopProjectsStore()
    const syncStore = useSyncStore()
    syncStore.syncStatus['industry-project'] = jobDelivered('01')
    await flushPromises()
    const readsBeforeOpening = workshopProjectsReads()

    mount(IndustryWorkshop, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] } })
    await flushPromises()
    const readsAfterOpening = workshopProjectsReads()
    syncStore.syncStatus['industry-project'] = jobDelivered('02')
    await flushPromises()

    expect({ readsBeforeOpening, readsAfterOpening, readsAfterSynchronisationWhileShown: workshopProjectsReads() }).toEqual({
      readsBeforeOpening: 0,
      readsAfterOpening: 1,
      readsAfterSynchronisationWhileShown: 2,
    })
  })
})
