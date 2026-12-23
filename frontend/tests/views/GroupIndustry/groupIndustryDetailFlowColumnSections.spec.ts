import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { stationQuantity, typeQuantities, JITA_ID, JITA_NAME, STATION_A_ID, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  cockpitOf,
  isSectionOpen,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
} from './projectCockpitFixtures'

const { replace } = vi.hoisted(() => ({ replace: vi.fn() }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const COLUMN_OPEN = '[data-testid="flow-column-open"]'
const COLUMN_ORDER = ['toBring', 'onSite', 'inProduction', 'out', 'done']

enableAutoUnmount(afterEach)

async function mountFlowProject(): Promise<VueWrapper> {
  route.query = {}
  return mountCockpitDetail({
    project: nyxProject('selling', 'owner', { membersCount: 3, sellStructureId: JITA_ID, sellStructureName: JITA_NAME }),
    cockpit: cockpitOf('selling', nextAction({ code: 'record_sale', tab: 'sales', quantity: 40 })),
    stationQuantities: [typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 40 })])],
  }, 'en')
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  replace.mockReset()
  replace.mockImplementation(({ query }: { query: Record<string, string> }) => {
    route.query = query
  })
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.mocked(apiRequest).mockReset()
})

describe('flow column headers of the project page', () => {
  it.each([
    ['toBring', 'bom'],
    ['onSite', 'bom'],
    ['inProduction', 'chain'],
    ['out', 'sales'],
    ['done', 'sales'],
  ])('opens the %s column in the %s section', async (column, section) => {
    const wrapper = await mountFlowProject()
    const buttons = wrapper.findAll(COLUMN_OPEN)

    await buttons[COLUMN_ORDER.indexOf(column)].trigger('click')
    await flushPromises()

    expect(isSectionOpen(wrapper, section)).toBe(true)
  })
})
