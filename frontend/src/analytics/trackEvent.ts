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

export type SaleRecordingSource = 'manual' | 'wallet_transaction'

export interface ProductEvents {
  appraisal_run: Record<string, never>
  industry_project_created: Record<string, never>
  industry_purchase_recorded: Record<string, never>
  industry_sale_recorded: { source: SaleRecordingSource }
  intel_companion_opened: Record<string, never>
  intel_route_computed: Record<string, never>
  manual_sync_requested: { sync_type: ManualSyncType }
  market_price_alert_created: Record<string, never>
  mining_operation_created: Record<string, never>
  pi_layout_imported: Record<string, never>
  pi_plan_template_created: Record<string, never>
  sign_in_completed: Record<string, never>
}

export function trackEvent<Name extends keyof ProductEvents>(name: Name, properties: ProductEvents[Name]): void {
  useAnalyticsStore().capture(name, properties)
}
