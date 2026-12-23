import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustryWorkshop from '@/components/industry/IndustryWorkshop.vue'
import WorkshopAlertRow from '@/components/industry/WorkshopAlertRow.vue'
import { apiRequest } from '@/services/api'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import type { IndustryAction } from '@/stores/industry/actions'
import { useIndustryStore } from '@/stores/industry'
import { useSyncStore, type SyncProgress } from '@/stores/sync'
import type { SlotTrackerData, StockpileItemStatus, StockpileStatus } from '@/stores/industry/types'
import { industryAction } from '../../industryActionFixtures'
import { present } from '../../present'

const routerPush = vi.fn()
const routerResolve = vi.fn((location: { params: { id: string } }) => ({ href: `/industry/projects/${location.params.id}` }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: routerPush, replace: vi.fn(), resolve: routerResolve })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ACTIONS_ENDPOINT = '/industry/actions'
const SLOTS_ENDPOINT = '/industry/slots'
const PROJECTS_ENDPOINT = '/industry/projects'
const WORKSHOP_PROJECTS_ENDPOINT = '/industry/workshop-projects'
const STOCKPILE_STATUS_ENDPOINT = '/industry/stockpile-status'

const SABRE_PROJECT_ID = '0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1'
const WIDOW_PROJECT_ID = '7e2a9d14-3c5b-4f86-a0d2-91b4c6e8f2b7'
const HECATE_PROJECT_ID = '5d3c8b21-6a47-4e90-b1f2-8c9d0e7a4b63'
const ISHTAR_PROJECT_ID = '2f8a6c40-1b93-4d75-8e2a-7c5b9d0f1e34'

function groupProject(id: string, name: string, status: GroupProjectStatus, typeName: string, createdAt: string): GroupProject {
  return {
    id,
    name,
    status,
    shortLinkCode: `link-${id}`,
    containerNames: [],
    private: true,
    acceptsOutsideFavoriteSystem: false,
    excludesInvention: false,
    minimumOutsideSaving: 500000,
    sellStructureId: null,
    sellStructureName: null,
    notes: null,
    ownerCharacterName: 'Ilyra Castell',
    ownerCorporationId: 98000001,
    membersCount: 1,
    contributionsCount: 0,
    items: [{ typeId: 22436, typeName, meLevel: 10, teLevel: 20, runs: 4 }],
    totalBomValue: null,
    fulfillmentPercent: 0,
    approvedContributionValue: 0,
    brokerFeePercent: null,
    salesTaxPercent: null,
    lineRentalRatesOverride: null,
    blacklistGroupIds: [],
    blacklistTypeIds: [],
    createdAt,
    myRole: 'owner',
    myStatus: 'accepted',
  }
}

const GROUP_PROJECTS = [
  groupProject(WIDOW_PROJECT_ID, 'Widow draft', 'draft', 'Widow', '2026-10-05T10:00:00+00:00'),
  groupProject(HECATE_PROJECT_ID, 'Hecate in progress', 'in_progress', 'Hecate', '2026-10-01T10:00:00+00:00'),
  groupProject(ISHTAR_PROJECT_ID, 'Ishtar completed', 'completed', 'Ishtar', '2026-10-20T10:00:00+00:00'),
  groupProject(SABRE_PROJECT_ID, 'Sabre selling', 'selling', 'Sabre', '2026-10-10T10:00:00+00:00'),
]

const QUEUE: IndustryAction[] = [
  industryAction({ projectId: HECATE_PROJECT_ID, projectName: 'Hecate in progress', code: 'source_material', tab: 'materials', typeId: 34, typeName: 'Tritanium', quantity: 147 }),
]

function stockpileItem(overrides: Partial<StockpileItemStatus> & Pick<StockpileItemStatus, 'typeId' | 'typeName'>): StockpileItemStatus {
  return {
    id: `target-${overrides.typeId}`,
    targetQuantity: 100,
    remainingTargetQuantity: 100,
    stock: 100,
    percent: 100,
    status: 'met',
    unitPrice: null,
    stockValue: null,
    deficit: 0,
    deficitCost: null,
    sourceProductTypeId: null,
    locations: [],
    suggestedProjectRuns: null,
    ...overrides,
  }
}

