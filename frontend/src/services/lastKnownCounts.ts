import { recallAnswer, rememberAnswer } from '@/services/keptAnswers'

const KEY_PREFIX = 'count:'

export function rememberCount(key: string, count: number): void {
  rememberAnswer(KEY_PREFIX + key, count)
}

export function recallCount(key: string): number | undefined {
  const count = recallAnswer<unknown>(KEY_PREFIX + key)
  return typeof count === 'number' ? count : undefined
}
