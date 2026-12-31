import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import BomTable from '@/components/group-industry/BomTable.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import type { BomItem, ContainerVerification, GroupProject, TypeStationQuantities } from '@/stores/group-industry/types'
import { BOM_LINE_DEFAULTS } from '../../bomLineDefaults'

const HOME = { locationId: 60_003_760, stationName: 'Home' }
const JITA = { locationId: 60_003_761, stationName: 'Jita IV' }
const LONG_NAME = 'Capital Ship Assembly Array Control Unit With A Very Long Name'

function materialLine(id: string, typeId: number, typeName: string, remainingQuantity: number): BomItem {
  return {
    ...BOM_LINE_DEFAULTS,
    id,
    typeId,
    typeName,
    requiredQuantity: 100,
    fulfilledQuantity: 100 - remainingQuantity,
    remainingQuantity,
    fulfillmentPercent: 100 - remainingQuantity,
    estimatedPrice: null,
    estimatedTotal: null,
    isJob: false,
    jobGroup: null,
    activityType: null,
    parentTypeId: null,
    meLevel: null,
    teLevel: null,
    runs: null,
    isFulfilled: remainingQuantity === 0,
    jobMatches: [],
    matchedRuns: 0,
    purchases: [],
    purchasedQuantity: 0,
    reservations: [],
    pendingContributions: [],
    reservedQuantity: 0,
    freeQuantity: remainingQuantity,
    containerQuantity: 100 - remainingQuantity,
    containerStockState: 'known',
  }
}

const TO_BUY = materialLine('line-trit', 34, 'Tritanium', 40)
const ELSEWHERE = materialLine('line-pye', 35, LONG_NAME, 0)
const COVERED_ONE = materialLine('line-mex', 36, 'Mexallon', 0)
const COVERED_TWO = materialLine('line-iso', 37, 'Isogen', 0)

function verificationAt(bomItemId: string, locationId: number, stationName: string): ContainerVerification {
  return {
    bomItemId,
    typeId: 0,
    typeName: 'x',
    requiredQuantity: 100,
    containerQuantity: 100,
    consumedQuantity: 0,
    status: 'verified',
    unknownReason: null,
    assetsSyncedAt: null,
    missingContainerNames: [],
    unknownLineNames: [],
    stockStations: [{ locationId, stationName, quantity: 100 }],
  }
}

function mountTable(): VueWrapper {
  setActivePinia(createPinia())
  const projectStore = useGroupProjectStore()
  projectStore.currentProject = { id: 'project-nyx', name: 'Nyx', status: 'in_progress', myRole: 'owner', items: [] } as unknown as GroupProject
  projectStore.bomItems = [TO_BUY, ELSEWHERE, COVERED_ONE, COVERED_TWO]
  projectStore.containerVerification = [verificationAt(ELSEWHERE.id, JITA.locationId, JITA.stationName)]
  const needs: TypeStationQuantities = {
    typeId: ELSEWHERE.typeId,
    typeName: ELSEWHERE.typeName,
    lineIds: [],
    unknownReason: null,
    stations: [{ ...HOME, needed: 100, consumed: 0, inProduction: 0, onSite: 0, out: 0, toBring: 100, inTransit: 0, unknownReason: null }],
  }
  useGroupStationQuantitiesStore().quantities = [needs]
  return mount(BomTable, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] } })
}

function listed(wrapper: VueWrapper): string[] {
  return wrapper.findAll('[data-testid^="bom-row-line-"]').map(row => (row.attributes('data-testid') ?? '').replace('bom-row-', ''))
}

enableAutoUnmount(afterEach)

describe('BomTable sourcing filters and detail', () => {
  it('lists by default the lines to buy and the lines not where the job runs, and folds the covered ones into one line', () => {
    const wrapper = mountTable()

    expect(listed(wrapper)).toEqual(['line-trit', 'line-pye'])
    expect(wrapper.find('[data-testid="bom-covered-fold"]').text()).toContain('2 materials covered.')
    expect(wrapper.find('[data-testid="bom-row-status-line-pye"]').text()).toBe('Not where the job runs')
  })

  it('counts each filter on its chip', () => {
    const wrapper = mountTable()

    expect(['toAct', 'covered', 'all'].map(filter => wrapper.find(`[data-testid="bom-filter-${filter}"]`).text())).toEqual(['To act on · 2', 'Covered · 2', 'All · 4'])
  })

  it('switches between the covered lines and every line from the chips, and from the folded line', async () => {
    const wrapper = mountTable()

    await wrapper.find('[data-testid="bom-filter-covered"]').trigger('click')
    const covered = listed(wrapper)
    await wrapper.find('[data-testid="bom-filter-all"]').trigger('click')
    const all = listed(wrapper)
    await wrapper.find('[data-testid="bom-filter-toAct"]').trigger('click')
    await wrapper.find('[data-testid="bom-covered-show"]').trigger('click')

    expect({ covered, all, afterShow: listed(wrapper), fold: wrapper.find('[data-testid="bom-covered-fold"]').exists() }).toEqual({
      covered: ['line-mex', 'line-iso'],
      all: ['line-trit', 'line-pye', 'line-mex', 'line-iso'],
      afterShow: ['line-trit', 'line-pye', 'line-mex', 'line-iso'],
      fold: false,
    })
  })

  it('keeps the stock detail of a line closed until the line is clicked', async () => {
    const wrapper = mountTable()
    const closed = wrapper.find('[data-testid="bom-row-detail-line-pye"]').exists()

    await wrapper.find('[data-testid="bom-row-toggle-line-pye"]').trigger('click')
    const opened = wrapper.find('[data-testid="bom-row-detail-line-pye"]')

    expect(closed).toBe(false)
    expect(opened.find('[data-testid="container-line-stations-warning"]').text()).toContain('Not where the job runs: Home still needs 100')

    await wrapper.find('[data-testid="bom-row-toggle-line-pye"]').trigger('click')
    expect(wrapper.find('[data-testid="bom-row-detail-line-pye"]').exists()).toBe(false)
  })

  it('truncates a long material name and gives it back whole as a tooltip', () => {
    const toggle = mountTable().find('[data-testid="bom-row-toggle-line-pye"]')

    expect(toggle.attributes('title')).toBe(LONG_NAME)
    expect(toggle.find('span.truncate').exists()).toBe(true)
  })
})
