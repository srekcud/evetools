import { mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ContractScanDialog from '@/components/ledger/pve/ContractScanDialog.vue'
import LootSaleScanDialog from '@/components/ledger/pve/LootSaleScanDialog.vue'
import type { ContractScanResult, LootSaleScanResult, ScanReadFailure } from '@/types/pve'

const EmptyView = { render: () => null }

const UNREADABLE_CONTRACT: ScanReadFailure = { characterName: 'Pilot One', contractId: 214748901, reason: 'esi_error', httpStatus: 503 }
const UNREADABLE_WALLET: ScanReadFailure = { characterName: 'Pilot Two', contractId: null, reason: 'esi_error', httpStatus: null }

function contractScan(overrides: Partial<ContractScanResult>): ContractScanResult {
  return { scannedContracts: 4, scannedTransactions: 2, detectedExpenses: [], readFailures: [], rateLimited: false, ...overrides }
}

function lootScan(overrides: Partial<LootSaleScanResult>): LootSaleScanResult {
  return {
    scannedTransactions: 3,
    scannedContracts: 2,
    scannedProjects: 0,
    detectedSales: [],
    charactersToReconnect: [],
    corporationProjectErrors: [],
    noLootTypesConfigured: false,
    readFailures: [],
    rateLimited: false,
    ...overrides,
  }
}

function plugins(locale: 'en' | 'fr') {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: EmptyView }, { path: '/characters', component: EmptyView }] })
  return { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } }), router], stubs: { teleport: true } }
}

function mountContractDialog(scanResults: ContractScanResult, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(ContractScanDialog, { props: { visible: true, scanResults, isImporting: false, expenseTypes: [] }, global: plugins(locale) })
}

function mountLootDialog(scanResults: LootSaleScanResult, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(LootSaleScanDialog, { props: { visible: true, scanResults, isImporting: false }, global: plugins(locale) })
}

describe.each([
  ['ContractScanDialog', (readFailures: ScanReadFailure[], rateLimited: boolean, locale: 'en' | 'fr' = 'en') => mountContractDialog(contractScan({ readFailures, rateLimited }), locale)],
  ['LootSaleScanDialog', (readFailures: ScanReadFailure[], rateLimited: boolean, locale: 'en' | 'fr' = 'en') => mountLootDialog(lootScan({ readFailures, rateLimited }), locale)],
])('%s unreadable reads', (_name, mountDialog) => {
  it('tells how many items could not be read and which characters are concerned', () => {
    const text = mountDialog([UNREADABLE_CONTRACT, UNREADABLE_WALLET], false).text()

    expect(text).toContain('2 items could not be read, scan again')
    expect(text).toContain('Pilot One, Pilot Two')
  })

  it('uses the singular for one unreadable item', () => {
    expect(mountDialog([UNREADABLE_CONTRACT], false).text()).toContain('1 item could not be read, scan again')
  })

  it('says the scan stopped on a rate limit', () => {
    expect(mountDialog([], true).text()).toContain('ESI rate limit reached, the scan stopped')
  })

  it('shows no notice when every read succeeded', () => {
    const wrapper = mountDialog([], false)

    expect(wrapper.text()).not.toContain('could not be read')
    expect(wrapper.text()).not.toContain('rate limit')
  })

  it('is translated in French', () => {
    const text = mountDialog([UNREADABLE_CONTRACT], true, 'fr').text()

    expect(text).toContain("1 élément n'a pas pu être lu, relance le scan")
    expect(text).toContain('Limite de requêtes ESI atteinte')
  })
})
