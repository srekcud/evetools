export const PROFILER_STORAGE_KEY = 'admin_profiler'
export const PROFILER_QUERY_PARAMETER = '_profile'

const PROFILER_ON = '1'

export function isProfilerOn(): boolean {
  try {
    return localStorage.getItem(PROFILER_STORAGE_KEY) === PROFILER_ON
  } catch {
    return false
  }
}

export function setProfilerOn(on: boolean): void {
  try {
    if (on) localStorage.setItem(PROFILER_STORAGE_KEY, PROFILER_ON)
    else localStorage.removeItem(PROFILER_STORAGE_KEY)
  } catch {
    return
  }
}

export function withProfilerParameter(url: string): string {
  if (!isProfilerOn()) return url

  const [path, fragment] = url.split('#', 2) as [string, string | undefined]
  const separator = path.includes('?') ? '&' : '?'
  const profiled = `${path}${separator}${PROFILER_QUERY_PARAMETER}=${PROFILER_ON}`

  return fragment === undefined ? profiled : `${profiled}#${fragment}`
}
