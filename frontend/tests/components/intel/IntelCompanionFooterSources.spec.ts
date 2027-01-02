import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelCompanionFooter from '@/components/intel/IntelCompanionFooter.vue'
import type { ChatLogReaderState } from '@/composables/useChatLogReader'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { useIntelRelayStore } from '@/stores/intelRelay'

const readerState = ref<ChatLogReaderState>('reading')
const readerCause = ref<string | null>(null)
const chosen = ref<string[]>(['aldarin.intel', 'delve.intel'])

vi.mock('@/composables/useIntelReader', () => ({
  useIntelReader: () => ({ state: readerState, errorCause: readerCause, chosenChannels: chosen }),
}))

function footer(notice: string | null = null, locale: 'en' | 'fr' = 'en') {
  setActivePinia(createPinia())
  const relay = useIntelRelayStore()
  relay.settings = { share: false, receive: true }
  return {
    relay,
    wrapper: mount(IntelCompanionFooter, {
      props: { notice },
      global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
    }),
  }
}

beforeEach(() => {
  readerState.value = 'reading'
  readerCause.value = null
  chosen.value = ['aldarin.intel', 'delve.intel']
  localStorage.clear()
})

describe('intel companion footer sources', () => {
  it('shows the number of chosen channels and the relay state, with no alert', () => {
    const sources = footer().wrapper.get('[data-testid="intel-companion-sources"]')

    expect(sources.text()).toBe('2 channels · relay received')
    expect(sources.attributes('data-problem')).toBe('false')
  })

  it('uses the singular for one channel', () => {
    chosen.value = ['aldarin.intel']

    expect(footer().wrapper.get('[data-testid="intel-companion-sources"]').text()).toBe('1 channel · relay received')
  })

  it('speaks French', () => {
    expect(footer(null, 'fr').wrapper.get('[data-testid="intel-companion-sources"]').text()).toBe('2 canaux · relais reçu')
  })

  it('turns amber when the folder access has to be granted again', () => {
    readerState.value = 'needs-permission'
    const sources = footer().wrapper.get('[data-testid="intel-companion-sources"]')

    expect(sources.text()).toBe('folder access to grant · relay received')
    expect(sources.attributes('data-problem')).toBe('true')
    expect(sources.classes()).toContain('text-amber-200')
  })

  it('turns amber when no channel is chosen', () => {
    chosen.value = []
    const sources = footer().wrapper.get('[data-testid="intel-companion-sources"]')

    expect(sources.text()).toBe('no channel chosen · relay received')
    expect(sources.attributes('data-problem')).toBe('true')
  })

  it('follows the relay settings and a relay load failure', async () => {
    const { wrapper, relay } = footer()
    relay.settings = { share: true, receive: true }
    await nextTick()
    expect(wrapper.get('[data-testid="intel-companion-sources"]').text()).toBe('2 channels · relay received and shared')

    relay.loadError = 'HTTP 502'
    await nextTick()
    const sources = wrapper.get('[data-testid="intel-companion-sources"]')
    expect(sources.text()).toBe('2 channels · relay unreachable')
    expect(sources.attributes('data-problem')).toBe('true')
    expect(sources.attributes('title')).toContain('HTTP 502')
  })

  it('puts the reader error cause in the tooltip', () => {
    readerState.value = 'error'
    readerCause.value = 'NotFoundError: folder gone'

    expect(footer().wrapper.get('[data-testid="intel-companion-sources"]').attributes('title')).toContain('NotFoundError: folder gone')
  })
})

describe('intel companion footer notice', () => {
  it('shows the window notice on one truncated line with the full text in a tooltip', () => {
    const text = 'Picture-in-Picture is not available: the companion opened as a popup.'
    const notice = footer(text).wrapper.get('[data-testid="intel-companion-notice"]')

    expect(notice.text()).toBe(text)
    expect(notice.attributes('title')).toBe(text)
    expect(notice.attributes('role')).toBe('status')
    expect(notice.find('.truncate').exists()).toBe(true)
  })

  it('shows no notice line without a window notice', () => {
    expect(footer().wrapper.find('[data-testid="intel-companion-notice"]').exists()).toBe(false)
  })

  it('keeps the range selector and the mute button next to the sources', () => {
    const { wrapper } = footer()

    expect(wrapper.find('[data-testid="intel-companion-threshold"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="intel-companion-mute"]').exists()).toBe(true)
  })
})
