import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ApiError, apiRequest } from '@/services/api'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import type { PlacedAction } from '@/stores/group-industry/types'
import { deferred } from '../deferred'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ISHTAR_PROJECT_ID = 'project-ishtar-places'

const LAUNCH_RAM_AT_AZBEL: PlacedAction = {
  id: `${ISHTAR_PROJECT_ID}:launch_job:line-ram`,
  projectId: ISHTAR_PROJECT_ID,
  projectName: 'Ishtar batch',
  code: 'launch_job',
  activityType: null,
  bomLineId: 'line-ram',
  typeId: 11478,
  typeName: 'R.A.M.- Starship Tech',
  quantity: 5,
  place: {
    kind: 'station',
    locationId: 1_040_000_000_002,
    name: 'Azbel',
    solarSystemId: 30_000_144,
    solarSystemName: 'Perimeter',
    unknownReason: null,
  },
  here: true,
  access: null,
  reservedByOthers: [],
  jobs: [],
  splitOverhead: null,
}

const SOURCE_ZYDRINE_UNKNOWN_PLACE: PlacedAction = {
  id: `${ISHTAR_PROJECT_ID}:source_material:line-zydrine`,
  projectId: ISHTAR_PROJECT_ID,
  projectName: 'Ishtar batch',
  code: 'source_material',
  activityType: null,
  bomLineId: 'line-zydrine',
  typeId: 39,
  typeName: 'Zydrine',
  quantity: 50,
  place: {
    kind: 'unknown',
    locationId: null,
    name: null,
    solarSystemId: null,
    solarSystemName: null,
    unknownReason: 'market_not_chosen',
  },
  here: null,
  access: null,
  reservedByOthers: [],
  jobs: [],
  splitOverhead: null,
}

const SOURCE_TRITANIUM_AT_JITA_AWAY: PlacedAction = {
  id: `${ISHTAR_PROJECT_ID}:source_material:line-tritanium`,
  projectId: ISHTAR_PROJECT_ID,
  projectName: 'Ishtar batch',
  code: 'source_material',
  activityType: null,
  bomLineId: 'line-tritanium',
  typeId: 34,
  typeName: 'Tritanium',
  quantity: 400,
  place: {
    kind: 'station',
    locationId: 60_003_760,
    name: 'Jita IV - Moon 4 - Caldari Navy Assembly Plant',
    solarSystemId: 30_000_142,
    solarSystemName: 'Jita',
    unknownReason: null,
  },
  here: false,
  access: null,
  reservedByOthers: [],
  jobs: [],
  splitOverhead: null,
}

const REVIEW_JOIN_REQUESTS_ANYWHERE: PlacedAction = {
  id: `${ISHTAR_PROJECT_ID}:review_join_requests:-`,
  projectId: ISHTAR_PROJECT_ID,
  projectName: 'Ishtar batch',
  code: 'review_join_requests',
  activityType: null,
  bomLineId: null,
  typeId: null,
  typeName: null,
  quantity: 2,
  place: {
    kind: 'anywhere',
    locationId: null,
    name: null,
    solarSystemId: null,
    solarSystemName: null,
    unknownReason: null,
  },
  here: null,
  access: null,
  reservedByOthers: [],
  jobs: [],
  splitOverhead: null,
}

