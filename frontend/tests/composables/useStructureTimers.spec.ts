import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'
import { useStructureTimers, type NewStructureTimer } from '@/composables/useStructureTimers'
import { ARMOR_TIMER, CORPORATION_ALPHA, MANUAL_TIMER, TIMERS_PATH } from '../components/mining-module/structureTimersFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const NEW_TIMER: NewStructureTimer = {
  corporationId: CORPORATION_ALPHA,
  kind: 'armor',
  solarSystemId: 30002659,
  structureName: 'Rock Hollow',
  exitAt: '2027-01-03T18:30:00+00:00',
  note: null,
}

function requests(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([endpoint, options]) => `${options?.method?.toUpperCase() ?? 'GET'} ${endpoint}`)
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('useStructureTimers loading', () => {
  it('loads the timers in the order of the API', async () => {
    vi.mocked(apiRequest).mockResolvedValue([ARMOR_TIMER, MANUAL_TIMER])
    const { timers, hasError, isLoading, load } = useStructureTimers()

    await load()

    expect(requests()).toEqual([`GET ${TIMERS_PATH}`])
    expect(timers.value).toEqual([ARMOR_TIMER, MANUAL_TIMER])
    expect([hasError.value, isLoading.value]).toEqual([false, false])
  })

  it('reads the fields the API leaves out when they are null as null', async () => {
    const { structureName: _name, note: _note, solarSystemName: _system, structureId: _id, ...sparse } = ARMOR_TIMER
    vi.mocked(apiRequest).mockResolvedValue([sparse])
    const { timers, load } = useStructureTimers()

    await load()

    expect(timers.value).toEqual([{ ...ARMOR_TIMER, structureName: null, note: null, solarSystemName: null, structureId: null }])
  })

  it('reports an error and keeps the previous timers when the load fails', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce([ARMOR_TIMER]).mockRejectedValueOnce(new Error('HTTP 500'))
    vi.spyOn(console, 'error').mockImplementation(() => {})
    const { timers, hasError, load } = useStructureTimers()

    await load()
    await load()

    expect(timers.value).toEqual([ARMOR_TIMER])
    expect(hasError.value).toBe(true)
  })

  it('reports an error when the payload is not a list', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ corporations: [] })
    vi.spyOn(console, 'error').mockImplementation(() => {})
    const { timers, hasError, load } = useStructureTimers()

    await load()

    expect(timers.value).toEqual([])
    expect(hasError.value).toBe(true)
  })
})

describe('useStructureTimers writing', () => {
  it('posts a new timer as JSON then reloads the board', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(ARMOR_TIMER).mockResolvedValueOnce([ARMOR_TIMER, MANUAL_TIMER])
    const { timers, create } = useStructureTimers()

    await create(NEW_TIMER)

    expect(requests()).toEqual([`POST ${TIMERS_PATH}`, `GET ${TIMERS_PATH}`])
    expect(JSON.parse(vi.mocked(apiRequest).mock.calls[0][1]?.body as string)).toEqual(NEW_TIMER)
    expect(timers.value).toEqual([ARMOR_TIMER, MANUAL_TIMER])
  })

  it('lets the failure of a creation reach the caller without reloading', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The exit time must be in the future and within 30 days'))
    const { create } = useStructureTimers()

    await expect(create(NEW_TIMER)).rejects.toThrow('within 30 days')
    expect(requests()).toEqual([`POST ${TIMERS_PATH}`])
  })

  it('deletes a timer by id then reloads the board', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(undefined).mockResolvedValueOnce([MANUAL_TIMER])
    const { timers, remove } = useStructureTimers()

    await remove(ARMOR_TIMER.id)

    expect(requests()).toEqual([`DELETE ${TIMERS_PATH}/${ARMOR_TIMER.id}`, `GET ${TIMERS_PATH}`])
    expect(timers.value).toEqual([MANUAL_TIMER])
  })
})

describe('useStructureTimers live updates', () => {
  it('reloads the board when the sync store receives a structure timers message', async () => {
    vi.mocked(apiRequest).mockResolvedValue([ARMOR_TIMER])
    const { load, timers } = useStructureTimers()
    await load()
    vi.mocked(apiRequest).mockClear()
    vi.mocked(apiRequest).mockResolvedValue([ARMOR_TIMER, MANUAL_TIMER])

    useSyncStore().structureTimersSignal += 1
    await flushPromises()

    expect(requests()).toEqual([`GET ${TIMERS_PATH}`])
    expect(timers.value).toEqual([ARMOR_TIMER, MANUAL_TIMER])
  })
})
