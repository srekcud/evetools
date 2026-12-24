import { createPinia, setActivePinia } from 'pinia'
import { releaseCompanionWindow } from '@/composables/companionWindowOwner'
import { useDetachedWindow } from '@/composables/useDetachedWindow'
import { useToast } from '@/composables/useToast'
import { i18n } from '@/i18n'
import { useMiningCompanionStore } from '@/stores/miningCompanion'
import { openCompanionWindow } from '@/views/MiningSite/miningCompanion'

vi.mock(import('@/views/MiningSite/miningCompanion'), async importOriginal => ({
  ...(await importOriginal()),
  openCompanionWindow: vi.fn(),
}))

const BAR_SIZE = { width: 440, height: 72 }
const SITE_TARGET = { siteId: '0198f1e0-7c1a-7a52-9d3e-5b6a1c2d3e4f', operationId: null }
const MINING_CLOSED_KEY = 'companionWindow.replaced.mining'
const GROUP_CLOSED_KEY = 'companionWindow.replaced.group'
const PI_CLOSED_KEY = 'companionWindow.replaced.pi'

function fakeWindow(): Window {
  return {
    document: document.implementation.createHTMLDocument('companion'),
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    focus: vi.fn(),
    resizeTo: vi.fn(),
    close: vi.fn(),
  } as unknown as Window
}

function toastMessages(): string[] {
  return useToast().toasts.value.map(toast => toast.message)
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  useToast().toasts.value = []
  releaseCompanionWindow('mining')
  releaseCompanionWindow('group')
  releaseCompanionWindow('pi')
  releaseCompanionWindow('intel')
  Reflect.deleteProperty(window, 'documentPictureInPicture')
  vi.mocked(openCompanionWindow).mockReset()
})

afterEach(() => {
  vi.restoreAllMocks()
})

describe('pi companion window ownership', () => {
  it('closes the mining and the group companions held in popups when the pi companion opens in picture-in-picture, then lets the mining companion replace the pi companion', async () => {
    const mining = useMiningCompanionStore()
    vi.mocked(openCompanionWindow).mockResolvedValue({ kind: 'popup', window: fakeWindow(), notice: null, cause: null })
    await mining.detach(SITE_TARGET)
    const group = useDetachedWindow('group')
    vi.spyOn(window, 'open').mockReturnValue(fakeWindow())
    await group.open(BAR_SIZE)
    expect({ miningKind: mining.windowKind, groupKind: group.kind.value, toasts: toastMessages() }).toEqual({ miningKind: 'popup', groupKind: 'popup', toasts: [] })
    const pi = useDetachedWindow('pi')
    Object.defineProperty(window, 'documentPictureInPicture', {
      value: { requestWindow: vi.fn().mockResolvedValue(fakeWindow()) },
      configurable: true,
    })

    await pi.open(BAR_SIZE)

    expect({
      miningWindow: mining.companionWindow,
      groupOpen: group.isOpen.value,
      piOpen: pi.isOpen.value,
      toasts: toastMessages(),
    }).toEqual({
      miningWindow: null,
      groupOpen: false,
      piOpen: true,
      toasts: [i18n.global.t(MINING_CLOSED_KEY), i18n.global.t(GROUP_CLOSED_KEY)],
    })

    vi.mocked(openCompanionWindow).mockResolvedValue({ kind: 'pip', window: fakeWindow(), notice: null, cause: null })
    await mining.detach(SITE_TARGET)

    expect({ piOpen: pi.isOpen.value, piKind: pi.kind.value, miningKind: mining.windowKind, toasts: toastMessages() }).toEqual({
      piOpen: false,
      piKind: null,
      miningKind: 'pip',
      toasts: [i18n.global.t(MINING_CLOSED_KEY), i18n.global.t(GROUP_CLOSED_KEY), i18n.global.t(PI_CLOSED_KEY)],
    })
  })
})
