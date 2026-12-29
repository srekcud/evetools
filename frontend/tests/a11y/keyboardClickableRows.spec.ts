import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MarketResultsTable from '@/components/market/MarketResultsTable.vue'
import PiProductionTable from '@/components/planetary/PiProductionTable.vue'
import BatchScanTab from '@/components/industry/BatchScanTab.vue'
import MiningEntriesTable from '@/components/ledger/MiningEntriesTable.vue'
import ProjectSetupSourcing from '@/components/group-industry/ProjectSetupSourcing.vue'
import ProjectSetupStepBar from '@/components/group-industry/ProjectSetupStepBar.vue'
import DistributionTable from '@/components/group-industry/DistributionTable.vue'
import InventionOptionsPanel from '@/components/industry/profit/InventionOptionsPanel.vue'
import ProjectsOverviewTable from '@/components/group-industry/ProjectsOverviewTable.vue'
import { apiRequest } from '@/services/api'
import { useIndustryStore } from '@/stores/industry'
import { useScannerStore } from '@/stores/industry/scanner'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { BatchScanItem, ProfitMarginInventionOption } from '@/stores/industry/types'
import type { ProductionTier } from '@/stores/planetary'
import type { Distribution, GroupProject, MemberDistribution } from '@/stores/group-industry/types'
import { COMPONENT_TYPE_ID, REACTION_TYPE_ID, sourcingDecisions, STATION_NAMES } from '../projectSetupFixtures'
import { ASTRAHUS_STRUCTURE_ID, miningEntry } from '../components/ledger/miningLedgerHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const EmptyView = { render: () => null }

function i18nPlugin() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

function routerWith(path: string, name: string) {
  return createRouter({ history: createMemoryHistory(), routes: [{ path, name, component: EmptyView }, { path: '/market', name: 'market', component: EmptyView }] })
}

enableAutoUnmount(afterEach)

describe('MarketResultsTable', () => {
  const ITEM = { typeId: 34, typeName: 'Tritanium', jitaSell: 5, jitaBuy: 4, change30d: 1 }

  function mountResults(): VueWrapper {
    setActivePinia(createPinia())
    return mount(MarketResultsTable, { props: { items: [ITEM] }, global: { plugins: [i18nPlugin()], stubs: { OpenInGameButton: true } } })
  }

  it('selects the type once when its name button is activated', async () => {
    const wrapper = mountResults()

    await wrapper.find('tbody tr').findAll('button').find(button => button.text() === 'Tritanium')?.trigger('click')

    expect(wrapper.emitted('select')).toEqual([[34]])
  })

  it('still selects the type from a click on the row', async () => {
    const wrapper = mountResults()

    await wrapper.find('tbody tr').trigger('click')

    expect(wrapper.emitted('select')).toEqual([[34]])
  })
})

describe('PiProductionTable', () => {
  const TIER: ProductionTier = {
    tier: 'P2',
    dailyIskValue: 4_200_000,
    items: [{ typeId: 9832, typeName: 'Coolant', dailyQuantity: 40, dailyConsumedInternally: 0, dailySellableQuantity: 40, unitPrice: 3_100, dailyIskValue: 124_000, inputs: [] }],
  }
  const MARKET_LINK = '[data-testid="pi-product-market-link"]'

  function mountProduction(): VueWrapper {
    setActivePinia(createPinia())
    return mount(PiProductionTable, {
      global: { plugins: [i18nPlugin(), routerWith('/x', 'x')], stubs: { OpenInGameButton: true } },
      props: { production: [TIER], totalDailyIsk: 4_200_000 },
    })
  }

  it('opens and closes a tier from a button that announces its state', async () => {
    const wrapper = mountProduction()
    const toggle = wrapper.find('tbody tr button[aria-expanded]')

    const before = [toggle.attributes('aria-expanded'), wrapper.find(MARKET_LINK).exists()]
    await toggle.trigger('click')
    const opened = [toggle.attributes('aria-expanded'), wrapper.find(MARKET_LINK).exists()]
    await toggle.trigger('click')
    const closed = [toggle.attributes('aria-expanded'), wrapper.find(MARKET_LINK).exists()]

    expect({ before, opened, closed }).toEqual({
      before: ['false', false],
      opened: ['true', true],
      closed: ['false', false],
    })
  })

  it('still opens a tier from a click on the row', async () => {
    const wrapper = mountProduction()

    await wrapper.find('tbody tr').trigger('click')

    expect(wrapper.find(MARKET_LINK).exists()).toBe(true)
  })
})

