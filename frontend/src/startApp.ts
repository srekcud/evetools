export interface StartAppSteps {
  restoreSession: () => Promise<void>
  loadLocale: () => Promise<void>
  installRouter: () => void
  mount: () => void
  routerReady: () => Promise<unknown>
  removeShell: () => void
}

export async function startApp(steps: StartAppSteps): Promise<void> {
  steps.restoreSession().catch((error: unknown) => console.error('Failed to restore the session:', error))
  try {
    await steps.loadLocale()
  } catch (error) {
    console.error('Failed to load the interface language:', error)
  }
  steps.installRouter()
  steps.mount()
  try {
    await steps.routerReady()
  } finally {
    steps.removeShell()
  }
}
