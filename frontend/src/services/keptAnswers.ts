const STORAGE_PREFIX = 'evetools.kept:'

interface KeptAnswer {
  token: string
  value: unknown
}

const memory = new Map<string, KeptAnswer>()

function sessionToken(): string | null {
  return localStorage.getItem('jwt_token')
}

function whenStorageAllows<T>(access: () => T): T | undefined {
  try {
    return access()
  } catch {
    return undefined
  }
}

function readStored(key: string): KeptAnswer | undefined {
  const stored = whenStorageAllows(() => sessionStorage.getItem(STORAGE_PREFIX + key))
  if (stored === undefined || stored === null) return undefined
  try {
    return JSON.parse(stored) as KeptAnswer
  } catch {
    forgetAnswer(key)
    return undefined
  }
}

export function rememberAnswer(key: string, value: unknown): void {
  const token = sessionToken()
  if (token === null) return
  forgetAnswer(key)
  const serialized = JSON.stringify({ token, value })
  memory.set(key, JSON.parse(serialized) as KeptAnswer)
  whenStorageAllows(() => sessionStorage.setItem(STORAGE_PREFIX + key, serialized))
}

export function recallAnswer<T>(key: string): T | undefined {
  const answer = memory.get(key) ?? readStored(key)
  return answer !== undefined && answer.token === sessionToken() ? structuredClone(answer.value) as T : undefined
}

export function forgetAnswer(key: string): void {
  memory.delete(key)
  whenStorageAllows(() => sessionStorage.removeItem(STORAGE_PREFIX + key))
}

export function forgetAllAnswers(): void {
  memory.clear()
  whenStorageAllows(() => Object.keys(sessionStorage)
    .filter(storageKey => storageKey.startsWith(STORAGE_PREFIX))
    .forEach(storageKey => sessionStorage.removeItem(storageKey)))
}

export function forgetKeptMemory(): void {
  memory.clear()
}