describe('BatchScanTab', () => {
  function scanItem(typeId: number, typeName: string, marginPercent: number, iskPerDay: number): BatchScanItem {
    return {
      contractSales: null,
      typeId, typeName, groupName: 'Frigate', categoryLabel: 'T1 Ships', marginPercent, profitPerUnit: 600_000, dailyVolume: 120, iskPerDay,
      materialCost: 4_000_000, importCost: 2_450, exportCost: 0, sellPrice: 5_000_000, meUsed: 10, teUsed: 20, activityType: 'manufacturing', isFactionBlueprint: false,
      bpcCostPerRun: null, hasAllSkills: true, missingSkillCount: 0, unknownSkillCount: 0, unknownReason: null, unknownReasonStructureId: null, missingPriceTypeIds: [],
    }
  }

  async function mountScanner(): Promise<VueWrapper> {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) =>
      endpoint === '/me/settings' ? { preferredMarketStructureId: null, preferredMarketStructureName: null, marketStructures: [] } : [],
    )
    useScannerStore().scanResults = [scanItem(24698, 'Drake', 10, 90_000_000), scanItem(587, 'Rifter', 20, 70_000_000)]
    useIndustryStore().navigationIntent = null
    const wrapper = mount(BatchScanTab, { global: { plugins: [i18nPlugin()], stubs: { ProductionCalculator: true } } })
    await flushPromises()
    return wrapper
  }

  it('opens the margins of a type from a button on its name', async () => {
    const wrapper = await mountScanner()

    await wrapper.find('tbody tr').findAll('button').find(button => button.text() === 'Drake')?.trigger('click')

    expect(useIndustryStore().navigationIntent).toEqual({ target: 'margins', typeId: 24698 })
  })

  it('still opens the margins from a click on the row', async () => {
    const wrapper = await mountScanner()

    await wrapper.findAll('tbody tr')[1].trigger('click')

    expect(useIndustryStore().navigationIntent).toEqual({ target: 'margins', typeId: 587 })
  })

  it('sorts from a button in each sortable header and announces the sort direction', async () => {
    const wrapper = await mountScanner()
    const header = () => wrapper.findAll('thead th').find(th => th.text().startsWith(en.industry.scanner.batch.marginPercent))!

    const initial = [header().attributes('aria-sort'), wrapper.find('thead th[aria-sort="descending"]').text()]
    await header().find('button').trigger('click')
    const afterFirst = header().attributes('aria-sort')
    await header().find('button').trigger('click')
    const afterSecond = header().attributes('aria-sort')

    expect({ initial, afterFirst, afterSecond }).toEqual({
      initial: ['none', en.industry.scanner.batch.estIskDay],
      afterFirst: 'descending',
      afterSecond: 'ascending',
    })
  })
})

describe('MiningEntriesTable status button', () => {
  const ENTRY = miningEntry({ id: 'veldspar-entry', usage: 'sold' })
  const CHANGE_STATUS_LABEL = `${en.ledger.mining.changeStatus}: ${en.ledger.mining.usage.sold}`
  const FIRST_BULK_ACTION = '[data-testid="mining-bulk-sold"]'
  const SELECTED_BAR = '.sticky'

  function mountLedger(): VueWrapper {
    setActivePinia(createPinia())
    return mount(MiningEntriesTable, {
      attachTo: document.body,
      props: { entries: [ENTRY], selectedStructureId: ASTRAHUS_STRUCTURE_ID, selectedStructureName: 'Astrahus' },
      global: { plugins: [i18nPlugin()] },
    })
  }

  const isSelected = (wrapper: VueWrapper) => (wrapper.find('tbody input[type="checkbox"]').element as HTMLInputElement).checked

  it('selects the entry once from a status button named after the action and the current status', async () => {
    const wrapper = mountLedger()
    const status = wrapper.find('tbody tr button[data-testid="mining-entry-status"]')

    const before = [status.text(), status.attributes('aria-label'), isSelected(wrapper), wrapper.find(SELECTED_BAR).exists()]
    await status.trigger('click')

    expect({ before, after: [isSelected(wrapper), wrapper.find(SELECTED_BAR).exists()] }).toEqual({
      before: [en.ledger.mining.usage.sold, CHANGE_STATUS_LABEL, false, false],
      after: [true, true],
    })
  })

  it('moves the focus to the first usage action when the status button is activated from the keyboard', async () => {
    const wrapper = mountLedger()

    await wrapper.find('tbody tr button[data-testid="mining-entry-status"]').trigger('click', { detail: 0 })
    await nextTick()

    expect(document.activeElement).toBe(wrapper.find(FIRST_BULK_ACTION).element)
  })

  it('leaves the focus on the status button after a mouse click', async () => {
    const wrapper = mountLedger()
    const status = wrapper.find('tbody tr button[data-testid="mining-entry-status"]')
    ;(status.element as HTMLElement).focus()

    await status.trigger('click', { detail: 1 })
    await nextTick()

    expect(document.activeElement).toBe(status.element)
  })

  it('still selects the entry from a click on the row', async () => {
    const wrapper = mountLedger()

    await wrapper.find('tbody tr').trigger('click')

    expect(isSelected(wrapper)).toBe(true)
  })
})

