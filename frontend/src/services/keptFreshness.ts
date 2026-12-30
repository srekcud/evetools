import {
  INDUSTRY_PLACE_ACTIONS_ENDPOINT,
  INDUSTRY_SLOTS_ENDPOINT,
} from '@/services/keptEndpoints'
import { isAnswerYoungerThan, markAnswerStale } from '@/services/keptAnswers'

const FIVE_MINUTES_MS = 5 * 60 * 1000

export const KEPT_MIN_AGE_MS: Readonly<Record<string, number>> = {
  [INDUSTRY_SLOTS_ENDPOINT]: FIVE_MINUTES_MS,
  [INDUSTRY_PLACE_ACTIONS_ENDPOINT]: FIVE_MINUTES_MS,
}

export const KEPT_ENDPOINTS_REFRESHED_BY_SYNC: Readonly<Record<string, readonly string[]>> = {
  'industry-jobs': [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
  'industry-job-completed': [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
  'industry-project': [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
  blueprints: [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
  'character-assets': [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
  'corporation-assets': [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT],
}

export function hasFreshKeptAnswer(endpoint: string): boolean {
  const minimumAgeMs = KEPT_MIN_AGE_MS[endpoint]
  return minimumAgeMs !== undefined && isAnswerYoungerThan(endpoint, minimumAgeMs)
}

export function markKeptAnswersStaleBySync(syncType: string): void {
  KEPT_ENDPOINTS_REFRESHED_BY_SYNC[syncType]?.forEach(markAnswerStale)
}
