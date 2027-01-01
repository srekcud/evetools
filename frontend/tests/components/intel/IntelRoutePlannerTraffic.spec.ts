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
  { solarSystemId: 40002, solarSystemName: 'SYS-B', viaAnsiblexFromPrevious: false },
  { solarSystemId: 40003, solarSystemName: 'SYS-C', viaAnsiblexFromPrevious: false },
]

function answerWith(stats: () => Promise<unknown>): void {
  mockedApiRequest.mockImplementation(async (path: string) => {
    if (path.startsWith('/intel/route')) return { id: 'route', shortest: { jumps: 2, systems: PATH }, retained: { jumps: 2, systems: PATH, viaAnsiblexGate: false } }
    if (path.startsWith('/intel/system-stats')) return stats()
    return { systems: [], ships: [] }
  })
}

async function mountPlanner() {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(IntelRoutePlanner, {
    props: { origin: { id: 40001, name: 'SYS-A' }, reports: [], nowMs: Date.UTC(2026, 11, 24, 12, 0, 0) },
    global: { plugins: [i18n] },
  })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  mockedApiRequest.mockReset()
})

describe('route planner last-hour traffic', () => {
  it('shows a line with the last-hour figures for a middle system that had kills', async () => {
    answerWith(async () => ({ systems: [{ solarSystemId: 40002, shipKills: 3, podKills: 1, npcKills: 0, jumps: 41 }] }))

    const wrapper = await mountPlanner()

    expect(wrapper.text()).toContain('SYS-B: last hour, 3 ships and 1 pods killed, 41 jumps')
    expect(wrapper.text()).not.toContain('are unknown')
  })

  it('shows the figures as unknown, not as zero, when the EVE API fails', async () => {
    answerWith(async () => {
      throw new Error('The EVE API could not provide the system statistics')
    })

    const wrapper = await mountPlanner()

    expect(wrapper.text()).toContain('Kills and jumps of the last hour are unknown')
    expect(wrapper.text()).not.toContain('last hour, 0 ships')
  })
})
