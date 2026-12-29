import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustryRevenueTab from '@/components/industry/IndustryRevenueTab.vue'
import MemberTable from '@/components/group-industry/MemberTable.vue'
import NewProjectLineRentalOverride from '@/components/group-industry/new-project/NewProjectLineRentalOverride.vue'
import { apiRequest } from '@/services/api'
import type { LineRentalRate } from '@/components/group-industry/lineRentalRates'
import { forgetAllAnswers } from '@/services/keptAnswers'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { GroupMember } from '@/stores/group-industry/types'
import { deferred } from '../../deferred'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SKELETON_ROW = '[data-testid="skeleton-row"]'
const SKELETON_STATUS = '[role="status"]'
const DEFAULT_ROW_COUNT = 6
const LOADING_LABEL = 'Loading...'

const RATES: LineRentalRate[] = [
  { key: 'component_t1', value: 300, unit: 'perRun' },
  { key: 'location_factor', value: 750_000, unit: 'perDay' },
]

function acceptedMember(id: string, name: string): GroupMember {
  return {
    id,
    characterName: name,
    characterId: 2_112_000_000 + id.length,
    corporationId: 98_000_001,
    corporationName: 'Sabre Doctrine Corp',
    role: 'member',
    status: 'accepted',
    totalContributionValue: 0,
    contributionCount: 0,
    joinedAt: '2026-10-20T18:30:00+00:00',
  }
}

function i18n() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

function mountMemberTableWhileLoading(members: GroupMember[]): VueWrapper {
  setActivePinia(createPinia())
  const store = useGroupDistributionStore()
  store.members = members
  vi.spyOn(store, 'fetchMembers').mockResolvedValue(undefined)
  store.loadingMembers = true
  return mount(MemberTable, {
    props: { projectId: 'project-sabre-batch', isAdmin: false, isOwner: false, ownerCorporationId: 98_000_001 },
    global: { plugins: [i18n()], stubs: { ConfirmModal: true } },
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  vi.mocked(apiRequest).mockReset()
})

describe('MemberTable while the members are loading', () => {
  it('draws a skeleton table under the real column headings and no spinner', () => {
    const wrapper = mountMemberTableWhileLoading([])

    expect(wrapper.find(SKELETON_STATUS).text()).toContain(LOADING_LABEL)
    expect(wrapper.findAll('th').map(heading => heading.text())).toEqual(['Character', 'Corporation', 'Role', 'Status', 'Joined', 'Actions'])
    expect(wrapper.findAll(SKELETON_ROW)).toHaveLength(DEFAULT_ROW_COUNT)
    expect(wrapper.find('svg.animate-spin').exists()).toBe(false)
  })

  it('draws as many rows as the members seen last, then the real table once they are loaded', async () => {
    const seenBefore = [acceptedMember('a', 'Aria Solberg'), acceptedMember('bb', 'Brann Holt')]
    mountMemberTableWhileLoading(seenBefore).unmount()

    const wrapper = mountMemberTableWhileLoading([])
    expect(wrapper.findAll(SKELETON_ROW)).toHaveLength(seenBefore.length)

    const store = useGroupDistributionStore()
    store.members = seenBefore
    store.loadingMembers = false
    await flushPromises()

    expect(wrapper.find(SKELETON_STATUS).exists()).toBe(false)
    expect(wrapper.text()).toContain('Aria Solberg')
  })
})

describe('IndustryRevenueTab while the period is loading', () => {
  it('shows a labelled skeleton instead of the empty state, and removes it once the period is answered', async () => {
    const pending = deferred<unknown>()
    vi.mocked(apiRequest).mockReturnValue(pending.promise as never)
    setActivePinia(createPinia())
    const wrapper = mount(IndustryRevenueTab, {
      props: { selectedDays: 30 },
      global: { plugins: [i18n()], stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()

    expect(wrapper.find(SKELETON_STATUS).text()).toContain(LOADING_LABEL)
    expect(wrapper.findAll(SKELETON_ROW).length).toBeGreaterThan(0)
    expect(wrapper.find('[data-testid="industry-empty"]').exists()).toBe(false)

    pending.resolve({
      period: { from: '2026-10-08', to: '2026-11-07', days: 30 },
      totals: { profit: 0, projectCount: 0, unknownProjectCount: 0, capital: 0, slotHours: null, iskPerHour: null, change: null },
      daily: {},
      months: [],
      products: [],
    })
    await flushPromises()

    expect(wrapper.find(SKELETON_STATUS).exists()).toBe(false)
    expect(wrapper.find('[data-testid="industry-empty"]').exists()).toBe(true)
  })
})

describe('NewProjectLineRentalOverride while the rates are loading', () => {
  function mountOverride(loading: boolean): VueWrapper {
    return mount(NewProjectLineRentalOverride, {
      props: { expanded: true, edited: false, loading, unavailable: false, rates: RATES },
      global: { plugins: [i18n()] },
    })
  }

  it('reserves rows for the rates instead of a spinner, and shows the inputs once loaded', () => {
    const whileLoading = mountOverride(true)

    expect(whileLoading.find(SKELETON_STATUS).exists()).toBe(true)
    expect(whileLoading.findAll(SKELETON_ROW).length).toBeGreaterThan(0)
    expect(whileLoading.find('input[type="number"]').exists()).toBe(false)
    expect(whileLoading.find('svg.animate-spin').exists()).toBe(false)

    const loaded = mountOverride(false)
    expect(loaded.find(SKELETON_STATUS).exists()).toBe(false)
    expect(loaded.findAll('input[type="number"]')).toHaveLength(RATES.length)
  })
})
