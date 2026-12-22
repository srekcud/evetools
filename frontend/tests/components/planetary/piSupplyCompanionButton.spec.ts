import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { referenceLaunchpad, supplyResponse } from '../../planetarySupplyFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

describe('PiSupplyTab companion button', () => {
  it('opens the pi companion when the companion button is clicked', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse([referenceLaunchpad()]))
      if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
      return new Promise(() => {})
    })
    const companion = usePiCompanionStore()
    const wrapper = mount(PiSupplyTab, {
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
    })
    await flushPromises()

    const buttons = wrapper.findAll('[data-testid="pi-supply-companion"]')
    expect(buttons).toHaveLength(1)
    expect(companion.isOpen).toBe(false)

    await buttons[0].trigger('click')

    expect(companion.isOpen).toBe(true)
  })
})