function stockpileStatus(items: StockpileItemStatus[]): StockpileStatus {
  const emptyStage = { items: [], totalValue: null, healthPercent: 100 }
  return {
    targetCount: items.length,
    stages: {
      raw_material: { ...emptyStage, items },
      intermediate: emptyStage,
      component: emptyStage,
      final_product: emptyStage,
    },
    kpis: { pipelineHealth: 100, totalInvested: null, bottleneck: null, estOutput: { ready: 0, total: 0, readyNames: [] } },
    shoppingList: [],
    importsWithoutPlan: [],
    failedProducts: [],
    missingPriceTypeIds: [],
  }
}

const MEXALLON_CRITICAL_WITHOUT_RECIPE = stockpileItem({
  typeId: 36,
  typeName: 'Mexallon',
  targetQuantity: 10,
  remainingTargetQuantity: 10,
  stock: 2,
  percent: 20,
  status: 'critical',
  deficit: 8,
  deficitCost: 400,
})
const UNPRICED_CRITICAL_WITHOUT_RECIPE = stockpileItem({
  typeId: 57486,
  typeName: 'Unpriced Component',
  stock: 10,
  percent: 10,
  status: 'critical',
  deficit: 90,
  deficitCost: null,
})
const HOBGOBLIN_CRITICAL_WITH_RECIPE = stockpileItem({
  typeId: 2454,
  typeName: 'Hobgoblin II',
  stock: 20,
  percent: 20,
  status: 'critical',
  deficit: 80,
  suggestedProjectRuns: 80,
})
const SCORPION_STOCKED = stockpileItem({ typeId: 640, typeName: 'Scorpion' })

function slotsWithReadyJobAndFreeSlots(): SlotTrackerData {
  const usage = { used: 1, max: 3, percent: 33 }
  return {
    globalKpis: { manufacturing: usage, reaction: { used: 0, max: 0, percent: 0 }, science: { used: 0, max: 0, percent: 0 } },
    characters: [
      {
        characterId: 90000001,
        characterName: 'Ilyra Castell',
        isMain: true,
        slots: { manufacturing: { used: 1, max: 3 }, reaction: { used: 0, max: 0 }, science: { used: 0, max: 0 } },
        skillsUnknown: false,
        jobsStale: false,
        jobs: [
          {
            jobId: 1,
            productTypeId: 22436,
            productTypeName: 'Widow',
            activityType: 'manufacturing',
            runs: 1,
            progress: 100,
            timeLeftSeconds: 0,
            facilityName: null,
            startDate: '2026-11-08T01:00:00+00:00',
            endDate: '2026-11-08T02:00:00+00:00',
            project: null,
          },
        ],
        freeSlots: [],
      },
    ],
    timeline: [],
    skillsMayBeStale: false,
    unknownSkillsCharacterCount: 0,
    jobsSyncedAt: null,
    jobsSyncIntervalSeconds: 1800,
  }
}

function slotsWithoutCharacters(): SlotTrackerData {
  const none = { used: 0, max: 0, percent: 0 }
  return {
    globalKpis: { manufacturing: none, reaction: none, science: none },
    characters: [],
    timeline: [],
    skillsMayBeStale: false,
    unknownSkillsCharacterCount: 0,
    jobsSyncedAt: null,
    jobsSyncIntervalSeconds: 1800,
  }
}

interface Answers {
  actions?: IndustryAction[]
  slots?: SlotTrackerData
  stockpile?: StockpileStatus
  projects?: GroupProject[]
  locale?: 'en' | 'fr'
}

