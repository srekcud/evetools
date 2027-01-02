import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { apiRequest } from '@/services/api'
import { isMultiStation } from '@/views/GroupIndustry/transportSection'
import type {
  BomItem,
  Distribution,
  GroupMember,
  GroupMemberRole,
  GroupProject,
  GroupProjectStatus,
  GroupSale,
  PlacedAction,
  ProjectCockpit,
  ProjectInventionProduct,
  ProjectMaterialSourcing,
  ProjectMineralPlan,
  ProjectPriceAlert,
  ProjectPlanning,
  ProjectSellOrder,
  ProjectTransportLegs,
  SellForecast,
  TypeStationQuantities,
} from '@/stores/group-industry/types'
import type { TestLocale } from '../../localeTexts'
import { projectMaterialSourcing } from '../../materialSourcingRows'
import { projectSettlement } from '../../components/group-industry/projectSettlementFixtures'
import { unavailableMineralPlanOf } from '../../mineralPlanFixtures'
import { projectPlanning } from '../../projectPlanningData'
import { BOM_LINE_DEFAULTS } from '../../bomLineDefaults'

export const PROJECT_ID = 'project-nyx-batch'
export const PROJECT_PATH = `/industry/projects/${PROJECT_ID}`
export const COCKPIT_PATH = `${PROJECT_PATH}/cockpit`
export const STATION_QUANTITIES_PATH = `${PROJECT_PATH}/station-quantities`
export const PLACE_ACTIONS_PATH = `${PROJECT_PATH}/place-actions`
export const SALES_PATH = `${PROJECT_PATH}/sales`
export const SELL_FORECAST_PATH = `${PROJECT_PATH}/sell-forecast`
export const DISTRIBUTION_PATH = `${PROJECT_PATH}/distribution`
export const PLANNING_PATH = `${PROJECT_PATH}/planning`
export const TRANSPORT_LEGS_PATH = `${PROJECT_PATH}/transport-legs`
export const MINERAL_PLAN_PATH = `${PROJECT_PATH}/mineral-plan`
export const MATERIAL_SOURCING_PATH = `${PROJECT_PATH}/material-sourcing`
export const FLOW_PLAN_READS_PATH = `${PROJECT_PATH}/plan-reads?parts=stationQuantities,transportLegs`
export const COCKPIT_RAIL = '[data-testid="cockpit-rail"]'
export const NEXT_ACTION_CARD = '[data-testid="next-action-card"]'
export const TAB_BAR_BUTTON = '[data-testid^="project-tab-"]'

export const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({
  params: { id: PROJECT_ID },
  query: {},
})

export function sectionSelector(key: string): string {
  return `[data-testid="project-section-${key}"]`
}

export function sectionToggleSelector(key: string): string {
  return `[data-testid="project-section-toggle-${key}"]`
}

export function isSectionOpen(wrapper: VueWrapper, key: string): boolean {
  const section = wrapper.find(sectionSelector(key))
  return section.exists() && (section.element as HTMLDetailsElement).open
}

export function nyxProject(status: GroupProjectStatus, myRole: GroupMemberRole = 'owner', overrides: Partial<GroupProject> = {}): GroupProject {
  return {
    id: PROJECT_ID,
    name: 'Nyx batch',
    status,
    shortLinkCode: 'nyx731',
    containerNames: [],
    ownerCharacterName: 'Selene Vance',
    ownerCorporationId: 98_000_007,
    membersCount: 1,
    contributionsCount: 0,
    items: [{ typeId: 23_913, typeName: 'Nyx', meLevel: 8, teLevel: 16, runs: 2 }],
    totalBomValue: 41_000_000_000,
    fulfillmentPercent: 40,
    approvedContributionValue: 16_400_000_000,
    brokerFeePercent: 2.8,
    salesTaxPercent: 3.4,
    lineRentalRatesOverride: null,
    blacklistGroupIds: [],
    blacklistTypeIds: [],
    createdAt: '2026-11-02T08:30:00+00:00',
    myRole,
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
    ...overrides,
  }
}

