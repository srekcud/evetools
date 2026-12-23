import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PveTab from '@/components/ledger/PveTab.vue'

const EXPENSES_ERROR = 'The expenses could not be loaded'
const NO_EXPENSES = 'No expenses'

const PVE_INCOME = {
  period: { from: '2026-12-01', to: '2026-12-23', days: 30 },
  lastSyncAt: '2026-12-23T09:00:00+00:00',
  bounties: { total: 0, count: 0, entries: [] },
  lootSales: { total: 0, count: 0, entries: [] },
  expenses: { total: 0, byType: {} },
  profit: 0,
}

const AMMO_EXPENSE = { id: 'expense-1', type: 'ammo', description: 'Scourge Fury Cruise Missile', amount: 320_000, date: '2026-12-20T10:00:00+00:00' }

async function mountTab(expensesAnswer: () => Response | Promise<Response>): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url.startsWith('/api/pve/income')) return new Response(JSON.stringify(PVE_INCOME), { status: 200 })
    if (url.startsWith('/api/pve/expenses')) return expensesAnswer()
    return new Response(JSON.stringify([]), { status: 200 })
  }))
  const wrapper = mount(PveTab, {
    props: { selectedDays: 30 },
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { PveRevenueGrid: true, DataFreshness: true, AddExpenseDialog: true, AddLootSaleDialog: true, TypeConfigDialog: true, ContractScanDialog: true, LootSaleScanDialog: true },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('PveTab expenses block when the expenses cannot be loaded', () => {
  it('shows an error and an unknown state instead of "No expenses" on a non-OK answer', async () => {
    const wrapper = await mountTab(() => new Response('{}', { status: 500 }))

    expect(wrapper.get('[role="alert"]').text()).toContain(EXPENSES_ERROR)
    expect(wrapper.text()).not.toContain(NO_EXPENSES)
    expect(wrapper.find('[data-testid="pve-expenses-unknown"]').exists()).toBe(true)
  })

  it('does the same when the request throws', async () => {
    const wrapper = await mountTab(() => Promise.reject(new TypeError('network down')))

    expect(wrapper.get('[role="alert"]').text()).toContain(EXPENSES_ERROR)
    expect(wrapper.text()).not.toContain(NO_EXPENSES)
  })

  it('keeps "No expenses" for a successful empty answer and lists the expenses otherwise', async () => {
    const empty = await mountTab(() => new Response(JSON.stringify([]), { status: 200 }))
    expect(empty.text()).toContain(NO_EXPENSES)
    expect(empty.find('[role="alert"]').exists()).toBe(false)
    expect(empty.find('[data-testid="pve-expenses-unknown"]').exists()).toBe(false)

    const filled = await mountTab(() => new Response(JSON.stringify([AMMO_EXPENSE]), { status: 200 }))
    expect(filled.text()).toContain('Scourge Fury Cruise Missile')
    expect(filled.find('[role="alert"]').exists()).toBe(false)
  })
})
