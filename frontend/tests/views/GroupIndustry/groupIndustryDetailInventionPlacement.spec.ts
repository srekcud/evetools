import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectFlowActions from '@/components/group-industry/ProjectFlowActions.vue'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupProject } from '@/stores/group-industry/types'
import { bomLine } from '../../components/group-industry/companionFixtures'
import { unavailableMineralPlanOf } from '../../mineralPlanFixtures'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: 'project-hammerhead' }, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-hammerhead'
const PRODUCT_TYPE_ID = 2_205
const MINERAL_PLAN_PATH = `/industry/projects/${PROJECT_ID}/mineral-plan`

const HAMMERHEAD_BATCH: GroupProject = {
  id: PROJECT_ID,
  name: 'Hammerhead batch',
  status: 'in_progress',
  shortLinkCode: 'hammer206',
  containerNames: [],
  ownerCharacterName: 'Aria Solberg',
  ownerCorporationId: 98_000_001,
  membersCount: 1,
  contributionsCount: 0,
  items: [{ typeId: PRODUCT_TYPE_ID, typeName: 'Hammerhead II', meLevel: 10, teLevel: 20, runs: 200 }],
  totalBomValue: 480_000_000,
  fulfillmentPercent: 50,
  approvedContributionValue: 240_000_000,
  brokerFeePercent: 3,
  salesTaxPercent: 3.6,
  lineRentalRatesOverride: null,
  blacklistGroupIds: [],
  blacklistTypeIds: [],
  createdAt: '2026-10-19T12:00:00+00:00',
  myRole: 'member',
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

const INVENTION_LINE: BomItem = bomLine({
  id: 'line-invention',
  typeId: PRODUCT_TYPE_ID,
  typeName: 'Hammerhead II',
  isJob: true,
  jobGroup: 'blueprint',
  activityType: 'invention',
  runs: 59,
  expectedBlueprintCopies: 20.06,
})

function i18n() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

async function mountDetailWithInventionLine(): Promise<VueWrapper> {
  const projectStore = useGroupProjectStore()
  vi.spyOn(projectStore, 'fetchProjectDetail').mockImplementation(async () => {
    projectStore.currentProject = HAMMERHEAD_BATCH
  })
  vi.spyOn(projectStore, 'fetchBom').mockImplementation(async () => {
    projectStore.bomItems = [INVENTION_LINE]
  })
  vi.spyOn(projectStore, 'fetchCockpit').mockResolvedValue(undefined as never)
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [i18n()],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        BomTable: true,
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

function follows(later: Element, earlier: Element): boolean {
  return (earlier.compareDocumentPosition(later) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = { tab: 'bom' }
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => (
    endpoint === MINERAL_PLAN_PATH ? unavailableMineralPlanOf(PROJECT_ID, 'no_mineral') : {}
  ))
})

describe('invention view placement on the project page', () => {
  it('keeps the invention view below the flow the user is reading', async () => {
    const wrapper = await mountDetailWithInventionLine()

    const inventionView = wrapper.find('[data-testid="invention-view"]')
    const flowHeader = wrapper.find('[data-testid="flow-section-header"]')
    const flowActions = wrapper.findComponent(ProjectFlowActions)

    expect([
      inventionView.exists(),
      follows(inventionView.element, flowHeader.element),
      follows(inventionView.element, flowActions.element),
    ]).toEqual([true, true, true])
  })

  it('still shows the flow header once the invention line is there', async () => {
    const wrapper = await mountDetailWithInventionLine()

    expect(wrapper.find('[data-testid="flow-section-header"]').exists()).toBe(true)
  })
})