export function bomLine(overrides: Partial<BomItem> & Pick<BomItem, 'id' | 'typeId' | 'typeName'>): BomItem {
  return {
    ...BOM_LINE_DEFAULTS,
    requiredQuantity: 1000,
    fulfilledQuantity: 0,
    remainingQuantity: 1000,
    fulfillmentPercent: 0,
    estimatedPrice: 5,
    estimatedTotal: 5000,
    isJob: false,
    jobGroup: null,
    activityType: null,
    parentTypeId: null,
    meLevel: null,
    teLevel: null,
    runs: null,
    isFulfilled: false,
    jobMatches: [],
    matchedRuns: 0,
    purchases: [],
    purchasedQuantity: 0,
    reservations: [],
    pendingContributions: [],
    reservedQuantity: 0,
    freeQuantity: 0,
    ...overrides,
  }
}

export function cockpitOf(status: GroupProjectStatus, priceAlert: ProjectPriceAlert | null = null, undercutOrders: ProjectSellOrder[] = [], purchasesToDeliverCount = 0): ProjectCockpit {
  return { projectId: PROJECT_ID, status, purchasesToDeliverCount, purchasesToDeliverUnknownCount: 0, priceAlert, undercutOrders }
}

export type CockpitAnswers = {
  project: GroupProject
  bom?: BomItem[]
  cockpit?: ProjectCockpit
  cockpitFailure?: string
  members?: GroupMember[] | Error | Promise<GroupMember[]>
  distribution?: unknown
  sellForecast?: SellForecast | Error
  invention?: ProjectInventionProduct[] | Error | Promise<ProjectInventionProduct[]>
  stationQuantities?: TypeStationQuantities[]
  placeActions?: PlacedAction[]
  sales?: GroupSale[]
  planning?: ProjectPlanning
  transportLegs?: ProjectTransportLegs | Error
  mineralPlan?: ProjectMineralPlan | Error
  materialSourcing?: ProjectMaterialSourcing | Error
}

export const NYX_INVENTION_PRODUCTS: ProjectInventionProduct[] = [{
  typeId: 23_913,
  typeName: 'Nyx',
  runs: 2,
  me: 2,
  te: 4,
  selectedDecryptorTypeId: null,
  planningFallback: 'none',
  ignoredEfficiency: null,
  invention: {
    baseProbability: 0.34,
    unknownReason: null,
    datacores: [],
    datacoresCostPerAttempt: null,
    inventor: null,
    options: [],
  },
}]

export const NYX_DISTRIBUTION: Distribution = {
  id: 'distribution-nyx-batch',
  totalRevenue: 0,
  brokerFee: null,
  salesTax: null,
  netRevenue: null,
  totalProjectCost: null,
  marginPercent: null,
  awaitingSales: true,
  unsoldProducts: [],
  projectedMarginPercent: null,
  members: [],
  marketRevenue: 0,
  contractRevenue: 0,
  contractFees: null,
  committedCost: null,
  unmatchedSales: [],
  breakEvenPerUnit: null,
  breakEvenUnknownReason: null,
  costPerUnit: null,
  costPerUnitUnknownReason: null,
  surplusStored: false,
  storedSurplusValue: null,
  unclaimedStockLines: [],
}

