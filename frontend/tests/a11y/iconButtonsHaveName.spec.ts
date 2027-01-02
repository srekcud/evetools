import { enableAutoUnmount, flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import CharacterCard from '@/components/characters/CharacterCard.vue'
import EscalationRow from '@/components/escalation/EscalationRow.vue'
import EscalationsTab from '@/components/ledger/EscalationsTab.vue'
import PveTab from '@/components/ledger/PveTab.vue'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import StructureConfig from '@/components/industry/StructureConfig.vue'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { useEscalationStore, type Escalation } from '@/stores/escalation'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'
import type { StructureConfig as StructureConfigRecord } from '@/stores/industry/types'
import { apiRequest } from '@/services/api'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: 'group-project' }, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

type Locale = 'en' | 'fr'

const RAW_TRANSLATION_KEY = /^[a-zA-Z0-9]+(\.[a-zA-Z0-9]+)+$/
const FAR_FUTURE = '2099-01-01T00:00:00+00:00'
const OWNED_CHARACTER_ID = 2112000001
const SECOND_PAGE_ESCALATION_COUNT = 21

const stubbedMainLayout = { MainLayout: { template: '<div><slot /></div>' } }

function i18nFor(locale: Locale) {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

function allButtons(wrapper: VueWrapper): Element[] {
  return Array.from((wrapper.element as Element).querySelectorAll<Element>('button, [role="button"]'))
}

function buttonMatching(wrapper: VueWrapper, matches: (button: DOMWrapper<Element>) => boolean) {
  const button = wrapper.findAll('button').find(matches)
  if (!button) throw new Error('No button matches')
  return button
}

function iconOnlyButtons(wrapper: VueWrapper): Element[] {
  return allButtons(wrapper)
    .filter(button => button.querySelector('svg') !== null && (button.textContent ?? '').trim() === '')
}

function accessibleName(button: Element): string {
  const label = button.getAttribute('aria-label')?.trim()
  if (label) return label
  const labelledBy = button.getAttribute('aria-labelledby')
  if (labelledBy) {
    const root = button.getRootNode() as ParentNode
    return labelledBy
      .split(/\s+/)
      .map(id => root.querySelector(`[id="${id}"]`)?.textContent?.trim() ?? '')
      .join(' ')
      .trim()
  }
  return (button.textContent ?? '').trim()
}

function buttonsWithoutAccessibleName(wrapper: VueWrapper): string[] {
  return allButtons(wrapper)
    .map(button => ({ button, name: accessibleName(button) }))
    .filter(({ name }) => name === '' || RAW_TRANSLATION_KEY.test(name))
    .map(({ button }) => button.outerHTML.slice(0, 600))
}

const STRUCTURE: StructureConfigRecord = {
  id: 'structure',
  name: 'Raitaru in Jita',
  locationId: null,
  solarSystemId: null,
  securityType: 'highsec',
  structureType: 'raitaru',
  rigs: ['Standard Manufacturing Efficiency I'],
  isDefault: false,
  isCorporationStructure: false,
  manufacturingMaterialBonus: 1,
  reactionMaterialBonus: 0,
  manufacturingTimeBonus: 15,
  reactionTimeBonus: 0,
  hullToSpecify: false,
  unrecognisedRigs: [],
  facilityTaxRate: 1,
  createdAt: '2026-10-01T10:00:00+00:00',
}

const PVE_INCOME = {
  period: { from: '2026-09-28', to: '2026-10-28', days: 30 },
  lastSyncAt: '2026-10-28T08:00:00+00:00',
  bounties: { total: 0, count: 0, entries: [] },
  lootSales: { total: 500_000, count: 1, entries: [{ id: 'sale', type: 'loot', description: 'Overseer loot', amount: 500_000, date: '2026-10-27T00:00:00+00:00' }] },
  expenses: { total: 100_000, byType: { fuel: 100_000 } },
  profit: 400_000,
}
const PVE_EXPENSES = [{ id: 'expense', type: 'fuel', description: 'Nitrogen isotopes', amount: 100_000, date: '2026-10-27T00:00:00+00:00' }]
const PVE_SETTINGS = {
  ammoTypes: [{ typeId: 2629, typeName: 'Antimatter Charge S' }],
  lootTypes: [{ typeId: 30747, typeName: 'Overseer Personal Effects' }],
  declinedContractsCount: 1,
  declinedTransactionsCount: 0,
}

function respondToPveRequests() {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string, init?: RequestInit) => {
    if (endpoint.startsWith('/pve/income')) return PVE_INCOME
    if (endpoint.startsWith('/pve/expenses')) return PVE_EXPENSES
    if (endpoint === '/pve/settings') return PVE_SETTINGS
    if (endpoint === '/pve/sync' && init?.method === 'POST') return { status: 'partial', message: 'wallet unavailable' }
    return undefined
  })
}

