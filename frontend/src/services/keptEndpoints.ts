export const INDUSTRY_ACTIONS_ENDPOINT = '/industry/actions'
export const INDUSTRY_SLOTS_ENDPOINT = '/industry/slots'
export const INDUSTRY_RUNNING_JOBS_ENDPOINT = '/industry/running-jobs'
export const INDUSTRY_STOCKPILE_STATUS_ENDPOINT = '/industry/stockpile-status'
export const INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT = '/industry/workshop-projects'
export const INDUSTRY_MY_PROJECTS_ENDPOINT = '/industry/projects'
export const INDUSTRY_PROJECTS_OVERVIEW_ENDPOINT = '/industry/projects/overview'
export const INDUSTRY_PROJECTS_AVAILABLE_ENDPOINT = '/industry/projects/available'
export const INDUSTRY_FACTORY_STATIONS_ENDPOINT = '/industry/factory/stations'
export const INDUSTRY_FACTORY_PROJECT_STOCK_ENDPOINT = '/industry/factory/project-stock'
export const INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT = '/industry/settings/personal-stock-containers'
export const INDUSTRY_PERSONAL_STOCK_STATIONS_ENDPOINT = '/industry/settings/personal-stock-stations'
export const INDUSTRY_BLUEPRINTS_ENDPOINT = '/industry/blueprints'

export interface StockpileIncomingSources {
  runningJobs: boolean
  sellOrders: boolean
}

export function stockpileStatusEndpoint(sources: StockpileIncomingSources): string {
  const parameters: string[] = []
  if (sources.runningJobs) parameters.push('runningJobs=1')
  if (sources.sellOrders) parameters.push('sellOrders=1')
  return parameters.length === 0 ? INDUSTRY_STOCKPILE_STATUS_ENDPOINT : `${INDUSTRY_STOCKPILE_STATUS_ENDPOINT}?${parameters.join('&')}`
}

export interface BlueprintLibraryFilters {
  page?: number
  scope?: 'personal' | 'corporation' | null
  kinds?: ('bpo' | 'bpc' | 'bpr')[]
  search?: string
  productTypeIds?: number[]
  usedByRunningJob?: boolean
}

export function blueprintsEndpoint(filters: BlueprintLibraryFilters = {}): string {
  const parameters: string[] = []
  if (filters.page !== undefined && filters.page > 1) parameters.push(`page=${filters.page}`)
  if (filters.scope) parameters.push(`scope=${filters.scope}`)
  for (const kind of filters.kinds ?? []) parameters.push(`kind[]=${kind}`)
  if (filters.search) parameters.push(`q=${encodeURIComponent(filters.search)}`)
  for (const productTypeId of filters.productTypeIds ?? []) parameters.push(`productTypeId[]=${productTypeId}`)
  if (filters.usedByRunningJob) parameters.push('usedByRunningJob=1')
  return parameters.length === 0 ? INDUSTRY_BLUEPRINTS_ENDPOINT : `${INDUSTRY_BLUEPRINTS_ENDPOINT}?${parameters.join('&')}`
}
export const INDUSTRY_PLACE_ACTIONS_ENDPOINT = '/industry/place-actions'
export const INDUSTRY_OPPORTUNITIES_ENDPOINT = '/industry/opportunities'
export const MARKET_FAVORITES_ENDPOINT = '/market/favorites'
export const MARKET_ALERTS_ENDPOINT = '/market/alerts'
export const PLANETARY_COLONIES_ENDPOINT = '/planetary'
export const PLANETARY_STATS_ENDPOINT = '/planetary/stats'
export const PLANETARY_SLOTS_ENDPOINT = '/planetary/slots'
export const DASHBOARD_WALLETS_ENDPOINT = '/me/wallets'
export const DASHBOARD_NET_WORTH_ENDPOINT = '/me/net-worth'
export const CORPORATION_ASSETS_PATH = '/me/corporation/assets'
export const INDUSTRY_CORPORATION_ASSET_VISIBILITY_ENDPOINT = '/me/corporation/assets/visibility'

export function characterAssetsPath(characterId: string): string {
  return `/me/characters/${characterId}/assets`
}

export function assetsSummaryEndpoint(ownerPath: string): string {
  return `${ownerPath}/locations`
}

export function miningEntriesEndpoint(days: number, typeId?: number, usage?: string): string {
  let url = `/ledger/mining/entries?days=${days}`
  if (typeId) url += `&typeId=${typeId}`
  if (usage) url += `&usage=${usage}`
  return url
}

export function miningStatsEndpoint(days: number): string {
  return `/ledger/mining/stats?days=${days}`
}

export function miningGridEndpoint(days: number): string {
  return `/ledger/mining/stats/grid?days=${days}`
}

export function pveGridEndpoint(days: number): string {
  return `/pve/stats/grid?days=${days}`
}

export function skillGainsEndpoint(characterId: string): string {
  return `/me/characters/${characterId}/skill-gains`
}

export function ledgerIndustryEndpoint(days: number): string {
  return `/ledger/industry?days=${days}`
}

export function industryOpportunitiesEndpoint(market: string, sort: string, capital: number | null): string {
  const capitalQuery = capital === null ? '' : `&capital=${capital}`
  return `${INDUSTRY_OPPORTUNITIES_ENDPOINT}?market=${market}&sort=${sort}${capitalQuery}`
}
