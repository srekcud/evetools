import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { COMPANION_WINDOW_SIZES, COMPANION_WINDOW_SIZE_STORAGE_KEY } from '@/components/group-industry/companionWindowSize'
import PiCompanionHost from '@/components/planetary/PiCompanionHost.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePlanetaryStore } from '@/stores/planetary'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { supplyResponse } from '../../planetarySupplyFixtures'
import { referenceHolders, transferLaunchpads } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const INPUT_NEEDS = '/planetary/input-needs'
const SUPPLY_HOLDERS = '/planetary/supply-holders'
const PENDING_STOCK = '/planetary/pending-stock'
const PLANETARY_SETTINGS = '/planetary/settings'

enableAutoUnmount(afterEach)

afterEach(() => {
  Reflect.deleteProperty(window, 'documentPictureInPicture')
})

function requestedEndpoints(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(call => String(call[0])).sort()
}

describe('PiCompanionHost data refresh and size', () => {
  it('reads the three data sets when the window opens and after each planetary sync while it is open, never once it is closed, and remembers the size it is resized to', async () => {
    const pictureInPictureWindow = {
      document: document.implementation.createHTMLDocument('companion'),
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      resizeTo: vi.fn(),
      close: vi.fn(),
      focus: vi.fn(),
    } as unknown as Window
    Object.defineProperty(window, 'documentPictureInPicture', {
      value: { requestWindow: vi.fn(() => Promise.resolve(pictureInPictureWindow)) },
      configurable: true,
    })
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === INPUT_NEEDS) return Promise.resolve(supplyResponse(transferLaunchpads()))
      if (endpoint === PENDING_STOCK) return Promise.resolve(pendingStockResponse([]))
      if (endpoint === SUPPLY_HOLDERS) return Promise.resolve(referenceHolders())
      return new Promise(() => {})
    })
    const companion = usePiCompanionStore()
    const planetaryStore = usePlanetaryStore()
    mount(PiCompanionHost, {
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
    })

    expect(requestedEndpoints()).toEqual([])

    companion.open()
    await flushPromises()

    expect(requestedEndpoints()).toEqual([INPUT_NEEDS, PENDING_STOCK, PLANETARY_SETTINGS, SUPPLY_HOLDERS])

    planetaryStore.lastSyncAt = '2026-12-22T10:00:00+00:00'
    await flushPromises()

    expect(requestedEndpoints()).toEqual([INPUT_NEEDS, INPUT_NEEDS, PENDING_STOCK, PENDING_STOCK, PLANETARY_SETTINGS, SUPPLY_HOLDERS, SUPPLY_HOLDERS])

    const toggle = pictureInPictureWindow.document.querySelector<HTMLButtonElement>('[data-testid="pi-companion-size-toggle"]')
    expect(toggle).not.toBeNull()
    toggle?.click()
    await flushPromises()

    expect(vi.mocked(pictureInPictureWindow.resizeTo).mock.calls).toEqual([[COMPANION_WINDOW_SIZES.bar.width, COMPANION_WINDOW_SIZES.bar.height]])
    expect(localStorage.getItem(COMPANION_WINDOW_SIZE_STORAGE_KEY)).toBe('bar')
    expect(pictureInPictureWindow.document.querySelectorAll('[data-testid="pi-companion-bar"]')).toHaveLength(1)

    companion.close()
    await flushPromises()
    planetaryStore.lastSyncAt = '2026-12-22T11:00:00+00:00'
    await flushPromises()

    expect(requestedEndpoints()).toHaveLength(7)
  })
})
