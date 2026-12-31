import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Login from '@/views/Login.vue'
import Appraisal from '@/views/Appraisal.vue'
import { apiRequest, ValidationError } from '@/services/api'
import { trackEvent } from '@/analytics/trackEvent'
import { useAppraisalHandoffStore } from '@/stores/appraisalHandoff'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useStructuresStore } from '@/stores/industry/structures'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useLedgerStore } from '@/stores/ledger'
import { useMiningOperationStore } from '@/stores/miningOperation'
import { usePlanetaryStore } from '@/stores/planetary'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useIntelMapStore } from '@/stores/intelMap'
import { useMarketStore } from '@/stores/market'
import { usePlanetaryLayoutsStore } from '@/stores/planetaryLayouts'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'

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

describe('Module product events', () => {
  const eventsNamed = (name: string) => vi.mocked(trackEvent).mock.calls.filter(([recorded]) => recorded === name).map(([, properties]) => properties)

  it('records a purchase recorded on a project line', async () => {
    await useGroupProjectStore().createPurchase('project-id', 'line-id', { transactionId: 'transaction-id' } as never)

    expect(eventsNamed('industry_purchase_recorded')).toEqual([{}])
  })

  it('records a manual sale', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'sale-id' })

    await useGroupDistributionStore().recordSale('project-id', {} as never)

    expect(eventsNamed('industry_sale_recorded')).toEqual([{ source: 'manual' }])
  })

  it('records a sale taken from a wallet transaction', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'sale-id' })

    await useGroupDistributionStore().recordSaleFromWalletTransaction('project-id', {} as never)

    expect(eventsNamed('industry_sale_recorded')).toEqual([{ source: 'wallet_transaction' }])
  })

  it('records one wallet sale event for a batch that recorded sales', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ recorded: [{ id: 'sale-1' }, { id: 'sale-2' }], failures: [] })

    await useGroupDistributionStore().recordSalesFromWalletTransactions('project-id', [])

    expect(eventsNamed('industry_sale_recorded')).toEqual([{ source: 'wallet_transaction' }])
  })

  it('records no sale event for a batch that recorded nothing', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ recorded: [], failures: [{ reason: 'unknown' }] })

    await useGroupDistributionStore().recordSalesFromWalletTransactions('project-id', [])

    expect(eventsNamed('industry_sale_recorded')).toEqual([])
  })

  it('records no sale event when the sale is refused', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('refused'))

    await useGroupDistributionStore().recordSale('project-id', {} as never).catch(() => undefined)

    expect(eventsNamed('industry_sale_recorded')).toEqual([])
  })

  it('records a mining operation created', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'operation-id' })

    await useMiningOperationStore().create({} as never)

    expect(eventsNamed('mining_operation_created')).toEqual([{}])
  })

  it('records no mining operation event when the creation fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('refused'))

    await useMiningOperationStore().create({} as never).catch(() => undefined)

    expect(eventsNamed('mining_operation_created')).toEqual([])
  })

  it('records the Intel companion opened', () => {
    useIntelCompanionStore().open()

    expect(eventsNamed('intel_companion_opened')).toEqual([{}])
  })

  it('records an Intel route computed', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ jumps: [] })

    await useIntelMapStore().loadRoute({ fromSolarSystemId: 1, toSolarSystemId: 2, useBridges: false, avoidSolarSystemIds: [] })

    expect(eventsNamed('intel_route_computed')).toEqual([{}])
  })

  it('records no Intel route event when the route request fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('refused'))

    await useIntelMapStore().loadRoute({ fromSolarSystemId: 1, toSolarSystemId: 2, useBridges: false, avoidSolarSystemIds: [] })

    expect(eventsNamed('intel_route_computed')).toEqual([])
  })

  it('records a PI plan template created', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'template-id' })
    const planner = usePlanetaryPlannerStore()
    planner.productions.push({ typeId: 1, targetPerDay: 1 })

    await planner.saveTemplate('Robotics')

    expect(eventsNamed('pi_plan_template_created')).toEqual([{}])
  })

  it('records no PI plan template event when the save fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('refused'))
    const planner = usePlanetaryPlannerStore()
    planner.productions.push({ typeId: 1, targetPerDay: 1 })

    await planner.saveTemplate('Robotics')

    expect(eventsNamed('pi_plan_template_created')).toEqual([])
  })

  it('records a PI layout imported', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'layout-id' })

    await usePlanetaryLayoutsStore().importLayout('{}')

    expect(eventsNamed('pi_layout_imported')).toEqual([{}])
  })

  it('records no PI layout event when the import is rejected', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new ValidationError({ '@type': 'ConstraintViolationList', status: 422, violations: [{ propertyPath: 'template', message: 'invalid' }], description: '', detail: '' }))

    await usePlanetaryLayoutsStore().importLayout('{}')

    expect(eventsNamed('pi_layout_imported')).toEqual([])
  })

  it('records a market price alert created', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'alert-id' })

    await useMarketStore().createAlert({ typeId: 34, direction: 'below', threshold: 1, priceSource: 'jita' })

    expect(eventsNamed('market_price_alert_created')).toEqual([{}])
  })

  it('records no market price alert event when the creation fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('refused'))

    await useMarketStore().createAlert({ typeId: 34, direction: 'below', threshold: 1, priceSource: 'jita' }).catch(() => undefined)

    expect(eventsNamed('market_price_alert_created')).toEqual([])
  })
})
