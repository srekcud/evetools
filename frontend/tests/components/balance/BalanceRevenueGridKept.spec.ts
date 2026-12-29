import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import BalanceRevenueGrid from '@/components/balance/BalanceRevenueGrid.vue'
import { useLedgerStore, type MiningGrid } from '@/stores/ledger'
import { recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { gatedBackend } from '../../gatedBackend'

const GRID_KEY = '/ledger/mining/stats/grid?days=30'

function miningGrid(soldValue: number): MiningGrid {
  const column = (value: number) => ({ value, previous: null, change: null, quantity: 1_000, daily: null, contributors: null })
  return {
    period: { from: '2026-10-18', to: '2026-11-17', days: 30 },
    columns: { sold: column(soldValue), corp_project: column(0), unknown: column(0) },
    net: { value: soldValue, previous: null, change: null, daily: {}, contributors: [] },
    missingPriceTypeIds: [],
    corpProjectCountedInPve: false,
  }
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('BalanceRevenueGrid with a kept Mining revenue grid', () => {
  it('never shows the kept Mining grid while reading, then feeds the kept memory with the fresh grid', async () => {
    localStorage.setItem('jwt_token', 'token-a')
    rememberAnswer(GRID_KEY, miningGrid(500_000_000))
    const backend = gatedBackend()
    const pinia = createPinia()
    setActivePinia(pinia)

    const wrapper = mount(BalanceRevenueGrid, {
      props: { days: 30 },
      global: { plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()

    const store = useLedgerStore()
    expect(store.miningGrid).toBeNull()
    expect(store.isShowingKeptMining).toBe(false)
    expect(wrapper.find('[data-testid="mining-refreshing"]').exists()).toBe(false)

    backend.serve(url => (url === `/api${GRID_KEY}` ? { body: miningGrid(700_000_000) } : undefined))
    await flushPromises()

    expect(store.miningGrid).toEqual(miningGrid(700_000_000))
    expect(recallAnswer(GRID_KEY)).toEqual(miningGrid(700_000_000))
  })
})