async function mountWorkshop({ actions = QUEUE, slots = slotsWithoutCharacters(), stockpile = stockpileStatus([]), projects = GROUP_PROJECTS, locale = 'en' }: Answers = {}) {
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === ACTIONS_ENDPOINT) return actions
    if (endpoint === SLOTS_ENDPOINT) return slots
    if (endpoint === PROJECTS_ENDPOINT) return projects
    if (endpoint === WORKSHOP_PROJECTS_ENDPOINT) return []
    if (endpoint === STOCKPILE_STATUS_ENDPOINT) return stockpile
    return new Promise(() => {})
  }) as never)
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(IndustryWorkshop, { global: { plugins: [i18n] } })
  await flushPromises()
  return { wrapper, t: i18n.global.t }
}

function queue(wrapper: VueWrapper) {
  return wrapper.get('[data-testid="workshop-action-queue"]')
}

function alertRows(wrapper: VueWrapper) {
  return queue(wrapper).findAll('[data-testid="workshop-alert-row"]')
}

function projectRows(wrapper: VueWrapper) {
  return wrapper.findAll('[data-testid="workshop-project-row"]')
}

function selectedRowText(wrapper: VueWrapper): string | undefined {
  return projectRows(wrapper).find(row => row.attributes('aria-selected') === 'true')?.text()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  routerPush.mockClear()
  vi.mocked(apiRequest).mockReset()
})

