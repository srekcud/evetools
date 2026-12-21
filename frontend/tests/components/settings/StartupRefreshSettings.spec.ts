import { enableAutoUnmount } from '@vue/test-utils'
import { callsTo, mountSettingsAt, stubBackend } from '../../views/Settings/settingsHarness'
import { formatLikeTheApp } from '../../startupRefreshHarness'

const SETTINGS_URL = '/api/me/settings'
const VISIBILITY_URL = '/api/me/corporation/assets/visibility'
const LAST_RUN_AT = '2026-12-21T07:31:00+00:00'

const NOT_A_DIRECTOR_VISIBILITY = {
  visibleDivisions: [],
  restrictedDivisions: {},
  accessibleDivisions: [],
  players: [],
  directorConnected: false,
  allDivisions: {},
  isDirector: false,
  configuredByName: null,
  updatedAt: null,
}

function policyInput(wrapper: Awaited<ReturnType<typeof mountSettingsAt>>['wrapper'], policy: 'never' | 'daily' | 'always') {
  return wrapper.get<HTMLInputElement>(`[data-testid="startup-refresh-policy-${policy}"]`)
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('Settings account section, data at startup', () => {
  it('offers the three French choices above the inventory visibility block, with never selected and the last run date under once a day', async () => {
    stubBackend({
      [`GET ${SETTINGS_URL}`]: { startupRefreshPolicy: 'never', startupRefreshLastRunAt: LAST_RUN_AT },
      [`GET ${VISIBILITY_URL}`]: NOT_A_DIRECTOR_VISIBILITY,
    })

    const { wrapper } = await mountSettingsAt('/settings/account', { locale: 'fr' })

    const block = wrapper.get('[data-testid="startup-refresh-settings"]')
    expect(block.text()).toContain('Données à l\'ouverture')
    expect(policyInput(wrapper, 'always').element.closest('label')?.textContent).toContain('À chaque ouverture')
    expect(policyInput(wrapper, 'daily').element.closest('label')?.textContent).toContain('Une fois par jour')
    expect(policyInput(wrapper, 'never').element.closest('label')?.textContent).toContain('Jamais')
    expect([policyInput(wrapper, 'always').element.checked, policyInput(wrapper, 'daily').element.checked, policyInput(wrapper, 'never').element.checked]).toEqual([false, false, true])
    expect(wrapper.get('[data-testid="startup-refresh-last-run"]').text()).toContain(formatLikeTheApp(LAST_RUN_AT, 'fr'))
    const visibilityBlock = wrapper.get('[data-testid="settings-account-unavailable"]')
    expect(block.element.compareDocumentPosition(visibilityBlock.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('patches only the chosen policy when the player picks every opening, and shows no date before any run', async () => {
    const calls = stubBackend({
      [`GET ${SETTINGS_URL}`]: { startupRefreshPolicy: 'never', startupRefreshLastRunAt: null },
      [`GET ${VISIBILITY_URL}`]: NOT_A_DIRECTOR_VISIBILITY,
      [`PATCH ${SETTINGS_URL}`]: { startupRefreshPolicy: 'always', startupRefreshLastRunAt: null },
    })
    const { wrapper } = await mountSettingsAt('/settings/account', { locale: 'en' })
    const patchesBeforeTheChoice = callsTo(calls, 'PATCH', SETTINGS_URL).length

    await policyInput(wrapper, 'always').setValue(true)
    await vi.waitFor(() => expect(callsTo(calls, 'PATCH', SETTINGS_URL).length).toBe(1))

    expect(patchesBeforeTheChoice).toBe(0)
    expect(callsTo(calls, 'PATCH', SETTINGS_URL)[0].body).toEqual({ startupRefreshPolicy: 'always' })
    expect(policyInput(wrapper, 'always').element.checked).toBe(true)
    expect(wrapper.get('[data-testid="startup-refresh-settings"]').text()).toContain('Data at startup')
    expect(policyInput(wrapper, 'daily').element.closest('label')?.textContent).toContain('Once a day')
    expect(wrapper.find('[data-testid="startup-refresh-last-run"]').exists()).toBe(false)
  })
})
