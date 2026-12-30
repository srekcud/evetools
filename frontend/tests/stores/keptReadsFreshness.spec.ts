import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { INDUSTRY_PLACE_ACTIONS_ENDPOINT, INDUSTRY_SLOTS_ENDPOINT } from '@/services/keptEndpoints'
import { KEPT_MIN_AGE_MS, markKeptAnswersStaleBySync } from '@/services/keptFreshness'
import { warmRead } from '@/services/warmReads'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useSlotsStore } from '@/stores/industry/slots'
import { slotTrackerWithoutCharacters } from '../industrySlotsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ONE_MILLISECOND = 1
const SLOTS_AGE_MS = KEPT_MIN_AGE_MS[INDUSTRY_SLOTS_ENDPOINT]
const PLACE_ACTIONS_AGE_MS = KEPT_MIN_AGE_MS[INDUSTRY_PLACE_ACTIONS_ENDPOINT]
const NO_PLACED_ACTIONS: unknown[] = []

function requestsTo(endpoint: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(call => call[0] === endpoint).length
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date('2026-12-30T10:00:00Z'))
  localStorage.setItem('jwt_token', 'token-industry')
  sessionStorage.clear()
  forgetKeptMemory()
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => (
    endpoint === INDUSTRY_SLOTS_ENDPOINT ? slotTrackerWithoutCharacters() : NO_PLACED_ACTIONS
  ))
})

afterEach(() => {
  vi.useRealTimers()
})

describe('slots, kept answer reuse', () => {
  it('does not read again on three navigations within the minimum age', async () => {
    const store = useSlotsStore()

    await store.loadSlots()
    vi.advanceTimersByTime(SLOTS_AGE_MS / 2)
    await store.loadSlots()
    await store.loadSlots()

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(1)
    expect(store.data).not.toBeNull()
    expect(store.isShowingKept).toBe(false)
  })

  it('shows the fresh kept answer to a store that has none yet, without a request', async () => {
    await useSlotsStore().loadSlots()
    setActivePinia(createPinia())
    const reloadedStore = useSlotsStore()

    await reloadedStore.loadSlots()

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(1)
    expect(reloadedStore.data).toEqual(slotTrackerWithoutCharacters())
    expect(reloadedStore.isShowingKept).toBe(false)
  })

  it.each(['industry-jobs', 'industry-job-completed', 'industry-project', 'blueprints', 'character-assets', 'corporation-assets'])(
    'reads once after the %s sync event',
    async (syncType) => {
      const store = useSlotsStore()
      await store.loadSlots()
      vi.advanceTimersByTime(ONE_MILLISECOND)

      markKeptAnswersStaleBySync(syncType)
      vi.advanceTimersByTime(ONE_MILLISECOND)
      await store.loadSlots()
      await store.loadSlots()

      expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(2)
    },
  )

  it('keeps the answer through the event of a sync it does not depend on', async () => {
    const store = useSlotsStore()
    await store.loadSlots()
    vi.advanceTimersByTime(ONE_MILLISECOND)

    markKeptAnswersStaleBySync('market-jita')
    vi.advanceTimersByTime(ONE_MILLISECOND)
    await store.loadSlots()

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(1)
  })

  it('reads once after the minimum age', async () => {
    const store = useSlotsStore()
    await store.loadSlots()

    vi.advanceTimersByTime(SLOTS_AGE_MS)
    await store.loadSlots()
    await store.loadSlots()

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(2)
  })

  it('always reads on an explicit refresh', async () => {
    const store = useSlotsStore()
    await store.loadSlots()

    await store.fetchSlots()

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(2)
  })
})

describe('place actions, kept answer reuse', () => {
  it('reads the open action count once for three pages of the module', async () => {
    const store = useGroupPlaceActionsStore()

    await store.loadOpenActionCount()
    vi.advanceTimersByTime(PLACE_ACTIONS_AGE_MS / 2)
    await store.loadOpenActionCount()
    await store.loadOpenActionCount()

    expect(requestsTo(INDUSTRY_PLACE_ACTIONS_ENDPOINT)).toBe(1)
    expect(store.openActionCount).toBe(0)
    expect(store.openActionCountFailed).toBe(false)
  })

  it('serves the to-do list from the answer the count already read', async () => {
    const store = useGroupPlaceActionsStore()
    await store.loadOpenActionCount()

    await store.loadAll()

    expect(requestsTo(INDUSTRY_PLACE_ACTIONS_ENDPOINT)).toBe(1)
    expect(store.isShowingKept).toBe(false)
  })

  it('reads once after the industry-project sync event', async () => {
    const store = useGroupPlaceActionsStore()
    await store.loadOpenActionCount()
    vi.advanceTimersByTime(ONE_MILLISECOND)

    markKeptAnswersStaleBySync('industry-project')
    vi.advanceTimersByTime(ONE_MILLISECOND)
    await store.loadOpenActionCount()
    await store.loadAll()

    expect(requestsTo(INDUSTRY_PLACE_ACTIONS_ENDPOINT)).toBe(2)
  })

  it('reads once after the minimum age', async () => {
    const store = useGroupPlaceActionsStore()
    await store.loadAll()

    vi.advanceTimersByTime(PLACE_ACTIONS_AGE_MS)
    await store.loadAll()
    await store.loadOpenActionCount()

    expect(requestsTo(INDUSTRY_PLACE_ACTIONS_ENDPOINT)).toBe(2)
  })

  it('always reads on an explicit refresh', async () => {
    const store = useGroupPlaceActionsStore()
    await store.loadAll()

    await store.fetchAll()
    await store.refreshOpenActionCount()

    expect(requestsTo(INDUSTRY_PLACE_ACTIONS_ENDPOINT)).toBe(3)
  })
})

describe('menu hover warm-up, kept answer reuse', () => {
  it('does not warm a read whose kept answer is fresh', async () => {
    await useSlotsStore().loadSlots()
    vi.advanceTimersByTime(SLOTS_AGE_MS / 2)

    warmRead(INDUSTRY_SLOTS_ENDPOINT)
    await vi.advanceTimersByTimeAsync(0)

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(1)
  })

  it('warms a read whose kept answer is older than the minimum age', async () => {
    await useSlotsStore().loadSlots()
    vi.advanceTimersByTime(SLOTS_AGE_MS)

    warmRead(INDUSTRY_SLOTS_ENDPOINT)
    await vi.advanceTimersByTimeAsync(0)

    expect(requestsTo(INDUSTRY_SLOTS_ENDPOINT)).toBe(2)
  })

  it('warms a cheap read that has no minimum age', async () => {
    warmRead('/industry/actions')
    await vi.advanceTimersByTimeAsync(0)

    expect(requestsTo('/industry/actions')).toBe(1)
  })
})
