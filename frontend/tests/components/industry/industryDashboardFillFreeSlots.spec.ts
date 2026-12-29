import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import IndustryDashboard from '@/components/industry/IndustryDashboard.vue'
import { apiRequest } from '@/services/api'
import { useIndustryStore } from '@/stores/industry'
import type { SlotTrackerData } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const SLOTS: SlotTrackerData = {
  globalKpis: {
    manufacturing: { used: 2, max: 5, percent: 40 },
    reaction: { used: 0, max: 0, percent: 0 },
    science: { used: 0, max: 0, percent: 0 },
  },
  characters: [{
    characterId: 1,
    characterName: 'Alpha',
    isMain: true,
    slots: { manufacturing: { used: 2, max: 5 }, reaction: { used: 0, max: 0 }, science: { used: 0, max: 0 } },
    skillsUnknown: false,
    jobsStale: false,
    jobs: [],
    freeSlots: [],
  }],
  timeline: [],
  skillsMayBeStale: false,
  unknownSkillsCharacterCount: 0,
  jobsSyncedAt: null,
  jobsSyncIntervalSeconds: 1800,
  assetsReadState: 'ok',
  assetsStaleAfterHours: 48,
}

async function mountDashboard(): Promise<VueWrapper> {
  const router = createRouter({ history: createMemoryHistory(), routes: [
      { path: '/industry', name: 'industry', component: { template: '<div />' } },
      { path: '/industry/projects', name: 'industry-projects', component: { template: '<div />' } },
    ] })
  const wrapper = mount(IndustryDashboard, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } }), router] } })
  await flushPromises()
  return wrapper
}

function freeSlotsAlert(wrapper: VueWrapper) {
  const row = wrapper.findAll('.alert-row').find(candidate => candidate.text().includes('free slots available'))
  if (row === undefined) throw new Error('No free slots alert')
  return row
}

describe('IndustryDashboard free slots alert', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === '/industry/slots') return Promise.resolve(SLOTS)
      if (endpoint === '/industry/place-actions') return Promise.resolve([])
      if (endpoint === '/industry/stockpile-status') return Promise.resolve({ stages: {} })
      return Promise.resolve([])
    })
  })

  it('opens the fill panel and reads the launch lines of all projects when the alert is clicked', async () => {
    const wrapper = await mountDashboard()
    expect(wrapper.find('[data-testid="fill-free-slots"]').exists()).toBe(false)

    await freeSlotsAlert(wrapper).trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="fill-free-slots"]').exists()).toBe(true)
    expect(vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint)).toContain('/industry/place-actions')
  })

  it('closes the panel on a second click', async () => {
    const wrapper = await mountDashboard()

    await freeSlotsAlert(wrapper).trigger('click')
    await flushPromises()
    await freeSlotsAlert(wrapper).trigger('click')

    expect(wrapper.find('[data-testid="fill-free-slots"]').exists()).toBe(false)
  })

  it('still reaches the slot tracker from the panel', async () => {
    const wrapper = await mountDashboard()
    await freeSlotsAlert(wrapper).trigger('click')
    await flushPromises()

    await wrapper.get('[data-testid="fill-free-slots-open-tracker"]').trigger('click')

    expect(useIndustryStore().navigationIntent).toEqual({ target: 'slots' })
  })
})