const PLACED_ACTIONS = [
  LAUNCH_RAM_AT_AZBEL,
  SOURCE_TRITANIUM_AT_JITA_AWAY,
  SOURCE_ZYDRINE_UNKNOWN_PLACE,
  REVIEW_JOIN_REQUESTS_ANYWHERE,
]

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('group place actions store', () => {
  it('reads the actions of every project while loading and keeps the unknown position as null', async () => {
    const pending = deferred<unknown>()
    vi.mocked(apiRequest).mockReturnValue(pending.promise)
    const store = useGroupPlaceActionsStore()

    void store.fetchAll()
    const whileLoading = { loading: store.loading, actions: store.actions }
    pending.resolve(PLACED_ACTIONS)
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith('/industry/place-actions')
    expect(whileLoading).toEqual({ loading: true, actions: [] })
    expect({ loading: store.loading, error: store.error, actions: store.actions }).toEqual({
      loading: false,
      error: null,
      actions: PLACED_ACTIONS,
    })
    expect(store.actions.map(action => action.here)).toStrictEqual([true, false, null, null])
  })

  it('reads the actions of one project from its own path', async () => {
    vi.mocked(apiRequest).mockResolvedValue([LAUNCH_RAM_AT_AZBEL])
    const store = useGroupPlaceActionsStore()

    await store.fetchOfProject(ISHTAR_PROJECT_ID)

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(`/industry/projects/${ISHTAR_PROJECT_ID}/place-actions`)
    expect({ loading: store.loading, error: store.error, actions: store.actions }).toEqual({
      loading: false,
      error: null,
      actions: [LAUNCH_RAM_AT_AZBEL],
    })
  })

  it('replaces the actions of the previous read with the ones of the next read', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(PLACED_ACTIONS)
    vi.mocked(apiRequest).mockResolvedValueOnce([SOURCE_ZYDRINE_UNKNOWN_PLACE])
    const store = useGroupPlaceActionsStore()

    await store.fetchAll()
    await store.fetchOfProject(ISHTAR_PROJECT_ID)

    expect(store.actions).toEqual([SOURCE_ZYDRINE_UNKNOWN_PLACE])
  })

  it('holds no actions of a project while the actions of every project are being read', async () => {
    const pending = deferred<unknown>()
    vi.mocked(apiRequest).mockResolvedValueOnce([LAUNCH_RAM_AT_AZBEL])
    vi.mocked(apiRequest).mockReturnValueOnce(pending.promise)
    const store = useGroupPlaceActionsStore()
    await store.fetchOfProject(ISHTAR_PROJECT_ID)

    void store.fetchAll()
    const whileLoading = { loading: store.loading, actions: store.actions }
    pending.resolve(PLACED_ACTIONS)
    await flushPromises()

    expect(whileLoading).toEqual({ loading: true, actions: [] })
    expect(store.actions).toEqual(PLACED_ACTIONS)
  })

  it('holds no actions of every project while the actions of one project are being read', async () => {
    const pending = deferred<unknown>()
    vi.mocked(apiRequest).mockResolvedValueOnce(PLACED_ACTIONS)
    vi.mocked(apiRequest).mockReturnValueOnce(pending.promise)
    const store = useGroupPlaceActionsStore()
    await store.fetchAll()

    void store.fetchOfProject(ISHTAR_PROJECT_ID)
    const whileLoading = store.actions
    pending.resolve([LAUNCH_RAM_AT_AZBEL])
    await flushPromises()

    expect(whileLoading).toEqual([])
    expect(store.actions).toEqual([LAUNCH_RAM_AT_AZBEL])
  })

  it('keeps the actions on screen while the same read is refreshed', async () => {
    const pending = deferred<unknown>()
    vi.mocked(apiRequest).mockResolvedValueOnce(PLACED_ACTIONS)
    vi.mocked(apiRequest).mockReturnValueOnce(pending.promise)
    const store = useGroupPlaceActionsStore()
    await store.fetchAll()

    void store.fetchAll()
    const whileRefreshing = store.actions
    pending.resolve([LAUNCH_RAM_AT_AZBEL])
    await flushPromises()

    expect(whileRefreshing).toEqual(PLACED_ACTIONS)
    expect(store.actions).toEqual([LAUNCH_RAM_AT_AZBEL])
  })

  it('exposes the API error instead of empty actions when the cross-project request fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Place actions unavailable'))
    const store = useGroupPlaceActionsStore()

    await store.fetchAll()

    expect({ loading: store.loading, error: store.error, actions: store.actions }).toEqual({
      loading: false,
      error: 'Place actions unavailable',
      actions: [],
    })
  })

  it('exposes the API error when the request of one project fails and clears it on the next success', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('You do not have access to this project'))
    vi.mocked(apiRequest).mockResolvedValueOnce([REVIEW_JOIN_REQUESTS_ANYWHERE])
    const store = useGroupPlaceActionsStore()

    await store.fetchOfProject(ISHTAR_PROJECT_ID)
    const afterFailure = { error: store.error, actions: store.actions }
    await store.fetchOfProject(ISHTAR_PROJECT_ID)

    expect(afterFailure).toEqual({ error: 'You do not have access to this project', actions: [] })
    expect({ error: store.error, actions: store.actions }).toEqual({ error: null, actions: [REVIEW_JOIN_REQUESTS_ANYWHERE] })
  })

  it('counts the open actions of every project without touching the actions held for a project page', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce([LAUNCH_RAM_AT_AZBEL])
    vi.mocked(apiRequest).mockResolvedValueOnce(PLACED_ACTIONS)
    const store = useGroupPlaceActionsStore()

    await store.fetchOfProject(ISHTAR_PROJECT_ID)
    const beforeCount = { count: store.openActionCount, failed: store.openActionCountFailed }
    await store.fetchOpenActionCount()

    expect(beforeCount).toEqual({ count: null, failed: false })
    expect(apiRequest).toHaveBeenLastCalledWith('/industry/place-actions')
    expect({ count: store.openActionCount, failed: store.openActionCountFailed }).toEqual({ count: PLACED_ACTIONS.length, failed: false })
    expect(store.actions).toEqual([LAUNCH_RAM_AT_AZBEL])
  })

  it('does not change the count when one project is read', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(PLACED_ACTIONS)
    vi.mocked(apiRequest).mockResolvedValueOnce([LAUNCH_RAM_AT_AZBEL])
    const store = useGroupPlaceActionsStore()

    await store.fetchOpenActionCount()
    await store.fetchOfProject(ISHTAR_PROJECT_ID)

    expect(store.openActionCount).toBe(PLACED_ACTIONS.length)
  })

  it('updates the count when the actions of every project are read', async () => {
    vi.mocked(apiRequest).mockResolvedValue(PLACED_ACTIONS)
    const store = useGroupPlaceActionsStore()

    await store.fetchAll()

    expect(store.openActionCount).toBe(PLACED_ACTIONS.length)
  })

  it('counts identical launch lines once in the count of the tab', async () => {
    const copyLine = (id: string): PlacedAction => ({ ...LAUNCH_RAM_AT_AZBEL, id, bomLineId: id, typeId: 33_816, typeName: 'Fenrir', quantity: 1 })
    const copies = Array.from({ length: 15 }, (_, index) => copyLine(`copy-${index}`))
    vi.mocked(apiRequest).mockResolvedValue([...copies, SOURCE_ZYDRINE_UNKNOWN_PLACE] as never)
    const store = useGroupPlaceActionsStore()

    await store.fetchOpenActionCount()
    const fromTheCountRead = store.openActionCount
    await store.fetchAll()

    expect({ fromTheCountRead, fromTheFullRead: store.openActionCount, listed: store.actions.length }).toEqual({ fromTheCountRead: 2, fromTheFullRead: 2, listed: 16 })
  })

  it('flags the count as failed, keeps no number, and recovers on the next read', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('boom'))
    vi.mocked(apiRequest).mockResolvedValueOnce([])
    const store = useGroupPlaceActionsStore()

    await store.fetchOpenActionCount()
    const afterFailure = { count: store.openActionCount, failed: store.openActionCountFailed }
    await store.fetchOpenActionCount()

    expect(afterFailure).toEqual({ count: null, failed: true })
    expect({ count: store.openActionCount, failed: store.openActionCountFailed }).toEqual({ count: 0, failed: false })
  })

  describe('access check', () => {
    const REFRESH_PATH = `/industry/projects/${ISHTAR_PROJECT_ID}/structure-access/refresh`

    it('posts to the refresh of the project and waits for the event', async () => {
      vi.mocked(apiRequest).mockResolvedValue({ status: 'queued' } as never)
      const store = useGroupPlaceActionsStore()

      const pending = store.requestAccessCheck(ISHTAR_PROJECT_ID)
      const whileSending = store.accessCheck
      await pending

      expect({ whileSending, afterResponse: store.accessCheck, failure: store.accessCheckFailure }).toEqual({ whileSending: 'sending', afterResponse: 'queued', failure: null })
      expect(apiRequest).toHaveBeenCalledExactlyOnceWith(REFRESH_PATH, { method: 'POST' })
    })

    it('goes back to rest when the check is finished', async () => {
      vi.mocked(apiRequest).mockResolvedValue({ status: 'queued' } as never)
      const store = useGroupPlaceActionsStore()
      await store.requestAccessCheck(ISHTAR_PROJECT_ID)

      store.finishAccessCheck()

      expect(store.accessCheck).toBe('idle')
    })

    it('names the five minutes delay when the server refuses with 429', async () => {
      vi.mocked(apiRequest).mockRejectedValue(new ApiError('slow down', 429))
      const store = useGroupPlaceActionsStore()

      await store.requestAccessCheck(ISHTAR_PROJECT_ID)

      expect({ state: store.accessCheck, failure: store.accessCheckFailure }).toEqual({ state: 'failed', failure: 'cooldown' })
    })

    it('flags any other error, then clears the failure on the next try', async () => {
      vi.mocked(apiRequest).mockRejectedValueOnce(new Error('boom'))
      vi.mocked(apiRequest).mockResolvedValueOnce({ status: 'queued' } as never)
      const store = useGroupPlaceActionsStore()

      await store.requestAccessCheck(ISHTAR_PROJECT_ID)
      const afterFailure = { state: store.accessCheck, failure: store.accessCheckFailure }
      await store.requestAccessCheck(ISHTAR_PROJECT_ID)

      expect(afterFailure).toEqual({ state: 'failed', failure: 'failed' })
      expect({ state: store.accessCheck, failure: store.accessCheckFailure }).toEqual({ state: 'queued', failure: null })
    })
  })
})

