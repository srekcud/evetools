import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useBulkMarketChoice } from '@/composables/useBulkMarketChoice'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

describe('useBulkMarketChoice', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
  })

  it('writes the market of every type in one setup call, then reads the flow again', async () => {
    vi.mocked(apiRequest).mockResolvedValue({})
    const refresh = vi.fn().mockResolvedValue(undefined)
    const { choose } = useBulkMarketChoice(() => 'project-1', refresh)

    await choose({ market: 'jita', typeIds: [34, 35] })

    expect(apiRequest).toHaveBeenCalledTimes(1)
    const [endpoint, options] = vi.mocked(apiRequest).mock.calls[0]
    expect(endpoint).toBe('/industry/projects/project-1/setup')
    expect(options?.method).toBe('POST')
    expect(JSON.parse(String(options?.body))).toEqual({ workStations: {}, markets: { 34: 'jita', 35: 'jita' } })
    expect(refresh).toHaveBeenCalledWith('project-1')
  })

  it('keeps the error and reads nothing again when the write fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Forbidden'))
    const refresh = vi.fn()
    const { choose, error, saving } = useBulkMarketChoice(() => 'project-1', refresh)

    await choose({ market: 'structure', typeIds: [34] })

    expect(error.value).toBe('Forbidden')
    expect(saving.value).toBe(false)
    expect(refresh).not.toHaveBeenCalled()
  })

  it('writes nothing for an empty choice', async () => {
    const refresh = vi.fn()
    const { choose } = useBulkMarketChoice(() => 'project-1', refresh)

    await choose({ market: 'jita', typeIds: [] })

    expect(apiRequest).not.toHaveBeenCalled()
    expect(refresh).not.toHaveBeenCalled()
  })
})