function respondToStructureRequests() {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === '/industry/structures') return { structures: [STRUCTURE], rigOptions: { manufacturing: [], reaction: [] } }
    if (endpoint === '/industry/corporation-structures') return { structures: [] }
    return {}
  })
}

function escalation(overrides: Partial<Escalation>): Escalation {
  return {
    id: 'escalation',
    characterId: OWNED_CHARACTER_ID,
    characterName: 'Ilyra Castell',
    type: 'Serpentis',
    solarSystemId: 30000142,
    solarSystemName: 'Jita',
    securityStatus: -0.5,
    price: 100,
    visibility: 'perso',
    bmStatus: 'nouveau',
    saleStatus: 'envente',
    notes: null,
    corporationId: 98000001,
    expiresAt: FAR_FUTURE,
    createdAt: '2026-10-28T08:00:00+00:00',
    updatedAt: '2026-10-28T08:00:00+00:00',
    isOwner: true,
    ...overrides,
  }
}

const GROUP_PROJECT: GroupProject = {
  id: 'group-project',
  name: 'Widow run',
  status: 'draft',
  shortLinkCode: 'abc123',
  containerNames: [],
  ownerCharacterName: 'Ilyra Castell',
  ownerCorporationId: 98000001,
  membersCount: 1,
  contributionsCount: 0,
  items: [],
  totalBomValue: 0,
  fulfillmentPercent: 0,
  approvedContributionValue: 0,
  brokerFeePercent: 3,
  salesTaxPercent: 3,
  lineRentalRatesOverride: null,
  blacklistGroupIds: [],
  blacklistTypeIds: [],
  createdAt: '2026-10-24T09:00:00+00:00',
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

interface MountedComponent {
  wrapper: VueWrapper
  expectedIconOnlyButtons: number
}

async function mountCharacterCard(locale: Locale): Promise<MountedComponent> {
  const wrapper = mount(CharacterCard, {
    props: {
      character: {
        id: 'character',
        eveCharacterId: OWNED_CHARACTER_ID,
        name: 'Ilyra Castell',
        corporationId: 98000001,
        corporationName: 'Castell Industries',
        allianceId: null,
        allianceName: null,
        isMain: false,
        hasValidToken: false,
        hasMissingScopes: true,
        lastSyncAt: null,
      },
      wallet: null,
      skillQueue: undefined,
      isLoading: false,
      variant: 'other',
    },
    global: { plugins: [i18nFor(locale)] },
  })
  return { wrapper, expectedIconOnlyButtons: 3 }
}

async function mountEscalationRow(locale: Locale): Promise<MountedComponent> {
  const wrapper = mount(EscalationRow, {
    props: {
      escalation: escalation({}),
      timerInfo: { text: '99h', percent: 80, zone: 'safe' },
      activeVisPopoverId: null,
      timerBarColor: 'bg-emerald-500',
      timerTextColor: 'text-emerald-400',
      priceColorClass: 'text-slate-200',
      priceSubColorClass: 'text-slate-500',
      secStatusColorClass: 'text-red-400',
      visibilityBadgeClasses: 'bg-slate-500/20',
      visibilityLabel: 'Perso',
      visibilityTitle: 'Personal',
      showShareButtons: true,
    },
    global: { plugins: [i18nFor(locale)] },
  })
  return { wrapper, expectedIconOnlyButtons: 4 }
}

async function mountEscalationsTab(locale: Locale): Promise<MountedComponent> {
  const escalationStore = useEscalationStore()
  vi.spyOn(escalationStore, 'fetchEscalations').mockResolvedValue(undefined as never)
  vi.spyOn(escalationStore, 'fetchCorpEscalations').mockResolvedValue(undefined as never)
  escalationStore.escalations = Array.from({ length: SECOND_PAGE_ESCALATION_COUNT }, (_, index) => escalation({ id: `escalation-${index}` }))
  const wrapper = mount(EscalationsTab, {
    global: { plugins: [i18nFor(locale)], stubs: { teleport: true } },
  })
  await flushPromises()
  return { wrapper, expectedIconOnlyButtons: 1 + 3 * 20 + 4 }
}

async function mountPveTab(locale: Locale): Promise<MountedComponent> {
  respondToPveRequests()
  const wrapper = mount(PveTab, {
    props: { selectedDays: 30 },
    global: {
      plugins: [i18nFor(locale)],
      stubs: { teleport: true, PveDashboard: true, IncomeChart: true, ProfitTrendChart: true, ExpenseBreakdownChart: true },
    },
  })
  await flushPromises()
  const messages = locale === 'en' ? en.pve : fr.pve
  await buttonMatching(wrapper, button => button.attributes('title') === messages.syncTooltip).trigger('click')
  await flushPromises()
  await buttonMatching(wrapper, button => button.attributes('title') === messages.configAmmo).trigger('click')
  await buttonMatching(wrapper, button => button.attributes('aria-label') === messages.configLootTypes).trigger('click')
  await flushPromises()
  return { wrapper, expectedIconOnlyButtons: 12 }
}

async function mountNewProjectModal(locale: Locale): Promise<MountedComponent> {
  vi.mocked(apiRequest).mockImplementation(async endpoint => {
    if (endpoint.startsWith('/industry/search')) return { results: [{ typeId: 16227, typeName: 'Ferox', isT2: false }] }
    return undefined
  })
  const wrapper = mount(NewProjectModal, {
    props: { show: true },
    global: { plugins: [i18nFor(locale)], stubs: { teleport: true } },
  })
  const labels = locale === 'en' ? en.groupIndustry.modals.newProject : fr.groupIndustry.modals.newProject
  const clickButton = async (label: string) => buttonMatching(wrapper, button => button.text() === label).trigger('click')
  await clickButton(labels.bulkPaste)
  await wrapper.get('textarea').setValue('Ferox 2 4 x100')
  await clickButton(labels.parseAndAdd)
  await flushPromises()
  return { wrapper, expectedIconOnlyButtons: 2 }
}

async function mountStructureConfig(locale: Locale): Promise<MountedComponent> {
  respondToStructureRequests()
  const wrapper = mount(StructureConfig, {
    global: { plugins: [i18nFor(locale)], stubs: { teleport: true, FavoriteSystemsConfig: true } },
  })
  await flushPromises()
  const editLabel = locale === 'en' ? en.common.actions.edit : fr.common.actions.edit
  await buttonMatching(wrapper, button => button.attributes('aria-label') === editLabel).trigger('click')
  await flushPromises()
  return { wrapper, expectedIconOnlyButtons: 3 }
}

async function mountGroupIndustryDetail(locale: Locale): Promise<MountedComponent> {
  const groupProjectStore = useGroupProjectStore()
  vi.spyOn(groupProjectStore, 'fetchProjectDetail').mockResolvedValue(undefined as never)
  vi.spyOn(groupProjectStore, 'fetchBom').mockResolvedValue(undefined as never)
  vi.spyOn(groupProjectStore, 'fetchCockpit').mockResolvedValue(undefined as never)
  groupProjectStore.currentProject = GROUP_PROJECT
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [i18nFor(locale)],
      stubs: {
        ...stubbedMainLayout,
        teleport: true,
        BomTable: true,
        ContainerBanner: true,
        ProjectCourier: true,
        ContributeModal: true,
        ContributionTable: true,
        SalesTable: true,
        MaterialSourcing: true,
        FinancialSummary: true,
        DistributionTable: true,
        MemberTable: true,
        PendingRequestsTable: true,
        ShareLinkCard: true,
      },
    },
  })
  await flushPromises()
  const editLabel = locale === 'en' ? en.groupIndustry.detail.edit : fr.groupIndustry.detail.edit
  await buttonMatching(wrapper, button => button.attributes('aria-label') === editLabel).trigger('click')
  await flushPromises()
  return { wrapper, expectedIconOnlyButtons: 4 }
}

