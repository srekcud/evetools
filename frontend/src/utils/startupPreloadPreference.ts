export const PRELOAD_PROJECTS_STORAGE_KEY = 'evetools.startupPreloadProjects'

const ENABLED_VALUE = 'true'
const DISABLED_VALUE = 'false'

export function isProjectPreloadEnabled(): boolean {
  try {
    return localStorage.getItem(PRELOAD_PROJECTS_STORAGE_KEY) === ENABLED_VALUE
  } catch {
    return false
  }
}

export function setProjectPreloadEnabled(enabled: boolean): void {
  try {
    localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, enabled ? ENABLED_VALUE : DISABLED_VALUE)
  } catch {
    return
  }
}
