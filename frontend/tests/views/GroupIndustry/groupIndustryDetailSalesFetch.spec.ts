import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SalesTable from '@/components/group-industry/SalesTable.vue'
import SaleSuggestionsPanel from '@/components/group-industry/SaleSuggestionsPanel.vue'
import ContractSaleSuggestions from '@/components/group-industry/ContractSaleSuggestions.vue'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'
import { loadSectionBodies } from './loadSectionBodies'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: 'project-sabre-batch' }, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-sabre-batch'
const SALES_PATH = `/industry/projects/${PROJECT_ID}/sales`
const CONTRACT_SUGGESTIONS_PATH = `/industry/projects/${PROJECT_ID}/contract-suggestions`

const SABRE_BATCH: GroupProject = {
  id: PROJECT_ID,
  name: 'Sabre batch',
  status: 'selling',
  shortLinkCode: 'sabre242',
  containerNames: [],
  ownerCharacterName: 'Aria Solberg',
  ownerCorporationId: 98_000_001,
  membersCount: 3,
  contributionsCount: 0,
  items: [{ typeId: 22_456, typeName: 'Sabre', meLevel: 10, teLevel: 20, runs: 10 }],
  totalBomValue: 480_000_000,
  fulfillmentPercent: 100,
  approvedContributionValue: 480_000_000,
  brokerFeePercent: 3,
  salesTaxPercent: 3.6,
  lineRentalRatesOverride: null,
  blacklistGroupIds: [],
  blacklistTypeIds: [],
  createdAt: '2026-10-19T12:00:00+00:00',
  myRole: 'owner',
  myStatus: 'accepted',
  private: false,
  notes: null,
  acceptsOutsideFavoriteSystem: false,
  excludesInvention: false,
  minimumOutsideSaving: 5,
  maxJobDurationDays: null,
  rawMaterialSafetyMarginPercent: null,
  effectiveRawMaterialSafetyMarginPercent: null,
  fixedRuns: false,
  sellStructureId: null,
  sellStructureName: null,
  planStatus: 'ready',
  planError: null,
  personalUse: false,
  solo: false,
  workStations: {},
  producerCharacterIds: null,
  pendingContributionCount: null,
}

function i18n() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

function salesRequests(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === SALES_PATH).length
}

async function mountDetailOfTheSabreBatch(project: GroupProject = SABRE_BATCH): Promise<VueWrapper> {
  const projectStore = useGroupProjectStore()
  vi.spyOn(projectStore, 'fetchProjectDetail').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchBom').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchCockpit').mockResolvedValue(undefined as never)
  projectStore.currentProject = project
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [i18n()],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        BomTable: true,
        ContainerBanner: true,
        ProjectCourier: true,
        ContributeModal: true,
        ContributionTable: true,
        FinancialSummary: true,
        DistributionTable: true,
        MemberTable: true,
        PendingRequestsTable: true,
        ShareLinkCard: true,
        LoadingSpinner: true,
        ConfirmModal: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

beforeAll(loadSectionBodies)

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === SALES_PATH) return []
    if (endpoint === CONTRACT_SUGGESTIONS_PATH) return { projectId: PROJECT_ID, candidates: [], unreadableCharacters: [] }
    return {}
  })
})

describe('sales of a group project fetched by the detail view', () => {
  it('fetches the sales once when the view opens, for the flow grid, with the sales table not mounted', async () => {
    const wrapper = await mountDetailOfTheSabreBatch()

    expect([wrapper.findComponent(SalesTable).exists(), salesRequests()]).toEqual([false, 1])
  })

  it('lets the sales table fetch the sales once more when the sales section is opened', async () => {
    const wrapper = await mountDetailOfTheSabreBatch()
    const salesToggle = wrapper.find('[data-testid="project-section-toggle-sales"]')
    expect(salesToggle.exists()).toBe(true)
    const requestsBeforeOpening = salesRequests()

    await salesToggle.trigger('click')
    await flushPromises()

    expect([wrapper.findComponent(SalesTable).exists(), salesRequests() - requestsBeforeOpening]).toEqual([true, 1])
  })

  it('shows the sales table and reads the sales when the view opens on the sales section', async () => {
    route.query = { tab: 'sales' }

    const wrapper = await mountDetailOfTheSabreBatch()

    expect(wrapper.findComponent(SalesTable).exists()).toBe(true)
    expect(salesRequests()).toBeGreaterThanOrEqual(1)
  })

  it('lets the sales table fetch the sales of its project when it is shown', async () => {
    mount(SalesTable, {
      props: { projectId: PROJECT_ID, isAdmin: false },
      global: { plugins: [i18n()], stubs: { LoadingSpinner: true, ConfirmModal: true } },
    })
    await flushPromises()

    expect(salesRequests()).toBe(1)
  })

  it('gives an accepted member the recording of sales and the suggestions of his own characters', async () => {
    route.query = { tab: 'sales' }

    const wrapper = await mountDetailOfTheSabreBatch({ ...SABRE_BATCH, myRole: 'member', myStatus: 'accepted' })

    expect([
      wrapper.findComponent(SalesTable).props('canRecord'),
      wrapper.findComponent(SalesTable).props('isAdmin'),
      wrapper.findComponent(SaleSuggestionsPanel).exists(),
      wrapper.findComponent(ContractSaleSuggestions).exists(),
    ]).toEqual([true, false, true, true])
  })

  it('keeps the recording and the suggestions away from a participant who is not accepted', async () => {
    route.query = { tab: 'sales' }

    const wrapper = await mountDetailOfTheSabreBatch({ ...SABRE_BATCH, myRole: 'member', myStatus: 'pending' })

    expect([
      wrapper.findComponent(SalesTable).props('canRecord'),
      wrapper.findComponent(SaleSuggestionsPanel).exists(),
      wrapper.findComponent(ContractSaleSuggestions).exists(),
    ]).toEqual([false, false, false])
  })
})
