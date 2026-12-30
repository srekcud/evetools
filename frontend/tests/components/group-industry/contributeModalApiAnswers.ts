import type { PurchaseSuggestions } from '@/stores/group-industry/types'

const PURCHASE_SUGGESTIONS_PATH = '/purchase-suggestions'

export const NO_PURCHASE_SUGGESTIONS: PurchaseSuggestions = { id: 'purchase-suggestions', suggestions: [], totalCount: 0, walletReadings: [] }

export function answerWithNoPurchaseSuggestion(endpoint: string): Promise<unknown> {
  return Promise.resolve(endpoint.endsWith(PURCHASE_SUGGESTIONS_PATH) ? NO_PURCHASE_SUGGESTIONS : {})
}
