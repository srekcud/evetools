import { enableAutoUnmount } from '@vue/test-utils'
import { PRELOAD_PROJECTS_STORAGE_KEY } from '@/utils/startupPreloadPreference'
import { callsTo, mountSettingsAt, stubBackend } from '../../views/Settings/settingsHarness'

const SETTINGS_URL = '/api/me/settings'
const VISIBILITY_URL = '/api/me/corporation/assets/visibility'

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

type MountedSettings = Awaited<ReturnType<typeof mountSettingsAt>>['wrapper']

function preloadToggle(wrapper: MountedSettings) {
  return wrapper.get<HTMLInputElement>('[data-testid="startup-preload-projects"]')
}

function serveSettings(policy: 'never' | 'daily' | 'always') {
  return stubBackend({
    [`GET ${SETTINGS_URL}`]: { startupRefreshPolicy: policy, startupRefreshLastRunAt: null },
    [`GET ${VISIBILITY_URL}`]: NOT_A_DIRECTOR_VISIBILITY,
    [`PATCH ${SETTINGS_URL}`]: { startupRefreshPolicy: 'always', startupRefreshLastRunAt: null },
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
})

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
  document.body.innerHTML = ''
})

describe('Settings account section, preload of the active projects', () => {
  it('offers the French switch under the three choices, off by default, and keeps the choice in the browser across a reload', async () => {
    serveSettings('daily')
    const { wrapper } = await mountSettingsAt('/settings/account', { locale: 'fr' })

    const label = preloadToggle(wrapper).element.closest('label')?.textContent
    const initiallyChecked = preloadToggle(wrapper).element.checked
    const neverChoice = wrapper.get('[data-testid="startup-refresh-policy-never"]')
    await preloadToggle(wrapper).setValue(true)
    const storedWhenOn = localStorage.getItem(PRELOAD_PROJECTS_STORAGE_KEY)
    wrapper.unmount()
    const reopened = await mountSettingsAt('/settings/account', { locale: 'fr' })
    const checkedAfterReload = preloadToggle(reopened.wrapper).element.checked
    await preloadToggle(reopened.wrapper).setValue(false)

    expect(label).toContain('Précharger les projets actifs')
    expect(label).toContain('Pendant le chargement, ouvrir aussi les projets d\'industrie en cours, pour passer de l\'un à l\'autre sans attente.')
    expect(initiallyChecked).toBe(false)
    expect(neverChoice.element.compareDocumentPosition(preloadToggle(reopened.wrapper).element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(storedWhenOn).toBe('true')
    expect(checkedAfterReload).toBe(true)
    expect(localStorage.getItem(PRELOAD_PROJECTS_STORAGE_KEY)).toBe('false')
  })

  it('shows the switch disabled with its explanation while the policy is never, keeps its value, and enables it once a policy is chosen', async () => {
    localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, 'true')
    const calls = serveSettings('never')
    const { wrapper } = await mountSettingsAt('/settings/account', { locale: 'en' })

    const whileNever = { disabled: preloadToggle(wrapper).element.disabled, checked: preloadToggle(wrapper).element.checked }
    const label = preloadToggle(wrapper).element.closest('label')?.textContent
    await wrapper.get('[data-testid="startup-refresh-policy-always"]').setValue(true)
    await vi.waitFor(() => expect(callsTo(calls, 'PATCH', SETTINGS_URL).length).toBe(1))

    expect(label).toContain('Preload active projects')
    expect(label).toContain('Only applies when the refresh at startup is turned on.')
    expect(whileNever).toEqual({ disabled: true, checked: true })
    expect(preloadToggle(wrapper).element.disabled).toBe(false)
    expect(preloadToggle(wrapper).element.checked).toBe(true)
    expect(localStorage.getItem(PRELOAD_PROJECTS_STORAGE_KEY)).toBe('true')
  })
})
