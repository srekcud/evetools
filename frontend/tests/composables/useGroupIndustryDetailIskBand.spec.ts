import { ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { useGroupIndustryDetailIskBand } from '@/composables/useGroupIndustryDetailIskBand'
import { apiRequest } from '@/services/api'
import type { GroupProject } from '@/stores/group-industry/types'
import { nyxProject, PROJECT_ID, SELL_FORECAST_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function mountIskBand(project: GroupProject, flowLoaded: boolean) {
  const flowLoadedRef = ref(flowLoaded)
  const { result } = mountComposable(() => useGroupIndustryDetailIskBand({ projectId: ref(PROJECT_ID), project: ref(project), flowLoaded: flowLoadedRef }))
  return { iskBand: result.iskBand, flowLoaded: flowLoadedRef }
}

function forecastReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([path]) => path === SELL_FORECAST_PATH).length
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue(null)
})

describe('useGroupIndustryDetailIskBand', () => {
  it('waits for the flow to be loaded before reading the sell forecast', async () => {
    const { flowLoaded } = mountIskBand(nyxProject('in_progress'), false)
    await flushPromises()
    expect(forecastReads()).toBe(0)

    flowLoaded.value = true
    await flushPromises()

    expect(forecastReads()).toBe(1)
  })

  it('never reads the sell forecast of a personal use project', async () => {
    mountIskBand(nyxProject('in_progress', 'owner', { personalUse: true }), true)
    await flushPromises()

    expect(forecastReads()).toBe(0)
  })
})
