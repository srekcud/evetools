import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ProductionOpportunitiesCard from '@/components/industry/ProductionOpportunitiesCard.vue'
import { apiRequest } from '@/services/api'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { INDUSTRY_OPPORTUNITIES_ENDPOINT } from '@/services/keptEndpoints'
import { KEPT_MIN_AGE_MS, markKeptAnswersStaleBySync } from '@/services/keptFreshness'
import { useOpportunitiesStore } from '@/stores/industry/opportunities'
import { useStructuresStore } from '@/stores/industry/structures'
import type { ProductionOpportunitiesResponse } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ONE_MILLISECOND = 1
const OPPORTUNITIES_AGE_MS = KEPT_MIN_AGE_MS[INDUSTRY_OPPORTUNITIES_ENDPOINT]
const ALL_BY_WEEK = '/industry/opportunities?market=all&sort=week'
const ALL_BY_HOUR = '/industry/opportunities?market=all&sort=hour'
const NO_CAPITAL = null
const CAPITAL_CAP = 59_500_000
const SKILLS_SYNC_ENDPOINT = '/industry/character-skills/sync'

const ANSWER: ProductionOpportunitiesResponse = {
  capitalCap: null,
  capitalStructureName: 'Perimeter - Tranquility Trade Hub',
  freeSlots: { manufacturing: 14, reaction: 3 },
  sellShareOfDailyVolume: 0.1,
  salesFeesKnown: true,
  unknownProductCount: 0,
  charactersToReconnect: [],
  rows: [],
}

function opportunityRequests(): string[] {
  return vi.mocked(apiRequest).mock.calls
    .map(([endpoint]) => endpoint as string)
    .filter(endpoint => endpoint.startsWith(INDUSTRY_OPPORTUNITIES_ENDPOINT))
}

function answerEverything(): void {
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => (
    endpoint === SKILLS_SYNC_ENDPOINT ? { characters: [], failedCharacters: [] } : ANSWER
  )) as never)
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date('2026-12-30T10:00:00Z'))
  localStorage.setItem('jwt_token', 'token-opportunities')
  sessionStorage.clear()
  forgetKeptMemory()
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  answerEverything()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('production opportunities, kept answer reuse', () => {
  it('sends a single request across two visits within the minimum age', async () => {
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })

    const firstVisit = mount(ProductionOpportunitiesCard, { global: { plugins: [i18n] } })
    await flushPromises()
    firstVisit.unmount()
    vi.advanceTimersByTime(OPPORTUNITIES_AGE_MS / 2)
    const secondVisit = mount(ProductionOpportunitiesCard, { global: { plugins: [i18n] } })
    await flushPromises()

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK])
    expect(secondVisit.find('[data-testid="opportunities-empty"]').exists()).toBe(true)
  })

  it('shows the fresh kept answer to a store that has none yet, without a request', async () => {
    await useOpportunitiesStore().fetchOpportunities('all', 'week', NO_CAPITAL)
    setActivePinia(createPinia())
    const reloadedStore = useOpportunitiesStore()

    await reloadedStore.fetchOpportunities('all', 'week', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK])
    expect(reloadedStore.result).toEqual(ANSWER)
  })

  it('keeps one answer per sort and per capital', async () => {
    const store = useOpportunitiesStore()

    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    await store.fetchOpportunities('all', 'hour', NO_CAPITAL)
    await store.fetchOpportunities('all', 'week', CAPITAL_CAP)
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    await store.fetchOpportunities('all', 'hour', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK, ALL_BY_HOUR, `${ALL_BY_WEEK}&capital=${CAPITAL_CAP}`])
  })

  it('reads again after the minimum age', async () => {
    const store = useOpportunitiesStore()
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)

    vi.advanceTimersByTime(OPPORTUNITIES_AGE_MS)
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK, ALL_BY_WEEK])
  })

  it.each(['market-jita', 'market-structure', 'industry-jobs', 'industry-job-completed'])(
    'reads again once after the %s sync event, whatever the sort',
    async (syncType) => {
      const store = useOpportunitiesStore()
      await store.fetchOpportunities('all', 'week', NO_CAPITAL)
      await store.fetchOpportunities('all', 'hour', NO_CAPITAL)
      vi.advanceTimersByTime(ONE_MILLISECOND)

      markKeptAnswersStaleBySync(syncType)
      vi.advanceTimersByTime(ONE_MILLISECOND)
      await store.fetchOpportunities('all', 'week', NO_CAPITAL)
      await store.fetchOpportunities('all', 'week', NO_CAPITAL)
      await store.fetchOpportunities('all', 'hour', NO_CAPITAL)

      expect(opportunityRequests()).toEqual([ALL_BY_WEEK, ALL_BY_HOUR, ALL_BY_WEEK, ALL_BY_HOUR])
    },
  )

  it('keeps the answer through the event of a sync it does not depend on', async () => {
    const store = useOpportunitiesStore()
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    vi.advanceTimersByTime(ONE_MILLISECOND)

    markKeptAnswersStaleBySync('pve')
    vi.advanceTimersByTime(ONE_MILLISECOND)
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK])
  })

  it('reads again after the skills of the characters are synchronized', async () => {
    const store = useOpportunitiesStore()
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    vi.advanceTimersByTime(ONE_MILLISECOND)

    await useStructuresStore().syncCharacterSkills()
    vi.advanceTimersByTime(ONE_MILLISECOND)
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK, ALL_BY_WEEK])
  })

  it('does not keep a failed read', async () => {
    const store = useOpportunitiesStore()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('boom'))
    await store.fetchOpportunities('all', 'week', NO_CAPITAL)
    expect(store.error).toBe('boom')
    expect(store.result).toBeNull()

    await store.fetchOpportunities('all', 'week', NO_CAPITAL)

    expect(opportunityRequests()).toEqual([ALL_BY_WEEK, ALL_BY_WEEK])
    expect(store.error).toBeNull()
    expect(store.result).toEqual(ANSWER)
  })
})
