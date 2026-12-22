import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiCompanion from '@/components/planetary/PiCompanion.vue'
import { apiRequest } from '@/services/api'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'
import { assignStockTransfers } from '@/utils/planetaryCompanion'
import { planStockTransfers } from '@/utils/planetarySupply'
import { deferred } from '../../deferred'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { supplyResponse } from '../../planetarySupplyFixtures'
import { TRANSFER_DAYS, referenceHolders, transferLaunchpads } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CHECKS_STORAGE_KEY = 'piCompanionChecks'
const OBSOLETE_KEY = 'x'

function storedKeys(): unknown {
  return JSON.parse(localStorage.getItem(CHECKS_STORAGE_KEY) ?? 'null')
}

enableAutoUnmount(afterEach)

describe('PiCompanion obsolete checks', () => {
  it('forgets an obsolete check only once the three data sets are loaded and never while the duration is invalid', async () => {
    const validKey = assignStockTransfers(planStockTransfers(transferLaunchpads(), TRANSFER_DAYS, referenceHolders())).donors[0].recipients[0].lines[0].checkKey
    localStorage.setItem(CHECKS_STORAGE_KEY, JSON.stringify([validKey, OBSOLETE_KEY]))
    setActivePinia(createPinia())
    const inputNeeds = deferred<unknown>()
    const holders = deferred<unknown>()
    const pendingStock = deferred<unknown>()
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === '/planetary/input-needs') return inputNeeds.promise
      if (endpoint === '/planetary/supply-holders') return holders.promise
      if (endpoint === '/planetary/pending-stock') return pendingStock.promise
      return new Promise(() => {})
    })
    const supplyStore = usePlanetarySupplyStore()
    const loads = [supplyStore.fetchInputNeeds(), usePlanetarySupplyHoldersStore().fetchSupplyHolders(), usePlanetaryPendingStockStore().fetchPendingStock()]
    mount(PiCompanion, {
      props: { size: 'column' },
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
    })
    await flushPromises()

    expect(storedKeys()).toEqual([validKey, OBSOLETE_KEY])

    inputNeeds.resolve(supplyResponse(transferLaunchpads()))
    await flushPromises()
    holders.resolve(referenceHolders())
    await flushPromises()

    expect(storedKeys()).toEqual([validKey, OBSOLETE_KEY])

    pendingStock.resolve(pendingStockResponse([]))
    await Promise.all(loads)
    await flushPromises()

    expect(storedKeys()).toEqual([validKey])

    supplyStore.daysInput = ''
    await flushPromises()

    expect(storedKeys()).toEqual([validKey])
  })
})
