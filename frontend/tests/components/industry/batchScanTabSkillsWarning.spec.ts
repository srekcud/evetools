import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import BatchScanTab from '@/components/industry/BatchScanTab.vue'
import { apiRequest } from '@/services/api'
import { useScannerStore } from '@/stores/industry/scanner'
import type { BatchScanItem } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const WARNING = '[data-testid="batch-skills-warning"]'
const SLASHER_TYPE_ID = 585
const batchLabels = en.industry.scanner.batch

function scanItem(overrides: Partial<Pick<BatchScanItem, 'hasAllSkills' | 'missingSkillCount' | 'unknownSkillCount'>>): BatchScanItem {
  return {
    contractSales: null,
    typeId: SLASHER_TYPE_ID,
    typeName: 'Slasher',
    groupName: 'Frigate',
    categoryLabel: 'T1 Ships',
    marginPercent: 12.5,
    profitPerUnit: 600_000,
    dailyVolume: 10,
    iskPerDay: 6_000_000,
    materialCost: 4_000_000,
    importCost: 2_450,
    exportCost: 25_000,
    sellPrice: 5_000_000,
    meUsed: 10,
    teUsed: 20,
    activityType: 'manufacturing',
    isFactionBlueprint: false,
    bpcCostPerRun: null,
    hasAllSkills: true,
    missingSkillCount: 0,
    unknownSkillCount: 0,
    unknownReason: null,
    unknownReasonStructureId: null,
    missingPriceTypeIds: [],
    ...overrides,
  }
}

async function mountShowing(item: BatchScanItem): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) =>
    endpoint === '/me/settings' ? { preferredMarketStructureId: null, preferredMarketStructureName: null, marketStructures: [] } : [],
  )
  useScannerStore().scanResults = [item]
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(BatchScanTab, {
    global: { plugins: [i18n], stubs: { ProductionCalculator: true } },
  })
  await flushPromises()
  Object.assign(wrapper.vm, { minMarginFilter: null, minDailyVolFilter: null })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('BatchScanTab skills warning', () => {
  it('shows nothing when the skills are all covered', async () => {
    const wrapper = await mountShowing(scanItem({}))

    expect(wrapper.find(WARNING).exists()).toBe(false)
  })

  it('shows the count of skills a character is known to lack', async () => {
    const wrapper = await mountShowing(scanItem({ hasAllSkills: false, missingSkillCount: 2 }))

    const warning = wrapper.get(WARNING)
    expect(warning.text()).toBe('2')
    expect(warning.attributes('title')).toBe(batchLabels.missingSkills.replace('{count}', '2'))
  })

  it('shows skills that were never synchronised as unknown, never as zero missing skills', async () => {
    const wrapper = await mountShowing(scanItem({ hasAllSkills: false, missingSkillCount: 0, unknownSkillCount: 3 }))

    const warning = wrapper.get(WARNING)
    expect(warning.text()).not.toBe('0')
    expect(warning.text()).toBe(en.industry.inventionUnknown.label)
    expect(warning.attributes('title')).toBe(batchLabels.unknownSkills.replace('{count}', '3'))
    expect(warning.classes()).toContain('text-amber-400')
  })

  it('names both the missing and the unknown skills when a character has both', async () => {
    const wrapper = await mountShowing(scanItem({ hasAllSkills: false, missingSkillCount: 1, unknownSkillCount: 2 }))

    const warning = wrapper.get(WARNING)
    expect(warning.text()).toBe('1')
    expect(warning.attributes('title')).toContain(batchLabels.missingSkills.replace('{count}', '1'))
    expect(warning.attributes('title')).toContain(batchLabels.unknownSkills.replace('{count}', '2'))
  })

  it('translates the unknown skills label in French', () => {
    const frenchLabels: Record<string, string> = fr.industry.scanner.batch
    expect(frenchLabels.unknownSkills).toEqual(expect.any(String))
    expect(frenchLabels.unknownSkills).not.toBe(batchLabels.unknownSkills)
  })
})
