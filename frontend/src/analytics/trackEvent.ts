import { useAnalyticsStore } from '@/stores/analytics'

export type ManualSyncType =
  | 'blueprints'
  | 'character-assets'
  | 'character-skills'
  | 'corporation-assets'
  | 'corporation-mining-extractions'
  | 'market-structure'
  | 'mining'
  | 'moon-tax'
  | 'planetary'
  | 'pve'
  | 'wallet-transactions'

export interface ProductEvents {
  appraisal_run: Record<string, never>
  industry_project_created: Record<string, never>
  manual_sync_requested: { sync_type: ManualSyncType }
  sign_in_completed: Record<string, never>
}

export function trackEvent<Name extends keyof ProductEvents>(name: Name, properties: ProductEvents[Name]): void {
  useAnalyticsStore().capture(name, properties)
}
