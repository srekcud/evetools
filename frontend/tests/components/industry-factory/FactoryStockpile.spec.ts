import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import FactoryStockpile from '@/components/industry-factory/FactoryStockpile.vue'
import { useIndustryStore } from '@/stores/industry'
import { useStockpileStore } from '@/stores/industry/stockpile'
import { ISHTAR_TARGET, RIFTER_TARGET, STOCKPILE_STATUS, STOCKPILE_STATUS_URL } from '../../industryFactoryFixtures'
import { mountFactory } from './mountFactory'

enableAutoUnmount(afterEach)

const ROWS = '[data-testid="factory-stockpile-row"]'
const CREATE_PROJECT = '[data-testid="factory-create-project"]'
const SEE_ALL = '[data-testid="factory-stockpile-see-all"]'
const ALL_MET = '[data-testid="factory-stockpile-all-met"]'

async function mountStockpile() {
  return mountFactory(FactoryStockpile, {
    answers: { [`GET ${STOCKPILE_STATUS_URL}`]: STOCKPILE_STATUS },
    seed: () => {
      useStockpileStore().stockpileStatus = STOCKPILE_STATUS
    },
  })
}

beforeEach(() => {
  setActivePinia(createPinia())
  useIndustryStore().navigationIntent = null
})

describe('FactoryStockpile', () => {
  it('lists only the final product targets under their target, with their level, best supplied station and Create a project', async () => {
    const { wrapper } = await mountStockpile()

    const rows = wrapper.findAll(ROWS)
    expect(rows).toHaveLength(1)
    expect(rows[0].text()).toContain('Ishtar')
    expect(rows[0].text()).toContain('12')
    expect(rows[0].text()).toContain('50')
    expect(rows[0].text()).toContain('Jita IV - Moon 4')
    expect(wrapper.text()).not.toContain('Rifter')
    expect(wrapper.text()).not.toContain('Tritanium')
    expect(rows[0].findAll(CREATE_PROJECT)).toHaveLength(1)
  })

  it('links to the full stockpile of the Production page', async () => {
    const { wrapper } = await mountStockpile()

    expect(wrapper.get(SEE_ALL).attributes('href')).toBe('/industry/production?tab=stockpile')
  })

  it('says every final product is on target instead of listing the met ones', async () => {
    const allMet = { ...STOCKPILE_STATUS, stages: { ...STOCKPILE_STATUS.stages, final_product: { ...STOCKPILE_STATUS.stages.final_product, items: [RIFTER_TARGET] } } }
    const { wrapper } = await mountFactory(FactoryStockpile, {
      answers: { [`GET ${STOCKPILE_STATUS_URL}`]: allMet },
      seed: () => {
        useStockpileStore().stockpileStatus = allMet
      },
    })

    expect(wrapper.findAll(ROWS)).toHaveLength(0)
    expect(wrapper.find(ALL_MET).exists()).toBe(true)
    expect(wrapper.find(SEE_ALL).exists()).toBe(true)
  })

  it('sets the project intent with the suggested runs and goes to the projects page', async () => {
    const { wrapper, router } = await mountStockpile()
    const rows = wrapper.findAll(ROWS)
    expect(rows).toHaveLength(1)

    await rows[0].get(CREATE_PROJECT).trigger('click')
    await flushPromises()

    expect(useIndustryStore().navigationIntent).toEqual({
      target: 'projects',
      prefill: { typeId: ISHTAR_TARGET.typeId, typeName: 'Ishtar', runs: 4 },
    })
    expect(router.currentRoute.value.name).toBe('industry-projects')
  })
})
