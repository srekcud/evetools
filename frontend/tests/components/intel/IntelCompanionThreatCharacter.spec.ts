import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { NOW_MS, MINUTE_MS, reportOf } from '../../intel/intelFixtures'

function bannerOf(characterName: string | null, locale: 'en' | 'fr') {
  return mount(IntelCompanionThreat, {
    props: { threat: { report: reportOf(K7_MDS, 2 * MINUTE_MS), jumps: 1, characterName }, nowMs: NOW_MS, feedback: null },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  }).get('[data-testid="intel-companion-threat"]')
}

describe('intel companion threat character', () => {
  it('names the character the jumps are counted from on the detail line', () => {
    expect(bannerOf('Kael Morrow II', 'en').text()).toContain('from Kael Morrow II')
    expect(bannerOf('Kael Morrow II', 'fr').text()).toContain('de Kael Morrow II')
  })

  it('names no character when the threat carries none', () => {
    expect(bannerOf(null, 'en').text()).not.toContain('from ')
  })
})
