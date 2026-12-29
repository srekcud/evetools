import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import PveRevenueGrid from '@/components/revenue/PveRevenueGrid.vue'
import type { PveGrid } from '@/stores/pve'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { gatedBackend, type GatedRoutes } from '../../gatedBackend'

const GRID_30_DAYS = '/api/pve/stats/grid?days=30'
const GRID_7_DAYS = '/api/pve/stats/grid?days=7'
const MARKER = '[data-testid="pve-revenue-refreshing"]'
const SCANNED = { lastScanAt: '2026-11-17T09:00:00+00:00', overdue: false }
const NO_SOURCE = { value: 0, previous: 0, change: null, daily: {}, contributors: [] }

function grid(days: number, bountiesValue: number, expensesValue: number): PveGrid {
  return {
    period: { from: '2026-10-18', to: '2026-11-17', days },
    columns: {
      bounties: { value: bountiesValue, previous: 400_000_000, change: 25, daily: { '2026-11-17': bountiesValue }, contributors: [{ name: 'Main', value: bountiesValue }] },
      ess: NO_SOURCE,
      missions: NO_SOURCE,
      lootSales: { value: 100_000_000, previous: 0, change: null, daily: {}, contributors: null },
      escalations: { value: 0, previous: 0, change: null, daily: {}, contributors: null },
      expenses: { value: expensesValue, previous: 0, change: null, daily: {}, contributors: null },
    },
    net: { value: bountiesValue + 100_000_000 - expensesValue, previous: 400_000_000, change: 35, daily: { '2026-11-17': bountiesValue } },
    scans: { lootSales: SCANNED, expenses: SCANNED },
  }
}

const KEPT_GRID: GatedRoutes = url => (url === GRID_30_DAYS ? { body: grid(30, 500_000_000, 60_000_000) } : undefined)
const FRESH_GRID: GatedRoutes = url => (url === GRID_30_DAYS ? { body: grid(30, 700_000_000, 80_000_000) } : undefined)
const GRID_FAILING: GatedRoutes = url => (url === GRID_30_DAYS ? { status: 500 } : undefined)
const GRID_7_DAYS_SERVED: GatedRoutes = url => (url === GRID_7_DAYS ? { body: grid(7, 150_000_000, 20_000_000) } : undefined)

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

async function openGrid(days: number): Promise<VueWrapper> {
  current?.unmount()
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  const pinia = createPinia()
  setActivePinia(pinia)
  current = mount(PveRevenueGrid, {
    props: { days, neverSynced: false },
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { RouterLink: RouterLinkStub, LoadingSpinner: { template: '<span data-testid="pve-spinner" />' } },
    },
  })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  const bounties = wrapper.find('[data-cell="bounties"]')
  return {
    bounties: bounties.exists() ? bounties.text() : null,
    marker: wrapper.find(MARKER).exists(),
    spinner: wrapper.find('[data-testid="pve-spinner"]').exists(),
  }
}

const KEPT = { bounties: '500.00 M', marker: true, spinner: false }
const WAITING_FIRST_ANSWER = { bounties: null, marker: false, spinner: true }

async function visitThenReturn(days: number): Promise<VueWrapper> {
  await openGrid(30)
  await serve(KEPT_GRID)
  return openGrid(days)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('PveRevenueGrid kept grid', () => {
  it('shows the kept grid of 30 days with the marker before the answer, then the fresh grid without the marker', async () => {
    const wrapper = await visitThenReturn(30)
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(FRESH_GRID)

    expect(shown(wrapper)).toEqual({ bounties: '700.00 M', marker: false, spinner: false })
  })

  it('never shows the kept grid of 30 days when the page is opened for 7 days', async () => {
    const returning = await visitThenReturn(30)
    expect(shown(returning)).toEqual(KEPT)

    const wrapper = await openGrid(7)

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
    await serve(GRID_7_DAYS_SERVED)
    expect(shown(wrapper)).toEqual({ bounties: '150.00 M', marker: false, spinner: false })
  })

  it('shows the error banner without the kept grid when the reread fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn(30)
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(GRID_FAILING)

    expect(wrapper.get('[role="alert"]').text()).toContain('API error: 500')
    expect(shown(wrapper)).toEqual({ bounties: null, marker: false, spinner: false })
    expect(shown(await openGrid(30))).toEqual(WAITING_FIRST_ANSWER)
  })
})
