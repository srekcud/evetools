import { rememberAnswer } from '@/services/keptAnswers'

const EARLIER_VISIT_AGE_MS = 60 * 60 * 1000

export function rememberFromAnEarlierVisit(key: string, value: unknown): void {
  const now = Date.now()
  vi.setSystemTime(now - EARLIER_VISIT_AGE_MS)
  rememberAnswer(key, value)
  vi.useRealTimers()
}
