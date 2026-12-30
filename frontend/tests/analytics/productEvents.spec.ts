import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Login from '@/views/Login.vue'
import Appraisal from '@/views/Appraisal.vue'
import { apiRequest } from '@/services/api'
import { trackEvent } from '@/analytics/trackEvent'
import { useAppraisalHandoffStore } from '@/stores/appraisalHandoff'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useStructuresStore } from '@/stores/industry/structures'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useLedgerStore } from '@/stores/ledger'
import { useMiningOperationStore } from '@/stores/miningOperation'
import { usePlanetaryStore } from '@/stores/planetary'

vi.mock('@/analytics/trackEvent', () => ({ trackEvent: vi.fn() }))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: { code: 'sso-code' } })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

const i18n = () => createI18n({ legacy: false, locale: 'en', messages: { en } })

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(trackEvent).mockClear()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue({ characters: [], items: [], notFound: [] })
})

function syncRequests(): unknown[] {
  return vi.mocked(trackEvent).mock.calls.filter(([name]) => name === 'manual_sync_requested').map(([, properties]) => properties)
}

describe('Manual sync requests', () => {
  it.each([
    ['mining', () => useLedgerStore().syncMining(30)],
    ['planetary', () => usePlanetaryStore().syncColonies()],
    ['corporation-assets', () => useMiningOperationStore().refreshCorporationAssets()],
    ['corporation-assets', () => useGroupProjectStore().refreshCorporationAssets()],
    ['wallet-transactions', () => useGroupProjectStore().refreshWallet('project-id')],
    ['blueprints', () => useBlueprintsStore().requestRefresh()],
    ['character-skills', () => useStructuresStore().syncCharacterSkills()],
  ])('records the %s sync type', async (syncType, request) => {
    await Promise.resolve(request()).catch(() => undefined)

    expect(syncRequests()).toEqual([{ sync_type: syncType }])
  })
})

describe('Product events', () => {
  it('records a project created in the Industry module', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'project-id' })

    await useGroupProjectStore().createProject({} as never)

    expect(trackEvent).toHaveBeenCalledWith('industry_project_created', {})
  })

  it('records an appraisal run', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === '/shopping-list/appraise') return { items: [], notFound: [], totals: { sellTotal: 0, buyTotal: 0, volume: 0 }, priceError: null, missingVolumeTypeIds: [] }
      return { items: [], notFound: [], totals: { volume: 0 } }
    })
    useAppraisalHandoffStore().send('Tritanium\t10')

    mount(Appraisal, {
      global: {
        plugins: [i18n()],
        stubs: { MainLayout: true, ErrorBanner: true },
        renderStubDefaultSlot: false,
      },
    })
    await flushPromises()

    expect(trackEvent).toHaveBeenCalledWith('appraisal_run', {})
  })

  it('records a completed sign-in on the EVE SSO callback', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => new Response(
      JSON.stringify(url.startsWith('/auth/eve/exchange') ? { token: 'jwt' } : [{ status: 'green' }]),
      { status: 200 },
    )))

    mount(Login, { global: { plugins: [i18n()], stubs: { LegalFooter: true } } })
    await flushPromises()

    expect(trackEvent).toHaveBeenCalledWith('sign_in_completed', {})
    vi.unstubAllGlobals()
  })
})
