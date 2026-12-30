import { mountComposable } from './mountComposable'

const ESI_STATUS_URL = 'https://esi.evetech.net/latest/status/?datasource=tranquility'
const FIVE_MINUTES_MS = 5 * 60 * 1000
const ONE_MINUTE_MS = 60 * 1000
const PLAYERS_ONLINE = 21_000

function okResponse(): Response {
  return new Response(JSON.stringify({ players: PLAYERS_ONLINE, server_version: '1', start_time: '2026-12-30T11:00:00Z', vip: false }), { status: 200 })
}

async function freshComposable() {
  vi.resetModules()
  const { useEsiStatus } = await import('@/composables/useEsiStatus')
  return useEsiStatus
}

function statusReads(fetchSpy: ReturnType<typeof vi.fn>): number {
  return fetchSpy.mock.calls.filter(([url]) => url === ESI_STATUS_URL).length
}

let fetchSpy: ReturnType<typeof vi.fn>

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date('2026-12-30T12:00:00Z'))
  fetchSpy = vi.fn(async () => okResponse())
  vi.stubGlobal('fetch', fetchSpy)
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('useEsiStatus', () => {
  it('reads the ESI status when the first layout mounts', async () => {
    const useEsiStatus = await freshComposable()

    const { result } = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    expect({ reads: statusReads(fetchSpy), players: result.status.value?.players }).toEqual({ reads: 1, players: PLAYERS_ONLINE })
  })

  it('does not read the status again when a page change mounts a new layout within five minutes', async () => {
    const useEsiStatus = await freshComposable()
    const first = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    first.wrapper.unmount()
    await vi.advanceTimersByTimeAsync(ONE_MINUTE_MS)
    const second = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    expect({ reads: statusReads(fetchSpy), players: second.result.status.value?.players }).toEqual({ reads: 1, players: PLAYERS_ONLINE })
  })

  it('reads the status once per five minutes however many layouts are mounted', async () => {
    const useEsiStatus = await freshComposable()
    mountComposable(() => useEsiStatus())
    mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    await vi.advanceTimersByTimeAsync(FIVE_MINUTES_MS)

    expect(statusReads(fetchSpy)).toBe(2)
  })

  it('reads the status again on a layout mounted after the answer is five minutes old', async () => {
    const useEsiStatus = await freshComposable()
    const first = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)
    first.wrapper.unmount()

    await vi.advanceTimersByTimeAsync(FIVE_MINUTES_MS + ONE_MINUTE_MS)
    mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    expect(statusReads(fetchSpy)).toBe(2)
  })

  it('stops reading when no layout is mounted', async () => {
    const useEsiStatus = await freshComposable()
    const only = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    only.wrapper.unmount()
    await vi.advanceTimersByTimeAsync(FIVE_MINUTES_MS * 3)

    expect(statusReads(fetchSpy)).toBe(1)
  })

  it('reports a rate limited ESI as rate limited, not as down', async () => {
    fetchSpy.mockResolvedValue(new Response('', { status: 420 }))
    const useEsiStatus = await freshComposable()

    const { result } = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    expect({ error: result.error.value, rateLimited: result.rateLimited.value }).toEqual({ error: false, rateLimited: true })
  })

  it('reports an unreachable ESI as an error', async () => {
    fetchSpy.mockRejectedValue(new TypeError('network'))
    const useEsiStatus = await freshComposable()

    const { result } = mountComposable(() => useEsiStatus())
    await vi.advanceTimersByTimeAsync(0)

    expect({ error: result.error.value, rateLimited: result.rateLimited.value }).toEqual({ error: true, rateLimited: false })
  })
})
