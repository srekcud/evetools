import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelAlertsCard from '@/components/intel/IntelAlertsCard.vue'
import IntelCompanionFooter from '@/components/intel/IntelCompanionFooter.vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { ALERT_SETTINGS_STORAGE_KEY, DEFAULT_ALERT_SETTINGS } from '@/intel/alertSettings'
import { playAlertSound } from '@/intel/alertSound'

vi.mock('@/intel/alertSound', () => ({ playAlertSound: vi.fn() }))

function mountWith<T extends typeof IntelAlertsCard | typeof IntelCompanionFooter>(component: T, locale: 'en' | 'fr' = 'en') {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(component, { global: { plugins: [i18n] } })
}

beforeEach(() => {
  vi.mocked(playAlertSound).mockReset()
  localStorage.clear()
  const { alertSettings, soundMutedForSession } = useIntelAlertSettings()
  alertSettings.value = { ...DEFAULT_ALERT_SETTINGS }
  soundMutedForSession.value = false
})

describe('intel alerts card sound controls', () => {
  it('plays the test sound at the chosen volume', async () => {
    const { alertSettings } = useIntelAlertSettings()
    alertSettings.value.soundVolume = 0.4
    const wrapper = mountWith(IntelAlertsCard)

    await wrapper.get('[data-testid="intel-alerts-test-sound"]').trigger('click')

    expect(playAlertSound).toHaveBeenCalledTimes(1)
    expect(playAlertSound).toHaveBeenCalledWith(0.4)
  })

  it('changes the volume from the slider and remembers it in the alert settings', async () => {
    const wrapper = mountWith(IntelAlertsCard)

    await wrapper.get('[data-testid="intel-alerts-volume"]').setValue('25')
    await nextTick()

    expect(useIntelAlertSettings().alertSettings.value.soundVolume).toBe(0.25)
    expect(JSON.parse(localStorage.getItem(ALERT_SETTINGS_STORAGE_KEY) ?? '{}').soundVolume).toBe(0.25)
  })

  it('shows the current volume on the slider in percent', () => {
    useIntelAlertSettings().alertSettings.value.soundVolume = 0.6
    const wrapper = mountWith(IntelAlertsCard)

    expect((wrapper.get('[data-testid="intel-alerts-volume"]').element as HTMLInputElement).value).toBe('60')
  })

  it('labels the test button in both languages', () => {
    expect(mountWith(IntelAlertsCard).get('[data-testid="intel-alerts-test-sound"]').text()).toBe('Test sound')
    expect(mountWith(IntelAlertsCard, 'fr').get('[data-testid="intel-alerts-test-sound"]').text()).toBe('Tester le son')
  })
})

describe('intel companion footer test sound', () => {
  it('plays the test sound at the chosen volume', async () => {
    useIntelAlertSettings().alertSettings.value.soundVolume = 0.7
    const wrapper = mountWith(IntelCompanionFooter)

    await wrapper.get('[data-testid="intel-companion-test-sound"]').trigger('click')

    expect(playAlertSound).toHaveBeenCalledWith(0.7)
  })

  it('plays the test sound even when the alerts are muted for the session', async () => {
    useIntelAlertSettings().soundMutedForSession.value = true
    const wrapper = mountWith(IntelCompanionFooter)

    await wrapper.get('[data-testid="intel-companion-test-sound"]').trigger('click')

    expect(playAlertSound).toHaveBeenCalledTimes(1)
  })

  it('hides the test button when the sound alerts are off', () => {
    useIntelAlertSettings().alertSettings.value.soundEnabled = false
    const wrapper = mountWith(IntelCompanionFooter)

    expect(wrapper.find('[data-testid="intel-companion-test-sound"]').exists()).toBe(false)
  })

  it('keeps the mute toggle working', async () => {
    const wrapper = mountWith(IntelCompanionFooter)

    await wrapper.get('[data-testid="intel-companion-mute"]').trigger('click')

    expect(useIntelAlertSettings().soundMutedForSession.value).toBe(true)
    expect(playAlertSound).not.toHaveBeenCalled()
  })
})
