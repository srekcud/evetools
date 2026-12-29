import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import BatchScanTab from '@/components/industry/BatchScanTab.vue'
import { apiRequest } from '@/services/api'
import { useScannerStore } from '@/stores/industry/scanner'
import type { BatchScanItem } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const FACTION_TYPE_ID = 17841
const BADGE = 'Faction BPC'
const POPOVER = '[data-bpc-popover] [role="dialog"]'

const FACTION_SHIP: BatchScanItem & { teUsed: number } = {
  contractSales: null,
  typeId: FACTION_TYPE_ID,
  typeName: 'Vexor Navy Issue',
  groupName: 'Cruiser',
  categoryLabel: 'Faction Ships',
  marginPercent: 12.5,
  profitPerUnit: 600_000,
  dailyVolume: 120,
  iskPerDay: 72_000_000,
  materialCost: 4_000_000,
  importCost: 2_450,
  exportCost: 0,
  sellPrice: 5_000_000,
  meUsed: 10,
  teUsed: 20,
  activityType: 'manufacturing',
  isFactionBlueprint: true,
  bpcCostPerRun: null,
  hasAllSkills: true,
  missingSkillCount: 0, unknownSkillCount: 0,
  unknownReason: null,
  unknownReasonStructureId: null,
  missingPriceTypeIds: [],
}

async function mountScanner(): Promise<VueWrapper> {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === '/me/settings') return { preferredMarketStructureId: null, preferredMarketStructureName: null, marketStructures: [] }
    return []
  })
  useScannerStore().scanResults = [FACTION_SHIP]
  const wrapper = mount(BatchScanTab, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { ProductionCalculator: true } },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function badge(wrapper: VueWrapper) {
  const button = wrapper.findAll('[data-bpc-popover] > button').find(candidate => candidate.text().includes(BADGE))
  if (!button) throw new Error('No faction BPC badge')
  return button
}

enableAutoUnmount(afterEach)

describe('BatchScanTab faction BPC popover keyboard access', () => {
  it('announces the popover on the badge while it is closed', async () => {
    const wrapper = await mountScanner()

    expect(badge(wrapper).attributes('aria-haspopup')).toBe('dialog')
    expect(badge(wrapper).attributes('aria-expanded')).toBe('false')
  })

  it('opens a named dialog controlled by the badge and focuses the price input', async () => {
    const wrapper = await mountScanner()

    await badge(wrapper).trigger('click')
    await flushPromises()

    const dialog = wrapper.find(POPOVER)
    expect(dialog.exists()).toBe(true)
    expect(dialog.attributes('aria-label')).toBe('BPC cost/run')
    expect(badge(wrapper).attributes('aria-expanded')).toBe('true')
    expect(badge(wrapper).attributes('aria-controls')).toBe(dialog.attributes('id'))
    expect(dialog.find('input').element).toBe(document.activeElement)
  })

  it('closes on Escape and gives the focus back to the badge', async () => {
    const wrapper = await mountScanner()
    await badge(wrapper).trigger('click')
    await flushPromises()

    await wrapper.find(`${POPOVER} input`).trigger('keydown', { key: 'Escape' })
    await flushPromises()

    expect(wrapper.find(POPOVER).exists()).toBe(false)
    expect(badge(wrapper).attributes('aria-expanded')).toBe('false')
    expect(document.activeElement).toBe(badge(wrapper).element)
  })

  it('still closes on a click outside without stealing the focus', async () => {
    const wrapper = await mountScanner()
    await badge(wrapper).trigger('click')
    await flushPromises()

    document.body.click()
    await flushPromises()

    expect(wrapper.find(POPOVER).exists()).toBe(false)
  })
})