describe('IndustryWorkshop now list: alerts merged into the action queue', () => {
  it('shows the ready jobs and the free slots as severity rows of the queue, counted with the actions', async () => {
    const { wrapper } = await mountWorkshop({ slots: slotsWithReadyJobAndFreeSlots() })
    const rows = alertRows(wrapper)

    expect(rows.map(row => row.attributes('data-severity'))).toEqual(['warning', 'info'])
    expect(rows[0].text()).toContain(en.industry.dashboard.alerts.jobsReadyTitle.replace('{count}', '1'))
    expect(rows[1].text()).toContain(en.industry.dashboard.alerts.freeSlotsTitle.replace('{count}', '2'))
    expect(wrapper.get('[data-testid="workshop-action-count"]').text()).toMatch(/\b3\b/)
  })

  it('shows a critical stockpile target without a recipe as a warning row and a missing price as unknown, never as 0', async () => {
    const { wrapper, t } = await mountWorkshop({ stockpile: stockpileStatus([MEXALLON_CRITICAL_WITHOUT_RECIPE, UNPRICED_CRITICAL_WITHOUT_RECIPE, SCORPION_STOCKED]) })
    const rows = alertRows(wrapper)
    const unknownLabel = t('industry.inventionUnknown.label').toLowerCase()

    expect(rows).toHaveLength(2)
    expect(rows.every(row => row.attributes('data-severity') === 'warning')).toBe(true)
    expect(rows[0].text()).toContain('Mexallon')
    expect(rows[0].text()).toContain('400 ISK')
    expect(rows[1].text()).toContain('Unpriced Component')
    expect(rows[1].text().toLowerCase()).toContain(unknownLabel)
    expect(rows[1].text()).not.toMatch(/\b0 ISK/)
  })

  it('does not show twice a critical target that already has a project proposal', async () => {
    const { wrapper } = await mountWorkshop({ stockpile: stockpileStatus([HOBGOBLIN_CRITICAL_WITH_RECIPE]) })

    expect(alertRows(wrapper)).toHaveLength(0)
    expect(queue(wrapper).findAll('[data-testid="workshop-stockpile-row"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="workshop-action-count"]').text()).toMatch(/\b2\b/)
  })

  it('has no separate alerts block and no empty alerts message', async () => {
    const { wrapper } = await mountWorkshop({ slots: slotsWithReadyJobAndFreeSlots() })

    expect(wrapper.text()).not.toContain(en.industry.dashboard.alertsTitle)
    expect(wrapper.text()).not.toContain(en.industry.dashboard.noAlerts)
  })

  it('opens the slots from a ready jobs row and the stockpile from a critical target row', async () => {
    const { wrapper } = await mountWorkshop({ slots: slotsWithReadyJobAndFreeSlots(), stockpile: stockpileStatus([MEXALLON_CRITICAL_WITHOUT_RECIPE]) })
    const rows = alertRows(wrapper)
    const industryStore = useIndustryStore()

    await rows[0].trigger('click')
    const afterReadyJobs = industryStore.navigationIntent
    await rows[1].trigger('click')

    expect(afterReadyJobs).toEqual({ target: 'slots' })
    expect(industryStore.navigationIntent).toEqual({ target: 'stockpile' })
  })

  it('puts the now zone before the summary cards', async () => {
    const { wrapper } = await mountWorkshop()
    const nowZone = queue(wrapper).element
    const firstCard = wrapper.get('[data-testid="workshop-kpi-jobs"]').element

    expect(nowZone.compareDocumentPosition(firstCard) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })
})

describe('WorkshopAlertRow', () => {
  const alert = { id: 'a', severity: 'warning' as const, title: 'Title', description: 'Description' }

  it('is a keyboard reachable button with a chevron and runs its action when it has one', async () => {
    const action = vi.fn()
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
    const wrapper = mount(WorkshopAlertRow, { props: { alert: { ...alert, action } }, global: { plugins: [i18n] } })

    await wrapper.trigger('click')
    await wrapper.trigger('keydown', { key: 'Enter' })

    expect(wrapper.attributes('role')).toBe('button')
    expect(wrapper.attributes('tabindex')).toBe('0')
    expect(wrapper.find('[data-testid="workshop-alert-chevron"]').exists()).toBe(true)
    expect(action).toHaveBeenCalledTimes(2)
  })

  it('has no button role, no tab stop, no pointer and no chevron without an action', () => {
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
    const wrapper = mount(WorkshopAlertRow, { props: { alert }, global: { plugins: [i18n] } })

    expect(wrapper.attributes('role')).toBeUndefined()
    expect(wrapper.attributes('tabindex')).toBeUndefined()
    expect(wrapper.classes()).not.toContain('cursor-pointer')
    expect(wrapper.find('[data-testid="workshop-alert-chevron"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Title')
  })
})

describe('IndustryWorkshop action bar', () => {
  it('offers a single new project button and no second one from the former dashboard', async () => {
    const { wrapper } = await mountWorkshop()
    const newProjectButtons = wrapper.findAll('button').filter(button => [en.industry.workshop.header.newProject, en.industry.dashboard.newProject].includes(button.text()))

    expect(newProjectButtons).toHaveLength(1)
    expect(newProjectButtons[0].attributes('data-testid')).toBe('workshop-link-new-project')
  })

  it('offers the restock button and no view stockpile button while a target is critical', async () => {
    const { wrapper } = await mountWorkshop({ stockpile: stockpileStatus([MEXALLON_CRITICAL_WITHOUT_RECIPE]) })

    await wrapper.get('[data-testid="workshop-restock"]').trigger('click')

    expect(wrapper.find('[data-testid="workshop-view-stockpile"]').exists()).toBe(false)
    expect(useIndustryStore().navigationIntent).toEqual({ target: 'stockpile' })
  })

  it('offers the view stockpile button and no restock button when no target is critical', async () => {
    const { wrapper } = await mountWorkshop({ stockpile: stockpileStatus([SCORPION_STOCKED]) })

    await wrapper.get('[data-testid="workshop-view-stockpile"]').trigger('click')

    expect(wrapper.find('[data-testid="workshop-restock"]').exists()).toBe(false)
    expect(useIndustryStore().navigationIntent).toEqual({ target: 'stockpile' })
  })

  it('keeps the profit scan shortcut', async () => {
    const { wrapper } = await mountWorkshop()

    await wrapper.get('[data-testid="workshop-scan-profits"]').trigger('click')

    expect(useIndustryStore().navigationIntent).toEqual({ target: 'batch' })
  })

  it('no longer links to the industry revenue through the legacy balance route', async () => {
    const { wrapper } = await mountWorkshop()

    expect(wrapper.find('[data-testid="workshop-link-revenue"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain(en.industry.workshop.header.revenue)
  })
})

describe('IndustryWorkshop projects in progress', () => {
  it('lists only the projects not completed and counts them in the filters', async () => {
    const { wrapper } = await mountWorkshop()

    expect(projectRows(wrapper)).toHaveLength(3)
    expect(wrapper.text()).not.toContain('Ishtar completed')
    expect(wrapper.get('[data-testid="workshop-filter-all"]').text()).toMatch(/\b3\b/)
  })

  it('links to the projects page and to the to do page for the view by place', async () => {
    const { wrapper } = await mountWorkshop()

    await wrapper.get('[data-testid="workshop-link-projects"]').trigger('click')
    await wrapper.get('[data-testid="workshop-link-todo"]').trigger('click')

    expect(routerPush.mock.calls).toEqual([[{ name: 'industry-projects' }], [{ name: 'industry-todo' }]])
  })

  it('does not change the panel when a row is only hovered', async () => {
    const { wrapper } = await mountWorkshop()
    const rows = projectRows(wrapper)
    const before = selectedRowText(wrapper)

    await rows[2].trigger('mouseenter')
    await rows[2].trigger('mouseover')

    expect(selectedRowText(wrapper)).toBe(before)
    expect(routerPush).not.toHaveBeenCalled()
  })

  it('selects a row on click and on keyboard focus without leaving the workshop', async () => {
    const { wrapper } = await mountWorkshop()
    const rows = projectRows(wrapper)

    await rows[2].trigger('click')
    const afterClick = selectedRowText(wrapper)
    await rows[1].trigger('focus')

    expect(afterClick).toBe(rows[2].text())
    expect(selectedRowText(wrapper)).toBe(rows[1].text())
    expect(routerPush).not.toHaveBeenCalled()
  })

  it('opens the project cockpit on double click and on enter', async () => {
    const { wrapper } = await mountWorkshop()
    const rows = projectRows(wrapper)

    await rows[2].trigger('dblclick')
    await rows[0].trigger('keydown', { key: 'Enter' })

    expect(routerPush.mock.calls.map(([location]) => location.params.id)).toEqual([HECATE_PROJECT_ID, SABRE_PROJECT_ID])
  })

  it('keeps the new tab shortcuts on ctrl click, cmd click and middle click', async () => {
    const openWindow = vi.spyOn(window, 'open').mockReturnValue(null)
    const { wrapper } = await mountWorkshop()
    const hecateRow = present(projectRows(wrapper)[2])

    await hecateRow.trigger('click', { ctrlKey: true })
    await hecateRow.trigger('click', { metaKey: true })
    await hecateRow.trigger('auxclick', { button: 1 })

    expect(openWindow).toHaveBeenCalledTimes(3)
    expect(routerPush).not.toHaveBeenCalled()
    openWindow.mockRestore()
  })
})

describe('IndustryWorkshop on jobs sync events', () => {
  const JOBS_SYNC_END: SyncProgress = {
    syncType: 'industry-jobs',
    status: 'completed',
    progress: 100,
    message: '4 active jobs, 3 ready to deliver',
    data: { total: 9, active: 4, ready: 3 },
    timestamp: '2026-10-29T12:00:05+00:00',
  }
  const JOBS_SYNC_ERROR: SyncProgress = {
    syncType: 'industry-jobs',
    status: 'error',
    progress: null,
    message: 'boom A',
    data: null,
    timestamp: '2026-10-29T12:00:13+00:00',
  }

  it('reloads the slots on a jobs sync end and shows no banner on a jobs sync error', async () => {
    const { wrapper } = await mountWorkshop()
    const slotsRequests = () => vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === SLOTS_ENDPOINT).length
    const syncStore = useSyncStore()

    syncStore.syncStatus = { ...syncStore.syncStatus, [JOBS_SYNC_END.syncType]: JOBS_SYNC_END }
    await flushPromises()
    syncStore.syncStatus = { ...syncStore.syncStatus, [JOBS_SYNC_ERROR.syncType]: JOBS_SYNC_ERROR }
    await flushPromises()

    expect(slotsRequests()).toBe(2)
    expect(wrapper.text()).not.toContain('boom A')
  })
})
