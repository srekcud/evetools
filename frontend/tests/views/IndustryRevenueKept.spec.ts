import { defineComponent, h } from 'vue'
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useLedgerStore, type LedgerIndustry } from '@/stores/ledger'
import IndustryRevenue from '@/views/IndustryRevenue.vue'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const SELECTED_DAYS = 90
const OTHER_DAYS = 30
const KEPT_KEY = `/ledger/industry?days=${SELECTED_DAYS}`
const OTHER_KEY = `/ledger/industry?days=${OTHER_DAYS}`
const MARKER = '[data-testid="industry-revenue-refreshing"]'
const MONTH_ROW = '[data-testid="industry-month-row"]'
const EMPTY = '[data-testid="industry-empty"]'
const ERROR_BANNER = '[role="alert"]'

function month(month: string, projectCount: number, profit: number): LedgerIndustry['months'][number] {
  return { month, projectCount, unknownProjectCount: 0, profit, capital: 400_000_000, marginPercent: 30, slotHours: 100, iskPerHour: profit / 100 }
}

function report(days: number, months: LedgerIndustry['months']): LedgerIndustry {
  const profit = months.reduce((total, line) => total + line.profit, 0)
  const projectCount = months.reduce((total, line) => total + line.projectCount, 0)
  return {
    period: { from: '2026-08-09', to: '2026-11-07', days },
    totals: { profit, projectCount, unknownProjectCount: 0, capital: 400_000_000 * months.length, slotHours: 100 * months.length, iskPerHour: null, change: null },
    daily: months.length === 0 ? {} : { '2026-11-03': profit },
    months,
    products: months.length === 0 ? [] : [{ typeId: 22456, typeName: 'Sabre', projectCount, unknownProjectCount: 0, profit, capital: 400_000_000, marginPercent: 30 }],
  }
}

const KEPT_REPORT = report(SELECTED_DAYS, [month('2026-11', 7, 210_000_000), month('2026-10', 5, 95_000_000), month('2026-09', 2, 31_000_000)])
const KEPT_OTHER_PERIOD_REPORT = report(OTHER_DAYS, [month('2026-11', 3, 64_000_000)])
const FRESH_REPORT = report(SELECTED_DAYS, [month('2026-11', 4, 150_000_000), month('2026-10', 1, 20_000_000)])

const FRESH_READ: GatedRoutes = url => (url === `/api${KEPT_KEY}` ? { body: FRESH_REPORT } : undefined)
const FAILING_READ: GatedRoutes = url => (url === `/api${KEPT_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function openRevenue(pinia = createPinia()): VueWrapper {
  setActivePinia(pinia)
  return mount(IndustryRevenue, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }),
        IndustryModuleTabs: true,
        LedgerPeriodSelector: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    monthProjectCounts: wrapper.findAll(MONTH_ROW).map(row => row.findAll('td')[1].text()),
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
    error: wrapper.find(ERROR_BANNER).exists(),
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  localStorage.setItem('jwt_token', 'token-a')
  localStorage.setItem('ledgerSelectedDays', String(SELECTED_DAYS))
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('IndustryRevenue kept report', () => {
  it('shows the kept months with the marker and no skeleton while the server is silent, then the fresh months without the marker', async () => {
    rememberAnswer(KEPT_KEY, KEPT_REPORT)

    const wrapper = openRevenue()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ monthProjectCounts: ['7', '5', '2'], marker: true, skeleton: false, error: false })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ monthProjectCounts: ['4', '1'], marker: false, skeleton: false, error: false })
    expect(recallAnswer(KEPT_KEY)).toEqual(FRESH_REPORT)
  })

  it('shows the failure without the kept months when the read fails, and keeps nothing for the next visit', async () => {
    rememberAnswer(KEPT_KEY, KEPT_REPORT)
    const wrapper = openRevenue()
    await flushPromises()

    await serve(FAILING_READ)

    expect(shown(wrapper)).toMatchObject({ monthProjectCounts: [], marker: false, error: true })
    expect(wrapper.get(ERROR_BANNER).text()).toContain('API error: 500')
    expect(useLedgerStore().error).toContain('API error: 500')
    expect(useLedgerStore().industry).toBeNull()
    expect(recallAnswer(KEPT_KEY)).toBeUndefined()
  })

  it('shows the skeleton without the marker on a first visit, and with no empty message while the kept report has no month, until the fresh read arrives', async () => {
    const firstVisit = openRevenue()
    await flushPromises()

    expect(shown(firstVisit)).toEqual({ monthProjectCounts: [], marker: false, skeleton: true, error: false })

    firstVisit.unmount()
    rememberAnswer(KEPT_KEY, report(SELECTED_DAYS, []))
    const wrapper = openRevenue()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ monthProjectCounts: [], marker: false, skeleton: true, error: false })
    expect(wrapper.find(EMPTY).exists()).toBe(false)

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ monthProjectCounts: ['4', '1'], marker: false, skeleton: false, error: false })
  })

  it('never replaces the report already loaded in the store by a kept answer', async () => {
    const pinia = createPinia()
    const firstVisit = openRevenue(pinia)
    await serve(FRESH_READ)
    expect(shown(firstVisit).monthProjectCounts).toEqual(['4', '1'])
    firstVisit.unmount()
    backend.hold()
    rememberAnswer(KEPT_KEY, KEPT_REPORT)

    const secondVisit = openRevenue(pinia)
    await flushPromises()

    expect(shown(secondVisit)).toEqual({ monthProjectCounts: ['4', '1'], marker: false, skeleton: false, error: false })
  })

  it('ignores the kept report of another number of days', async () => {
    rememberAnswer(OTHER_KEY, KEPT_OTHER_PERIOD_REPORT)

    const wrapper = openRevenue()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ monthProjectCounts: [], marker: false, skeleton: true, error: false })
  })

  it('takes the kept report out of the store when the page closes before the fresh read arrives, and keeps the entry for the next visit', async () => {
    rememberAnswer(KEPT_KEY, KEPT_REPORT)
    const wrapper = openRevenue()
    await flushPromises()
    const store = useLedgerStore()
    expect(store.industry).toEqual(KEPT_REPORT)
    expect(store.isShowingKeptIndustry).toBe(true)

    wrapper.unmount()

    expect(store.industry).toBeNull()
    expect(store.isShowingKeptIndustry).toBe(false)
    expect(recallAnswer(KEPT_KEY)).toEqual(KEPT_REPORT)
  })
})
