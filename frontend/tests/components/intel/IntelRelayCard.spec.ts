import { mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelRelayCard from '@/components/intel/IntelRelayCard.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { useIntelRelayStore } from '@/stores/intelRelay'

const readerState = vi.hoisted(() => ({ supported: true }))

vi.mock('@/composables/useIntelReader', () => ({
  useIntelReader: () => ({ supported: readerState.supported }),
}))

const SHARE_SWITCH = 0
const RECEIVE_SWITCH = 1

function mountCard(supported: boolean): VueWrapper {
  readerState.supported = supported
  if (supported) vi.stubGlobal('showDirectoryPicker', vi.fn())
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(IntelRelayCard, { global: { plugins: [i18n] } })
}

function switchesOf(wrapper: VueWrapper) {
  return wrapper.findAll('[role="switch"]')
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('intel relay card', () => {
  it('shows the two switches as the settings are, changes and remembers the settings when clicked, and tells that a relayed report lives thirty minutes', async () => {
    const wrapper = mountCard(true)
    const relay = useIntelRelayStore()
    const switches = switchesOf(wrapper)

    expect(switches).toHaveLength(2)
    expect(switches[SHARE_SWITCH].attributes('aria-checked')).toBe('false')
    expect(switches[RECEIVE_SWITCH].attributes('aria-checked')).toBe('true')

    await switches[SHARE_SWITCH].trigger('click')
    await switches[RECEIVE_SWITCH].trigger('click')
    await nextTick()

    expect(relay.settings).toEqual({ share: true, receive: false })
    expect(switchesOf(wrapper)[SHARE_SWITCH].attributes('aria-checked')).toBe('true')
    expect(switchesOf(wrapper)[RECEIVE_SWITCH].attributes('aria-checked')).toBe('false')
    expect(JSON.parse(localStorage.getItem('intel.relay') as string)).toEqual({ share: true, receive: false })
    expect(wrapper.text()).toContain('30 min')
  })

  it('disables sharing, but not receiving, when the browser cannot read the chat logs', () => {
    const unsupported = switchesOf(mountCard(false))
    expect(unsupported[SHARE_SWITCH].attributes('disabled')).toBeDefined()
    expect(unsupported[RECEIVE_SWITCH].attributes('disabled')).toBeUndefined()

    const supported = switchesOf(mountCard(true))
    expect(supported[SHARE_SWITCH].attributes('disabled')).toBeUndefined()
  })
})
