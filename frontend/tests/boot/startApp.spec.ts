import { startApp, type StartAppSteps } from '@/startApp'
import { deferred } from '../deferred'

const calls: string[] = []

function recordedSteps(overrides: Partial<StartAppSteps> = {}) {
  const steps: StartAppSteps = {
    restoreSession: () => { calls.push('restoreSession'); return Promise.resolve() },
    loadLocale: () => { calls.push('loadLocale'); return Promise.resolve() },
    installRouter: () => { calls.push('installRouter') },
    mount: () => { calls.push('mount') },
    routerReady: () => { calls.push('routerReady'); return Promise.resolve() },
    removeShell: () => { calls.push('removeShell') },
    ...overrides,
  }
  return steps
}

describe('startApp', () => {
  beforeEach(() => {
    calls.length = 0
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('mounts the app without waiting for the session read', async () => {
    const session = deferred<void>()
    const steps = recordedSteps({ restoreSession: () => { calls.push('restoreSession'); return session.promise } })

    await startApp(steps)

    expect(calls).toEqual(['restoreSession', 'loadLocale', 'installRouter', 'mount', 'routerReady', 'removeShell'])
  })

  it('starts reading the session before the language is loaded', async () => {
    const language = deferred<void>()
    const steps = recordedSteps({ loadLocale: () => { calls.push('loadLocale'); return language.promise } })

    const started = startApp(steps)
    await Promise.resolve()

    expect(calls).toEqual(['restoreSession', 'loadLocale'])
    language.resolve()
    await started
  })

  it('keeps the static shell until the first navigation is ready', async () => {
    const navigation = deferred<void>()
    const steps = recordedSteps({ routerReady: () => { calls.push('routerReady'); return navigation.promise } })

    const started = startApp(steps)
    await vi.waitFor(() => expect(calls).toContain('routerReady'))

    expect(calls).not.toContain('removeShell')
    navigation.resolve()
    await started
    expect(calls.at(-1)).toBe('removeShell')
  })

  it('removes the shell when the first navigation fails', async () => {
    const steps = recordedSteps({ routerReady: () => Promise.reject(new Error('navigation failed')) })

    await expect(startApp(steps)).rejects.toThrow('navigation failed')

    expect(calls.at(-1)).toBe('removeShell')
  })

  it('mounts the app in the default language when the language fails to load', async () => {
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => undefined)
    const steps = recordedSteps({ loadLocale: () => Promise.reject(new Error('chunk failed')) })

    await startApp(steps)

    expect(calls).toContain('mount')
    expect(consoleError).toHaveBeenCalledWith('Failed to load the interface language:', expect.any(Error))
  })

  it('reports a failed session read and still mounts the app', async () => {
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => undefined)
    const steps = recordedSteps({ restoreSession: () => Promise.reject(new Error('read failed')) })

    await startApp(steps)

    expect(calls).toContain('mount')
    expect(consoleError).toHaveBeenCalledWith('Failed to restore the session:', expect.any(Error))
  })
})
