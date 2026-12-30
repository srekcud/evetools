import { apiRequest } from '@/services/api'
import { rememberAnswer } from '@/services/keptAnswers'
import { hasFreshKeptAnswer } from '@/services/keptFreshness'

const WARM_WINDOW_MS = 10_000

const warmedAt = new Map<string, number>()

function hasSession(): boolean {
  return localStorage.getItem('jwt_token') !== null
}

function wasWarmedRecently(endpoint: string): boolean {
  const previous = warmedAt.get(endpoint)
  return previous !== undefined && Date.now() - previous < WARM_WINDOW_MS
}

export function warmRead(endpoint: string): void {
  if (!hasSession() || wasWarmedRecently(endpoint) || hasFreshKeptAnswer(endpoint)) return
  warmedAt.set(endpoint, Date.now())

  apiRequest<unknown>(endpoint)
    .then((answer) => {
      if (answer !== null) rememberAnswer(endpoint, answer)
    })
    .catch((error: unknown) => console.warn('Could not warm the page data:', error))
}
