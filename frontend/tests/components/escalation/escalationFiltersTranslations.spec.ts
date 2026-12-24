import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import EscalationFilters from '@/components/escalation/EscalationFilters.vue'
import { expectNoneOf, messageOf } from '../../localeTexts'

const SHAREABLE_ESCALATIONS = 3

enableAutoUnmount(afterEach)

describe('EscalationFilters in french', () => {
  it('words the in-game sale post in french in the share menu and keeps the Discord name', async () => {
    const wrapper = mount(EscalationFilters, {
      global: { plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })] },
      props: {
        statusFilter: 'active',
        visibilityFilter: 'all',
        characterFilter: null,
        characters: [{ eveCharacterId: 2_112_000_001, name: 'Ilyra Castell' }],
        shareableCount: SHAREABLE_ESCALATIONS,
      },
    })

    await wrapper.get(`button[aria-label="${messageOf('fr', 'escalations.shareAll')}"]`).trigger('click')

    const menuText = wrapper.text()
    expect(menuText).toMatch(/WTS/)
    expect(menuText).toMatch(/Discord/)
    expectNoneOf(menuText, ['in-game'])
  })
})
