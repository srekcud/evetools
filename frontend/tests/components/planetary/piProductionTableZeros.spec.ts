import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import PiProductionTable from '@/components/planetary/PiProductionTable.vue'
import type { ProductionTier } from '@/stores/planetary'

const EmptyView = { render: () => null }
const UNKNOWN_TEXT = '?Unknown value'
const VOLUME_COLUMN = 3
const ISK_COLUMN = 4
const SHARE_COLUMN = 5
const COOLANT_TYPE_ID = 9832
const WATER_TYPE_ID = 3645
const KNOWN_TOTAL_DAILY_ISK = 395_875

const WATER_TIER: ProductionTier = {
  tier: 'P1',
  dailyIskValue: KNOWN_TOTAL_DAILY_ISK,
  items: [
    { typeId: WATER_TYPE_ID, typeName: 'Water', dailyQuantity: 960, dailyConsumedInternally: 0, dailySellableQuantity: 960, unitPrice: 412.37, dailyIskValue: KNOWN_TOTAL_DAILY_ISK, inputs: [] },
  ],
}

const EMPTY_TIER: ProductionTier = { tier: 'P3', dailyIskValue: 0, items: [] }

const STOPPED_TIER: ProductionTier = {
  tier: 'P2',
  dailyIskValue: 0,
  items: [
    { typeId: COOLANT_TYPE_ID, typeName: 'Coolant', dailyQuantity: 0, dailyConsumedInternally: 0, dailySellableQuantity: 0, unitPrice: 11_873, dailyIskValue: 0, inputs: [] },
  ],
}

enableAutoUnmount(afterEach)

function mountTable(production: ProductionTier[], totalDailyIsk: number) {
  setActivePinia(createPinia())
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/market', name: 'market', component: EmptyView }] })
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(PiProductionTable, {
    global: { plugins: [i18n, router], stubs: { OpenInGameButton: true } },
    props: { production, totalDailyIsk },
  })
}

function tierCell(wrapper: ReturnType<typeof mountTable>, rowIndex: number, columnIndex: number) {
  return wrapper.findAll('tbody > tr')[rowIndex].findAll('td')[columnIndex]
}

describe('PiProductionTable zero and unknown cells', () => {
  it('shows an explicit zero for the volume, the ISK and the share of a tier without product', () => {
    const wrapper = mountTable([WATER_TIER, EMPTY_TIER], KNOWN_TOTAL_DAILY_ISK)

    expect(tierCell(wrapper, 1, VOLUME_COLUMN).text()).toBe('0')
    expect(tierCell(wrapper, 1, ISK_COLUMN).text()).toBe('0')
    expect(tierCell(wrapper, 1, SHARE_COLUMN).text()).toBe('0.0%')
  })

  it('shows the share of a tier as unknown when the total of the day is not positive', () => {
    const wrapper = mountTable([STOPPED_TIER], 0)

    expect(tierCell(wrapper, 0, SHARE_COLUMN).text()).toBe(UNKNOWN_TEXT)
    expect(tierCell(wrapper, 0, SHARE_COLUMN).find('[title]').exists()).toBe(true)
  })

  it('keeps the share of a known tier as a percentage', () => {
    const wrapper = mountTable([WATER_TIER, EMPTY_TIER], KNOWN_TOTAL_DAILY_ISK)

    expect(tierCell(wrapper, 0, SHARE_COLUMN).text()).toBe('100.0%')
  })

  it('shows an explicit zero for the ISK of a stopped product and for a product without input', async () => {
    const wrapper = mountTable([STOPPED_TIER], KNOWN_TOTAL_DAILY_ISK)
    await wrapper.find('tbody tr').trigger('click')

    expect(wrapper.get('span.w-28.font-mono-tech').text()).toBe('0')
    expect(wrapper.get('span.w-20.font-mono-tech').text()).toBe('0')
  })
})
