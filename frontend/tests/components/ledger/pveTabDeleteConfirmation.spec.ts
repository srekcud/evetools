import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PveTab from '@/components/ledger/PveTab.vue'

const LOOT_SALE_ID = 'loot-sale-1'
const EXPENSE_ID = 'expense-1'

const PVE_INCOME = {
  period: { from: '2026-12-01', to: '2026-12-23', days: 30 },
  lastSyncAt: '2026-12-23T09:00:00+00:00',
  bounties: { total: 0, count: 0, entries: [] },
  lootSales: {
    total: 45_000_000,
    count: 1,
    entries: [{ id: LOOT_SALE_ID, type: 'loot', description: 'Overseer personal effects', amount: 45_000_000, date: '2026-12-21T10:00:00+00:00' }],
  },
  expenses: { total: 320_000, byType: {} },
  profit: 0,
}

const AMMO_EXPENSE = { id: EXPENSE_ID, type: 'ammo', description: 'Scourge Fury Cruise Missile', amount: 320_000, date: '2026-12-20T10:00:00+00:00' }

let deleteCalls: string[] = []

async function mountTab(locale: 'en' | 'fr' = 'en'): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  deleteCalls = []
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.method === 'DELETE') {
      deleteCalls.push(url)
      return new Response(null, { status: 204 })
    }
    if (url.startsWith('/api/pve/income')) return new Response(JSON.stringify(PVE_INCOME), { status: 200 })
    if (url.startsWith('/api/pve/expenses')) return new Response(JSON.stringify([AMMO_EXPENSE]), { status: 200 })
    return new Response(JSON.stringify([]), { status: 200 })
  }))
  const wrapper = mount(PveTab, {
    props: { selectedDays: 30 },
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { teleport: true, PveRevenueGrid: true, DataFreshness: true, AddExpenseDialog: true, AddLootSaleDialog: true, TypeConfigDialog: true, ContractScanDialog: true, LootSaleScanDialog: true },
    },
  })
  await flushPromises()
  return wrapper
}

function deleteButtonOf(wrapper: VueWrapper, rowText: string) {
  const row = wrapper.findAll('div.group').find(candidate => candidate.text().includes(rowText))
  if (row === undefined) throw new Error(`no row for ${rowText}`)
  return row.get('button')
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('PveTab deletions', () => {
  it.each([
    ['loot sale', 'Overseer personal effects', 'Delete this loot sale?', `/api/pve/loot-sales/${LOOT_SALE_ID}`],
    ['expense', 'Scourge Fury Cruise Missile', 'Delete this expense?', `/api/pve/expenses/${EXPENSE_ID}`],
  ])('asks for a confirmation before deleting a %s and deletes it only once confirmed', async (_kind, rowText, title, path) => {
    const wrapper = await mountTab()

    await deleteButtonOf(wrapper, rowText).trigger('click')
    await flushPromises()

    expect(deleteCalls).toEqual([])
    const dialog = wrapper.get('[role="alertdialog"]')
    expect(dialog.text()).toContain(title)
    expect(dialog.text()).toContain(rowText)

    await dialog.findAll('button').find(button => button.text() === 'Delete')?.trigger('click')
    await flushPromises()

    expect(deleteCalls).toEqual([path])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('deletes nothing when the confirmation is cancelled', async () => {
    const wrapper = await mountTab()

    await deleteButtonOf(wrapper, 'Scourge Fury Cruise Missile').trigger('click')
    await flushPromises()
    await wrapper.get('[role="alertdialog"]').findAll('button').find(button => button.text() === 'Cancel')?.trigger('click')
    await flushPromises()

    expect(deleteCalls).toEqual([])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it.each(['Overseer personal effects', 'Scourge Fury Cruise Missile'])('keeps the delete button of %s visible without hover', async rowText => {
    const wrapper = await mountTab()

    const classes = deleteButtonOf(wrapper, rowText).classes()

    expect(classes).not.toContain('opacity-0')
    expect(classes).not.toContain('group-hover:opacity-100')
  })

  it('translates the confirmation in French', async () => {
    const wrapper = await mountTab('fr')

    await deleteButtonOf(wrapper, 'Scourge Fury Cruise Missile').trigger('click')
    await flushPromises()

    const text = wrapper.get('[role="alertdialog"]').text()
    expect(text).toContain('Supprimer cette dépense ?')
    expect(text).not.toContain('Delete this expense?')
  })
})
