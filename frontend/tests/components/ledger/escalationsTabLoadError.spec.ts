import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import EscalationsTab from '@/components/ledger/EscalationsTab.vue'
import { useEscalationStore } from '@/stores/escalation'

const LOAD_ERROR = 'Escalations are unavailable'

enableAutoUnmount(afterEach)

describe('EscalationsTab load error', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('announces the failure as an alert whose retry button loads the escalations again', async () => {
    const escalationStore = useEscalationStore()
    const fetchEscalations = vi.spyOn(escalationStore, 'fetchEscalations').mockImplementation(async () => {
      escalationStore.error = LOAD_ERROR
    })
    vi.spyOn(escalationStore, 'fetchCorpEscalations').mockResolvedValue(undefined as never)
    const wrapper = mount(EscalationsTab, {
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { teleport: true } },
    })
    await flushPromises()
    const callsBeforeRetry = fetchEscalations.mock.calls.length

    const alert = wrapper.get('[role="alert"]')
    await alert.get('button').trigger('click')
    await flushPromises()

    expect({ text: alert.text(), label: alert.get('button').text(), reloaded: fetchEscalations.mock.calls.length > callsBeforeRetry })
      .toEqual({ text: `${LOAD_ERROR}${en.common.actions.retry}`, label: en.common.actions.retry, reloaded: true })
  })
})
