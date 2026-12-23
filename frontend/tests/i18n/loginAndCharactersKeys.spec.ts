import { messageOf } from '../localeTexts'

const UNTRANSLATED_AUTH_KEYS = [
  'auth.connectingToEve',
  'auth.secureAuth',
  'auth.noCredentialsShared',
  'auth.authFailed',
  'auth.authError',
  'auth.authFailedMaintenance',
  'auth.cannotConnect',
  'auth.failedRedirect',
  'auth.failedAddCharacter',
  'auth.eveMaintenanceTitle',
  'auth.cannotReachEsi',
  'auth.esiDegraded',
  'auth.esiMaintenanceMode',
]

const NEW_KEYS = [
  'auth.tagline',
  'auth.ssoButtonAlt',
  'characters.remove.title',
  'characters.remove.subtitle',
  'characters.remove.message',
  'characters.remove.confirmLabel',
  'characters.setMain.title',
  'characters.setMain.subtitle',
  'characters.setMain.message',
  'characters.setMain.differentCorporation',
  'characters.setMain.confirmLabel',
  'characters.errors.loadFailed',
  'characters.errors.deleteFailed',
  'characters.errors.setMainFailed',
  'characters.errors.redirectFailed',
  'characters.errors.connectionError',
]

describe('Login and Characters locale keys', () => {
  it.each(UNTRANSLATED_AUTH_KEYS)('translates %s into French', key => {
    expect(messageOf('fr', key)).not.toBe(messageOf('en', key))
  })

  it.each(NEW_KEYS)('defines %s in both locales with a French text that differs from English', key => {
    expect(messageOf('en', key).length).toBeGreaterThan(0)
    expect(messageOf('fr', key)).not.toBe(messageOf('en', key))
  })

  it('keeps the character name placeholder in both removal and set-main messages', () => {
    for (const locale of ['fr', 'en'] as const) {
      expect(messageOf(locale, 'characters.remove.message')).toContain('{name}')
      expect(messageOf(locale, 'characters.setMain.message')).toContain('{name}')
    }
  })
})