describe('open action count requests', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
  })

  it('sends one request when a second page asks for the count while the first read is still running', async () => {
    const read = deferred<PlacedAction[]>()
    vi.mocked(apiRequest).mockReturnValue(read.promise)
    const store = useGroupPlaceActionsStore()

    const first = store.fetchOpenActionCount()
    const second = store.fetchOpenActionCount()
    read.resolve([LAUNCH_RAM_AT_AZBEL])
    await Promise.all([first, second])

    expect({ requests: vi.mocked(apiRequest).mock.calls.length, count: store.openActionCount }).toEqual({ requests: 1, count: 1 })
  })

  it('reads the count once more after the running read when the project changed meanwhile, however many changes', async () => {
    const stale = deferred<PlacedAction[]>()
    vi.mocked(apiRequest).mockReturnValueOnce(stale.promise).mockResolvedValue([LAUNCH_RAM_AT_AZBEL, SOURCE_TRITANIUM_AT_JITA_AWAY])
    const store = useGroupPlaceActionsStore()

    const opened = store.fetchOpenActionCount()
    const changes = [store.refreshOpenActionCount(), store.refreshOpenActionCount()]
    stale.resolve([LAUNCH_RAM_AT_AZBEL])
    await Promise.all([opened, ...changes])

    expect({ requests: vi.mocked(apiRequest).mock.calls.length, count: store.openActionCount }).toEqual({ requests: 2, count: 2 })
  })
})
