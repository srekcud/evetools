import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import StockpileColumn from '@/components/industry/StockpileColumn.vue'
import type { StockpileItemStatus } from '@/stores/industry/types'

const TRITANIUM_TYPE_ID = 34
const PANEL = '[role="tooltip"]'

const itemInTwoStations = {
  deficit: 0,
  suggestedProjectRuns: null,
  id: '00000000-0000-4000-8000-000000000034',
  typeId: TRITANIUM_TYPE_ID,
  typeName: 'Tritanium',
  targetQuantity: 1000,
  remainingTargetQuantity: 1000,
  stock: 1000,
  percent: 100,
  status: 'met',
  unitPrice: 5,
  stockValue: 5000,
  deficitCost: 0,
  sourceProductTypeId: null,
  locations: [
    { locationId: 60003760, locationName: 'Jita IV - Moon 4', quantity: 600 },
    { locationId: 60008494, locationName: 'Amarr VIII', quantity: 400 },
  ],
} as unknown as StockpileItemStatus

function mountColumn(item: StockpileItemStatus) {
  return mount(StockpileColumn, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: {
      stage: 'raw_material',
      stageData: { items: [item], totalValue: item.stockValue, healthPercent: 100 },
      isLastColumn: false,
      stageColor: 'cyan',
      stageName: 'raw_material',
    },
    attachTo: document.body,
  })
}

function stockTrigger(wrapper: ReturnType<typeof mountColumn>) {
  const trigger = wrapper.findAll('button[type="button"]').find(button => button.text().startsWith('1,000 / 1,000'))
  if (!trigger) throw new Error('No stock trigger')
  return trigger
}

enableAutoUnmount(afterEach)

describe('StockpileColumn location breakdown', () => {
  it('does not render the breakdown while closed', () => {
    const wrapper = mountColumn(itemInTwoStations)

    expect(wrapper.find(PANEL).exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Amarr VIII')
  })

  it('opens the breakdown when the stock figure takes the focus', async () => {
    const wrapper = mountColumn(itemInTwoStations)
    const trigger = stockTrigger(wrapper)

    await trigger.trigger('focus')

    const panel = wrapper.find(PANEL)
    expect(panel.text()).toContain('Location Breakdown')
    expect(panel.text()).toContain('Jita IV - Moon 4')
    expect(panel.text()).toContain('600')
    expect(panel.text()).toContain('Amarr VIII')
    expect(trigger.attributes('aria-describedby')).toBe(panel.attributes('id'))
  })

  it('closes the breakdown on Escape', async () => {
    const wrapper = mountColumn(itemInTwoStations)
    const trigger = stockTrigger(wrapper)
    await trigger.trigger('focus')

    await trigger.trigger('keydown', { key: 'Escape' })

    expect(wrapper.find(PANEL).exists()).toBe(false)
  })

  it('adds no focusable stock figure to an item without location', () => {
    const wrapper = mountColumn({ ...itemInTwoStations, locations: [] } as unknown as StockpileItemStatus)

    expect(wrapper.findAll('button[type="button"]').some(button => button.text().startsWith('1,000 / 1,000'))).toBe(false)
    expect(wrapper.text()).toContain('1,000 / 1,000')
  })
})
