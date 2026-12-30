const STORAGE_PREFIX = 'evetools.kept:'

interface KeptAnswer {
  token: string
  value: unknown
  at?: number
}

const memory = new Map<string, KeptAnswer>()
const staleSince = new Map<string, number>()
let everythingStaleSince = 0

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
  const serialized = JSON.stringify({ token, value, at: Date.now() })
  memory.set(key, JSON.parse(serialized) as KeptAnswer)
  whenStorageAllows(() => sessionStorage.setItem(STORAGE_PREFIX + key, serialized))
}

export function recallAnswer<T>(key: string): T | undefined {
  const answer = memory.get(key) ?? readStored(key)
  return answer !== undefined && answer.token === sessionToken() ? structuredClone(answer.value) as T : undefined
}

function currentAnswer(key: string): KeptAnswer | undefined {
  const answer = memory.get(key) ?? readStored(key)
  return answer !== undefined && answer.token === sessionToken() ? answer : undefined
}

export function markAnswerStale(key: string): void {
  staleSince.set(key, Date.now())
}

export function markAllAnswersStale(): void {
  everythingStaleSince = Date.now()
}

export function isAnswerYoungerThan(key: string, maxAgeMs: number): boolean {
  const answer = currentAnswer(key)
  if (answer?.at === undefined) return false
  const lastInvalidation = Math.max(staleSince.get(key) ?? 0, staleSince.get(key.split('?')[0]) ?? 0, everythingStaleSince)
  return answer.at > lastInvalidation && Date.now() - answer.at < maxAgeMs
}

export function forgetAnswer(key: string): void {
  memory.delete(key)
  whenStorageAllows(() => sessionStorage.removeItem(STORAGE_PREFIX + key))
}

export function forgetAllAnswers(): void {
  memory.clear()
  staleSince.clear()
  everythingStaleSince = 0
  whenStorageAllows(() => Object.keys(sessionStorage)
    .filter(storageKey => storageKey.startsWith(STORAGE_PREFIX))
    .forEach(storageKey => sessionStorage.removeItem(storageKey)))
}

export function forgetKeptMemory(): void {
  memory.clear()
  staleSince.clear()
  everythingStaleSince = 0
}
