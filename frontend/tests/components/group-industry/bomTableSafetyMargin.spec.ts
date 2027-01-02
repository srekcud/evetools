import { mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import BomTable from '@/components/group-industry/BomTable.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupProject } from '@/stores/group-industry/types'
import { BOM_LINE_DEFAULTS } from '../../bomLineDefaults'

const PROJECT_ID = 'project-safety-margin'
const BLANK = new RegExp('[\\u00a0\\u202f]', 'g')

function materialLine(overrides: Partial<BomItem>): BomItem {
  return {
    ...BOM_LINE_DEFAULTS,
    id: 'line-power-core',
    typeId: 101,
    typeName: 'Self-Harmonizing Power Core',
    requiredQuantity: 30,
    fulfilledQuantity: 0,
    remainingQuantity: 30,
    fulfillmentPercent: 0,
    estimatedPrice: null,
    estimatedTotal: null,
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
    freeQuantity: 30,
    safetyMarginQuantity: 3,
    ...overrides,
  }
}

function mountTable(line: BomItem, margin: { rawMaterialSafetyMarginPercent: number | null, effectiveRawMaterialSafetyMarginPercent: number | null }): VueWrapper {
  const projectStore = useGroupProjectStore()
  projectStore.currentProject = { id: PROJECT_ID, name: 'Sabre x5', status: 'in_progress', myRole: 'owner', items: [], ...margin } as unknown as GroupProject
  projectStore.bomItems = [line]
  return mount(BomTable, { props: { filter: 'all' }, global: { plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })] } })
}

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('BomTable safety margin', () => {
  it('keeps the exact quantity in Required and shows the margin beside it, remaining counting the margin', () => {
    const wrapper = mountTable(materialLine({}), { rawMaterialSafetyMarginPercent: 10, effectiveRawMaterialSafetyMarginPercent: 10 })

    expect(wrapper.get('[data-testid="bom-required-line-power-core"]').text().replace(BLANK, ' ')).toBe('27+3 marge')
    expect(wrapper.get('[data-testid="safety-margin-badge"]').text()).toBe('Marge de sécurité 10 % · ce projet')
  })

  it('names the account default when the project follows it', () => {
    const wrapper = mountTable(materialLine({}), { rawMaterialSafetyMarginPercent: null, effectiveRawMaterialSafetyMarginPercent: 5 })

    expect(wrapper.get('[data-testid="safety-margin-badge"]').text()).toBe('Marge de sécurité 5 % · défaut du compte')
  })

  it('shows neither the badge nor a +0 margin without a margin', () => {
    const wrapper = mountTable(materialLine({ requiredQuantity: 27, remainingQuantity: 27, safetyMarginQuantity: 0 }), { rawMaterialSafetyMarginPercent: null, effectiveRawMaterialSafetyMarginPercent: 0 })

    expect(wrapper.get('[data-testid="bom-required-line-power-core"]').text()).toBe('27')
    expect(wrapper.find('[data-testid="safety-margin-badge"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="bom-safety-margin-line-power-core"]').exists()).toBe(false)
  })
})
