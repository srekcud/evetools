import type { components } from '@/types/api.generated'

export type GroupSale = components['schemas']['IndustryProjectSale']

export type SaleChannel = GroupSale['channel']

export type GroupSaleSuggestionList = components['schemas']['ProjectSaleSuggestionList']

export type GroupSaleSuggestion = GroupSaleSuggestionList['suggestions'][number]

export type Distribution = components['schemas']['ProjectDistribution']

export type MemberDistribution = Distribution['members'][number]

export type UnsoldProduct = Distribution['unsoldProducts'][number]

export type UnmatchedSale = Distribution['unmatchedSales'][number]

export type UnclaimedStockLine = Distribution['unclaimedStockLines'][number]

export type SellForecast = components['schemas']['ProjectSellForecast']

export type SellForecastProduct = SellForecast['products'][number]

export type SellForecastMarket = SellForecastProduct['jita']

export type ContractSaleSuggestions = components['schemas']['IndustryProjectContractSuggestions']

export type ContractSaleCandidate = ContractSaleSuggestions['candidates'][number]
