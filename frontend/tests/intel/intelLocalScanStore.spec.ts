import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useIntelLocalScanStore } from '@/stores/intelLocalScan'
import { useIntelPilotsStore } from '@/stores/intelPilots'
import { summaryOf } from './pilotDangerFixtures'
import type { PilotSummary } from '@/intel/pilotDanger'
import type { ResolvedPilot } from '@/intel/pilotRows'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

function resolvedOf(name: string, characterId: number): ResolvedPilot {
  return { name, characterId, corporationId: 2001, corporationName: 'Hollow Order', allianceId: 3001, allianceName: 'Pale Accord' }
}

function namesOf(count: number): string[] {
  return Array.from({ length: count }, (_, index) => `Pilot ${index}`)
}

function answerEverything(unknownNames: string[] = []): void {
  mockedApiRequest.mockImplementation(async (path: string, options?: RequestInit) => {
    if (path === '/intel/pilots/resolve') {
      const names = (JSON.parse(String(options?.body)) as { names: string[] }).names
      return { id: 'resolve', pilots: names.filter(name => !unknownNames.includes(name)).map(name => resolvedOf(name, 10000 + Number(name.replace('Pilot ', '')))) }
    }
    const ids = path.split('ids=')[1].split(',').map(Number)
    return { id: 'pilot-danger', retryAfterSeconds: null, pilots: ids.map(id => summaryOf(id, { score: id % 100 })) as PilotSummary[] }
  })
}

function resolveCalls(): string[][] {
  return mockedApiRequest.mock.calls
    .filter(call => call[0] === '/intel/pilots/resolve')
    .map(call => (JSON.parse(String(call[1]?.body)) as { names: string[] }).names)
}

beforeEach(() => {
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
})

describe('intel local scan store', () => {
  it('resolves the pasted names in batches of 50 and rates the resolved pilots', async () => {
    answerEverything()
    const store = useIntelLocalScanStore()

    await store.scan(namesOf(60).join('\n'))

    expect(resolveCalls().map(batch => batch.length)).toEqual([50, 10])
    expect(store.resolved).toHaveLength(60)
    expect(useIntelPilotsStore().dangers.size).toBe(60)
    expect(store.names).toHaveLength(60)
    expect(store.error).toBeNull()
  })

  it('does not ask the EVE API for a name pasted twice', async () => {
    answerEverything()
    const store = useIntelLocalScanStore()

    await store.scan('Pilot 1\n\npilot 1\n  Pilot 2  ')

    expect(resolveCalls()).toEqual([['Pilot 1', 'Pilot 2']])
  })

  it('does not call the API for a blank paste', async () => {
    const store = useIntelLocalScanStore()

    await store.scan(' \n \n')

    expect(mockedApiRequest).not.toHaveBeenCalled()
    expect(store.names).toEqual([])
  })

  it('reports the names left out beyond the limit', async () => {
    answerEverything()
    const store = useIntelLocalScanStore()

    await store.scan(namesOf(107).join('\n'))

    expect(store.names).toHaveLength(100)
    expect(store.ignoredCount).toBe(7)
  })

  it('leaves an unrecognised name unresolved and rates only the recognised pilots', async () => {
    answerEverything(['Pilot 1'])
    const store = useIntelLocalScanStore()

    await store.scan('Pilot 0\nPilot 1')

    expect(store.resolved.map(pilot => pilot.name)).toEqual(['Pilot 0'])
    expect(useIntelPilotsStore().dangers.size).toBe(1)
  })

  it('keeps the failure of the resolution and rates nothing', async () => {
    mockedApiRequest.mockRejectedValue(new Error('EVE API down'))
    const store = useIntelLocalScanStore()

    await store.scan('Pilot 0')

    expect(store.error).toBe('EVE API down')
    expect(useIntelPilotsStore().dangers.size).toBe(0)
  })

  it('forgets the pasted list and the resolved pilots on clear', async () => {
    answerEverything()
    const store = useIntelLocalScanStore()
    await store.scan('Pilot 0')

    store.clear()

    expect(store.names).toEqual([])
    expect(store.resolved).toEqual([])
    expect(store.ignoredCount).toBe(0)
    expect(store.error).toBeNull()
  })

  it('never writes the pasted list to the browser storage', async () => {
    answerEverything()
    const setItem = vi.spyOn(Storage.prototype, 'setItem')
    const store = useIntelLocalScanStore()

    await store.scan('Pilot 0\nPilot 1')

    expect(setItem).not.toHaveBeenCalled()
    setItem.mockRestore()
  })

  it('drops the answer of an older paste once a newer one was pasted', async () => {
    let releaseFirst: (value: unknown) => void = () => undefined
    mockedApiRequest.mockImplementationOnce(() => new Promise(resolve => {
      releaseFirst = resolve
    }))
    answerEverything()
    const store = useIntelLocalScanStore()

    const first = store.scan('Pilot 0')
    mockedApiRequest.mockImplementation(async (path: string, options?: RequestInit) => {
      if (path === '/intel/pilots/resolve') {
        const names = (JSON.parse(String(options?.body)) as { names: string[] }).names
        return { id: 'resolve', pilots: names.map(name => resolvedOf(name, 20000)) }
      }
      return { id: 'pilot-danger', retryAfterSeconds: null, pilots: [summaryOf(20000)] }
    })
    await store.scan('Pilot 7')
    releaseFirst({ id: 'resolve', pilots: [resolvedOf('Pilot 0', 10000)] })
    await first

    expect(store.resolved.map(pilot => pilot.name)).toEqual(['Pilot 7'])
  })
})
