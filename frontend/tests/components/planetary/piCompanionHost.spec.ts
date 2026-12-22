import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import PiCompanionHost from '@/components/planetary/PiCompanionHost.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { supplyResponse } from '../../planetarySupplyFixtures'
import { referenceHolders, transferLaunchpads } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

function pictureInPictureWindowStub(): Window {
  return {
    document: document.implementation.createHTMLDocument('companion'),
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    resizeTo: vi.fn(),
    close: vi.fn(),
    focus: vi.fn(),
  } as unknown as Window
}

afterEach(() => {
  Reflect.deleteProperty(window, 'documentPictureInPicture')
})

describe('PiCompanionHost', () => {
  it('opens the detached window with the pi companion when the store opens and closes it when the store closes', async () => {
    const pictureInPictureWindow = pictureInPictureWindowStub()
    const requestWindow = vi.fn(() => Promise.resolve(pictureInPictureWindow))
    Object.defineProperty(window, 'documentPictureInPicture', { value: { requestWindow }, configurable: true })
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(transferLaunchpads()))
      if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
      if (endpoint === '/planetary/supply-holders') return Promise.resolve(referenceHolders())
      return new Promise(() => {})
    })
    const companion = usePiCompanionStore()
    mount(PiCompanionHost, {
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
    })
    const rendered = () => pictureInPictureWindow.document.querySelectorAll('[data-testid="pi-companion"]').length

    companion.open()
    await flushPromises()

    expect({ requests: requestWindow.mock.calls.length, rendered: rendered(), isOpen: companion.isOpen }).toEqual({ requests: 1, rendered: 1, isOpen: true })

    companion.close()
    await flushPromises()

    expect({ rendered: rendered(), isOpen: companion.isOpen, closed: vi.mocked(pictureInPictureWindow.close).mock.calls.length }).toEqual({ rendered: 0, isOpen: false, closed: 1 })
  })
})
