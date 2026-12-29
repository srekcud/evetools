import type { RouteLocationResolved } from 'vue-router'
import { storedLedgerPeriodDays } from '@/composables/useLedgerPeriod'
import { useAuthStore } from '@/stores/auth'
import { initialAssetCharacterId, readAssetFilterQuery, readLastCharacterId } from '@/utils/assetFilterQuery'
import {
  CORPORATION_ASSETS_PATH,
  DASHBOARD_NET_WORTH_ENDPOINT,
  DASHBOARD_WALLETS_ENDPOINT,
  INDUSTRY_ACTIONS_ENDPOINT,
  INDUSTRY_MY_PROJECTS_ENDPOINT,
  INDUSTRY_SLOTS_ENDPOINT,
  INDUSTRY_STOCKPILE_STATUS_ENDPOINT,
  INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT,
  PLANETARY_COLONIES_ENDPOINT,
  PLANETARY_SLOTS_ENDPOINT,
  PLANETARY_STATS_ENDPOINT,
  assetsSummaryEndpoint,
  characterAssetsPath,
  miningEntriesEndpoint,
  miningGridEndpoint,
  miningStatsEndpoint,
  pveGridEndpoint,
} from '@/services/keptEndpoints'

const WARMED_READS: Readonly<Record<string, readonly string[]>> = {
  dashboard: [DASHBOARD_WALLETS_ENDPOINT, DASHBOARD_NET_WORTH_ENDPOINT],
  industry: [
    INDUSTRY_ACTIONS_ENDPOINT,
    INDUSTRY_SLOTS_ENDPOINT,
    INDUSTRY_MY_PROJECTS_ENDPOINT,
    INDUSTRY_STOCKPILE_STATUS_ENDPOINT,
    INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT,
  ],
  planetary: [PLANETARY_COLONIES_ENDPOINT, PLANETARY_STATS_ENDPOINT, PLANETARY_SLOTS_ENDPOINT],
}

const MINING_SEASON_TAB = 'season'
const FORMER_ASSETS_CONTRACTS_TAB = 'contracts'

function ledgerPeriodDays(): number | null {
  const days = storedLedgerPeriodDays()
  return Number.isInteger(days) ? days : null
}

function miningReads(target: RouteLocationResolved): readonly string[] {
  const days = ledgerPeriodDays()
  if (days === null || target.query.tab === MINING_SEASON_TAB) return []
  return [miningEntriesEndpoint(days), miningStatsEndpoint(days), miningGridEndpoint(days)]
}

function pveReads(): readonly string[] {
  const days = ledgerPeriodDays()
  return days === null ? [] : [pveGridEndpoint(days)]
}

function assetsReads(target: RouteLocationResolved): readonly string[] {
  if (target.query.tab === FORMER_ASSETS_CONTRACTS_TAB) return []
  const filters = readAssetFilterQuery(target.query)
  if (filters.division !== '') return []
  if (filters.viewMode === 'corporation') return [assetsSummaryEndpoint(CORPORATION_ASSETS_PATH)]

  const user = useAuthStore().user
  if (user === null) return []
  const characterId = initialAssetCharacterId(user.characters, filters.characterId, readLastCharacterId(user.id))
  return characterId === null ? [] : [assetsSummaryEndpoint(characterAssetsPath(characterId))]
}

const READS_FROM_TARGET: Readonly<Record<string, (target: RouteLocationResolved) => readonly string[]>> = {
  assets: assetsReads,
  'mining-my-mining': miningReads,
  'pve-revenue': pveReads,
}

export function warmedReadsOf(target: RouteLocationResolved): readonly string[] {
  if (typeof target.name !== 'string') return []
  return [...(WARMED_READS[target.name] ?? []), ...(READS_FROM_TARGET[target.name]?.(target) ?? [])]
}