export function answerApi({ project, bom = [], cockpit, cockpitFailure, members = [], distribution = NYX_DISTRIBUTION, invention = NYX_INVENTION_PRODUCTS, stationQuantities = [], placeActions = [], sales = [], sellForecast, planning = projectPlanning({ id: PROJECT_ID, lanesShown: false }), transportLegs, mineralPlan = unavailableMineralPlanOf(PROJECT_ID, 'no_mineral'), materialSourcing = projectMaterialSourcing(PROJECT_ID, []) }: CockpitAnswers): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string, options?: RequestInit) => {
    if (options?.method === 'PATCH') return { ...project, ...JSON.parse(String(options.body)) }
    if (endpoint === PROJECT_PATH) return project
    if (endpoint === `${PROJECT_PATH}/bom`) return bom
    if (endpoint === STATION_QUANTITIES_PATH) return stationQuantities
    if (endpoint === FLOW_PLAN_READS_PATH) {
      if (transportLegs instanceof Error) throw transportLegs
      return { id: PROJECT_ID, workStations: null, sourcingDecisions: null, stationQuantities, transportLegs: isMultiStation(stationQuantities) ? transportLegs ?? [] : null, errors: {} }
    }
    if (endpoint === PLACE_ACTIONS_PATH) return placeActions
    if (endpoint === SALES_PATH) return sales
    if (endpoint === SELL_FORECAST_PATH && sellForecast !== undefined) {
      if (sellForecast instanceof Error) throw sellForecast
      return sellForecast
    }
    if (endpoint === PLANNING_PATH) return planning
    if (endpoint === TRANSPORT_LEGS_PATH && transportLegs !== undefined) {
      if (transportLegs instanceof Error) throw transportLegs
      return transportLegs
    }
    if (/^\/industry\/projects\/[^/]+\/mineral-plan$/.test(endpoint.split('?')[0])) {
      if (mineralPlan instanceof Error) throw mineralPlan
      return mineralPlan
    }
    if (endpoint === MATERIAL_SOURCING_PATH) {
      if (materialSourcing instanceof Error) throw materialSourcing
      return materialSourcing
    }
    if (endpoint === `${PROJECT_PATH}/settlement`) return projectSettlement()
    if (endpoint === `${PROJECT_PATH}/distribution`) {
      if (distribution instanceof Error) throw distribution
      return distribution instanceof Promise ? distribution : structuredClone(distribution)
    }
    if (endpoint === `${PROJECT_PATH}/members`) {
      if (members instanceof Error) throw members
      return members
    }
    if (endpoint.split('?')[0] === `${PROJECT_PATH}/invention`) {
      if (invention instanceof Error) throw invention
      return { id: 'invention-nyx-batch', appliedInventor: null, products: await invention }
    }
    if (endpoint === COCKPIT_PATH) {
      if (cockpitFailure !== undefined) throw new Error(cockpitFailure)
      return cockpit
    }
    return []
  })
}

export function callsTo(endpoint: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([calledEndpoint]) => calledEndpoint === endpoint).length
}

export function sentPatchBodies(): unknown[] {
  return vi.mocked(apiRequest).mock.calls
    .filter(([endpoint, options]) => endpoint === PROJECT_PATH && options?.method === 'PATCH')
    .map(([, options]) => JSON.parse(String(options?.body)))
}

export async function mountCockpitDetail(answers: CockpitAnswers, locale: TestLocale = 'en', beforeMount: () => void = () => undefined): Promise<VueWrapper> {
  answerApi(answers)
  beforeMount()
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        BomTable: true,
        ContainerBanner: true,
        ProjectCourier: true,
        ContributeModal: true,
        ContributionTable: true,
        SalesTable: true,
        SaleSuggestionsPanel: true,
        ContractSaleSuggestions: true,
        ProjectSurplus: true,
        ProjectResearch: true,
        ProjectStructureHealth: true,
        SellForecastCard: true,
        FinancialSummary: true,
        DistributionTable: true,
        MemberTable: true,
        PendingRequestsTable: true,
        ShareLinkCard: true,
        LoadingSpinner: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

export function normalized(text: string): string {
  return text.replace(/\s+/g, ' ').trim()
}

export function textOf(wrapper: VueWrapper, selector: string): string {
  const found = wrapper.find(selector)
  return found.exists() ? normalized(found.text()) : ''
}

export function attributeOf(wrapper: VueWrapper, selector: string, attribute: string): string | undefined {
  const found = wrapper.find(selector)
  return found.exists() ? found.attributes(attribute) : undefined
}
