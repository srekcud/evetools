import { enableAutoUnmount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'
import { stationQuantity, STATION_A_ID, typeQuantities, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const DETAIL = '[data-testid="flow-card-detail"]'
const ZYDRINE_CARD_KEY = `toBring:${ZYDRINE.typeId}:${STATION_A_ID}`

const scrolled: Element[] = []

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  scrolled.length = 0
  window.HTMLElement.prototype.scrollIntoView = vi.fn(function scroll(this: Element) {
    scrolled.push(this)
  })
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => null)
  vi.mocked(apiRequest).mockReset()
})

async function mountWithQuery(query: Record<string, string>): Promise<VueWrapper> {
  route.query = query
  return mountCockpitDetail({
    project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
    cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    stationQuantities: [
      typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 40 })]),
      typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 10 })]),
    ],
  })
}

describe('group project detail card deep link', () => {
  it('selects the card named by ?card= on arrival, opens its detail and scrolls it into view', async () => {
    const wrapper = await mountWithQuery({ card: ZYDRINE_CARD_KEY })

    const selected = wrapper.findAll('[data-testid="flow-card"][data-selected="true"]')
    expect(selected).toHaveLength(1)
    expect(selected[0].attributes('data-card-key')).toBe(ZYDRINE_CARD_KEY)
    expect(wrapper.get(DETAIL).text()).toContain('Zydrine')
    expect(scrolled).toContain(selected[0].element)
  })

  it('selects nothing and raises no error when ?card= matches no card', async () => {
    const wrapper = await mountWithQuery({ card: 'action:unknown' })

    expect(wrapper.findAll('[data-testid="flow-card"][data-selected="true"]')).toHaveLength(0)
    expect(wrapper.find(DETAIL).exists()).toBe(false)
    expect(wrapper.find('[data-testid="flow-card"]').exists()).toBe(true)
  })

  it('selects nothing without ?card=', async () => {
    const wrapper = await mountWithQuery({})

    expect(wrapper.findAll('[data-testid="flow-card"][data-selected="true"]')).toHaveLength(0)
    expect(scrolled).toHaveLength(0)
  })
})
