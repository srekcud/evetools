import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelRoutePlanner from '@/components/intel/IntelRoutePlanner.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: () => ({ query: { to: '40003', toName: 'SYS-C' } }) as never,
}))

const mockedApiRequest = vi.mocked(apiRequest)

const PATH = [
  { solarSystemId: 40001, solarSystemName: 'SYS-A', viaAnsiblexFromPrevious: false },
  { solarSystemId: 40003, solarSystemName: 'SYS-C', viaAnsiblexFromPrevious: false },
]

function routeRequests(): string[] {
  return mockedApiRequest.mock.calls.map(call => String(call[0])).filter(path => path.startsWith('/intel/route?'))
}

async function mountPlanner() {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(IntelRoutePlanner, {
    props: { origin: { id: 40001, name: 'SYS-A' }, reports: [], nowMs: Date.UTC(2027, 0, 1, 12, 0, 0) },
    global: { plugins: [i18n] },
  })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  mockedApiRequest.mockReset()
  mockedApiRequest.mockImplementation(async (path: string) => {
    if (path.startsWith('/intel/route?')) return { id: 'route', shortest: { jumps: 1, viaAnsiblexGate: false, systems: PATH }, retained: { jumps: 1, viaAnsiblexGate: false, systems: PATH } }
    return { systems: [], ships: [] }
  })
})

describe('route planner preference', () => {
  it('asks for the shortest route first and offers the three preferences', async () => {
    const wrapper = await mountPlanner()

    const select = wrapper.get('select[aria-label="Route preference"]')
    expect(select.findAll('option').map(option => option.text())).toEqual(['Shortest', 'Safer', 'Avoid high sec'])
    expect(routeRequests()[0]).toContain('preference=shortest')
  })

  it('asks again with the chosen preference', async () => {
    const wrapper = await mountPlanner()

    await wrapper.get('select[aria-label="Route preference"]').setValue('avoidHighSec')
    await flushPromises()

    expect(routeRequests().at(-1)).toContain('preference=avoidHighSec')
  })
})