describe('ProjectSetupSourcing radios', () => {
  function mountSourcing(): VueWrapper {
    return mount(ProjectSetupSourcing, {
      props: { decisions: sourcingDecisions(1000), picks: {}, baselineTotal: 1000, stationNames: STATION_NAMES },
      global: { plugins: [i18nPlugin()] },
    })
  }

  const radio = (wrapper: VueWrapper, typeId: number, option: string) => wrapper.find(`[data-testid="sourcing-radio-${typeId}-${option}"]`)

  it('keeps every radio in the tab order and groups the options of a line under one name', () => {
    const wrapper = mountSourcing()

    const radios = wrapper.findAll('input[type="radio"]')

    expect({
      tabbable: radios.every(input => input.attributes('tabindex') === undefined),
      oneNamePerLine: new Set(wrapper.findAll(`[data-testid="sourcing-row-${COMPONENT_TYPE_ID}"] input[type="radio"]`).map(input => input.attributes('name'))).size,
    }).toEqual({ tabbable: true, oneNamePerLine: 1 })
  })

  it('chooses an option when its radio changes', async () => {
    const wrapper = mountSourcing()

    await radio(wrapper, COMPONENT_TYPE_ID, 'jita').trigger('change')

    expect(wrapper.emitted('update:picks')).toEqual([[{ [COMPONENT_TYPE_ID]: 'jita' }]])
  })

  it('still chooses an option from a click on its cell', async () => {
    const wrapper = mountSourcing()

    await wrapper.find(`[data-testid="sourcing-cell-${REACTION_TYPE_ID}-structure"]`).trigger('click')

    expect(wrapper.emitted('update:picks')).toEqual([[{ [REACTION_TYPE_ID]: 'structure' }]])
  })
})

describe('ProjectSetupStepBar', () => {
  function mountBar(props: { step: 2 | 3; stationsOnly?: boolean }): VueWrapper {
    return mount(ProjectSetupStepBar, { props, global: { plugins: [i18nPlugin()] } })
  }

  it.each([
    [2, en.groupIndustry.setup.stepStations],
    [3, en.groupIndustry.setup.stepSourcing],
  ] as const)('lists the steps in an ordered list and marks step %s as current', (step, label) => {
    const wrapper = mountBar({ step })

    expect({
      steps: wrapper.findAll('ol > li').length,
      current: wrapper.findAll('[aria-current="step"]').map(element => element.text().replace(/^\d\s*/, '')),
    }).toEqual({ steps: 3, current: [label] })
  })

  it('lists two steps when only the stations are set up and names the navigation', () => {
    const wrapper = mountBar({ step: 2, stationsOnly: true })

    expect([wrapper.findAll('ol > li').length, wrapper.find('nav').attributes('aria-label')]).toEqual([2, en.groupIndustry.setup.stepBarLabel])
  })

  it('has the navigation label in French', () => {
    expect(fr.groupIndustry.setup.stepBarLabel).toEqual(expect.stringMatching(/\S/))
  })
})

describe('DistributionTable breakdown toggle', () => {
  const MEMBER: MemberDistribution = {
    memberId: 'member-ursula', characterName: 'Ursula Kane', totalCostsEngaged: 3_000, materialCosts: 3_000, jobInstallCosts: 0, bpcCosts: 0,
    lineRentalCosts: 0, courierCosts: 0, sharePercent: 100, profitPart: 100, payoutTotal: 3_100,
  }
  const DISTRIBUTION = {
    id: 'project', totalRevenue: 5_000, brokerFee: 100, salesTax: 150, netRevenue: 4_750, totalProjectCost: 3_000, marginPercent: 10, awaitingSales: false,
    unsoldProducts: [], projectedMarginPercent: null, members: [MEMBER],
  } as unknown as Distribution

  function mountDistribution(): VueWrapper {
    setActivePinia(createPinia())
    useGroupDistributionStore().distribution = DISTRIBUTION
    return mount(DistributionTable, { global: { plugins: [i18nPlugin()] } })
  }

  it('expands the breakdown once from a button that names the pilot and announces its state', async () => {
    const wrapper = mountDistribution()
    const toggle = wrapper.find('tbody tr button[aria-expanded]')

    const before = [toggle.attributes('aria-expanded'), toggle.text().includes('Ursula Kane')]
    await toggle.trigger('click')

    expect({ before, after: toggle.attributes('aria-expanded') }).toEqual({ before: ['false', true], after: 'true' })
  })

  it('still expands the breakdown from a click on the row', async () => {
    const wrapper = mountDistribution()

    await wrapper.find('tbody tr').trigger('click')

    expect(wrapper.find('tbody tr button[aria-expanded]').attributes('aria-expanded')).toBe('true')
  })
})