const COMPONENTS: [string, (locale: Locale) => Promise<MountedComponent>][] = [
  ['CharacterCard', mountCharacterCard],
  ['EscalationRow', mountEscalationRow],
  ['EscalationsTab', mountEscalationsTab],
  ['PveTab', mountPveTab],
  ['NewProjectModal', mountNewProjectModal],
  ['StructureConfig', mountStructureConfig],
  ['GroupIndustryDetail', mountGroupIndustryDetail],
]

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
})

describe('buttons that only contain an icon', () => {
  it('are detected when they have no accessible name', () => {
    const wrapper = mount({ template: '<div><button><svg /></button><button aria-label="Close"><svg /></button><button><svg /> Save</button></div>' })

    expect(buttonsWithoutAccessibleName(wrapper)).toHaveLength(1)
  })

  it.each(COMPONENTS.flatMap(([name, mountComponent]) => (['en', 'fr'] as const).map(locale => [name, locale, mountComponent] as const)))(
    '%s has an accessible name on every button in %s',
    async (_name, locale, mountComponent) => {
      const { wrapper, expectedIconOnlyButtons } = await mountComponent(locale)

      expect(iconOnlyButtons(wrapper)).toHaveLength(expectedIconOnlyButtons)
      expect(buttonsWithoutAccessibleName(wrapper)).toEqual([])
    },
  )
})
