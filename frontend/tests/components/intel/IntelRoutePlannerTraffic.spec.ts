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

function answerWith(stats: () => Promise<unknown>, danger?: () => Promise<unknown>): void {
  mockedApiRequest.mockImplementation(async (path: string) => {
    if (path.startsWith('/intel/route?')) return { id: 'route', shortest: { jumps: 2, systems: PATH }, retained: { jumps: 2, systems: PATH, viaAnsiblexGate: false } }
    if (path.startsWith('/intel/system-stats')) return stats()
    if (path.startsWith('/intel/route-danger') && danger !== undefined) return danger()
    if (path.startsWith('/intel/route-danger')) return { id: 'route-danger', retryAfterSeconds: null, systems: [{ solarSystemId: 40002, state: 'ready', hints: [], killCount: 0, lastKillAt: null, readAt: '2026-12-24T11:59:00+00:00' }] }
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

describe('route planner gate camps', () => {
  const quietStats = async () => ({ systems: [] })

  it('shows a camp line with the hints, the kill count and the ages for a middle system', async () => {
    answerWith(quietStats, async () => ({
      id: 'route-danger',
      retryAfterSeconds: null,
      systems: [{ solarSystemId: 40002, state: 'ready', hints: ['interdictor', 'gate_kill'], killCount: 4, lastKillAt: '2026-12-24T11:48:00+00:00', readAt: '2026-12-24T11:57:00+00:00' }],
    }))

    const wrapper = await mountPlanner()

    expect(wrapper.text()).toContain('SYS-B: possible camp (interdictor, kill at a gate), last kill 12 min ago, 4 kills in the last hour (zKillboard read 3 min ago')
    expect(wrapper.text()).not.toContain('Gate camps are unknown')
  })

  it('shows the camps as unknown, not as safe, when zKillboard did not answer', async () => {
    answerWith(quietStats, async () => ({
      id: 'route-danger',
      retryAfterSeconds: 30,
      systems: [{ solarSystemId: 40002, state: 'unknown', hints: null, killCount: null, lastKillAt: null, readAt: null }],
    }))

    const wrapper = await mountPlanner()

    expect(wrapper.text()).toContain('Gate camps are unknown for 1 system of the route: zKillboard did not answer.')
    expect(wrapper.text()).not.toContain('possible camp')
  })

  it('shows the camps as unknown when the endpoint fails', async () => {
    answerWith(quietStats, async () => {
      throw new Error('boom')
    })

    const wrapper = await mountPlanner()

    expect(wrapper.text()).toContain('Gate camps are unknown for 1 system of the route')
  })
})