describe('InventionOptionsPanel decryptor radios', () => {
  const NONE: ProfitMarginInventionOption = {
    decryptorTypeId: null, decryptorName: 'No Decryptor', me: 2, te: 4, runs: 10, probability: 0.34, inventionCost: 2_400, totalProductionCost: 11_400, bestMargin: 12,
    expectedAttempts: 0.29, manufacturingJobs: 5, decryptorCost: 0, costPerUnit: 1_140, costPerUnitDelta: 0,
  }
  const PROCESS: ProfitMarginInventionOption = { ...NONE, decryptorTypeId: 34205, decryptorName: 'Process Decryptor', costPerUnitDelta: -80 }

  function mountPanel(selectedDecryptorTypeId: number | null | undefined): VueWrapper {
    return mount(InventionOptionsPanel, {
      global: { plugins: [i18nPlugin()] },
      props: {
        baseProbability: 0.34, unknownReason: null, datacores: [], options: [NONE, PROCESS], bestDecryptorIndex: 0, selectedDecryptorTypeId,
        effectiveInventionCost: 2_400, effectiveTotalCost: 11_400, bestMargin: 12, datacoresCostPerAttempt: 460, inventors: [], selectedInventorId: null,
      },
    })
  }

  it('renders one native radio per option, named after the decryptor, in one group', () => {
    const wrapper = mountPanel(undefined)
    const radios = wrapper.findAll('tbody input[type="radio"]')

    expect({
      labels: radios.map(input => input.attributes('aria-label')),
      groups: new Set(radios.map(input => input.attributes('name'))).size,
      named: radios.every(input => (input.attributes('name') ?? '') !== ''),
    }).toEqual({ labels: [en.industry.bpcKitTab.none, 'Process Decryptor'], groups: 1, named: true })
  })

  it('checks the radio of the selected option', () => {
    const wrapper = mountPanel(34205)

    expect(wrapper.findAll('tbody input[type="radio"]').map(input => (input.element as HTMLInputElement).checked)).toEqual([false, true])
  })

  it('selects an option once when its radio changes', async () => {
    const wrapper = mountPanel(undefined)

    await wrapper.findAll('tbody input[type="radio"]')[1].trigger('change')

    expect(wrapper.emitted('select-decryptor')).toEqual([[PROCESS]])
  })

  it('still selects an option from a click on its row', async () => {
    const wrapper = mountPanel(undefined)

    await wrapper.findAll('tbody tr')[1].trigger('click')

    expect(wrapper.emitted('select-decryptor')).toEqual([[PROCESS]])
  })
})

describe('ProjectsOverviewTable project link', () => {
  const PROJECT = { id: 'project-ishtar', name: 'Ishtar batch', status: 'in_progress', items: [], ownerCharacterName: 'Aria Solberg', myRole: 'owner', myStatus: 'accepted' } as unknown as GroupProject

  async function mountOverview(): Promise<VueWrapper> {
    const router = routerWith('/industry/projects/:id', 'industry-project')
    const wrapper = mount(ProjectsOverviewTable, { props: { projects: [PROJECT], overviews: [], overviewError: null }, global: { plugins: [i18nPlugin(), router] } })
    await router.push('/industry/projects/project-ishtar')
    await router.isReady()
    return wrapper
  }

  it('links the project name to its page and leaves the tab stop to the link', async () => {
    const wrapper = await mountOverview()
    const link = wrapper.find('tr[data-project="project-ishtar"] a')

    expect({
      href: link.attributes('href'),
      text: link.text(),
      rowTabindex: wrapper.find('tr[data-project="project-ishtar"]').attributes('tabindex'),
    }).toEqual({ href: '/industry/projects/project-ishtar', text: 'Ishtar batch', rowTabindex: undefined })
  })

  it('does not emit open for a click on the link itself', async () => {
    const wrapper = await mountOverview()

    await wrapper.find('tr[data-project="project-ishtar"] a').trigger('click')

    expect(wrapper.emitted('open')).toBeUndefined()
  })

  it('still emits open for a click on the row', async () => {
    const wrapper = await mountOverview()

    await wrapper.find('tr[data-project="project-ishtar"]').trigger('click')

    expect(wrapper.emitted('open')).toEqual([[PROJECT]])
  })
})
