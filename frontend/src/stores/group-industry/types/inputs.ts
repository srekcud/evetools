import type { components } from '@/types/api.generated'
import type { ContributionValueSource } from './contribution'
import type { ContributionType, GroupProject } from './project'
import type { GroupSale, SaleChannel } from './sales'

export type UpdateGroupProjectInput = Partial<GroupProject> & {
  blacklistCategoryKeys?: string[]
  inventionDecryptors?: Record<number, number | null>
}

export type CreateGroupProjectInput = {
  name?: string
  private: boolean
  personalUse?: boolean
  items: { typeId: number; typeName: string; meLevel: number; teLevel: number; runs: number; inventionSourceTypeId?: number; inventionDecryptorTypeId?: number }[]
  blacklistCategoryKeys?: string[]
  blacklistGroupIds?: number[]
  blacklistTypeIds?: number[]
  containerNames?: string[]
  lineRentalRatesOverride?: Record<string, number>
  brokerFeePercent?: number
  salesTaxPercent?: number
  acceptsOutsideFavoriteSystem: boolean
  excludesInvention?: boolean
  minimumOutsideSaving: number
  producerCharacterIds?: number[]
  maxJobDurationDays?: number
  rawMaterialSafetyMarginPercent?: number
  fixedRuns?: boolean
  templateId?: string
  sellStructureId?: number
}

export type AvailableJob = components['schemas']['AvailableJob']

export type PurchaseSuggestions = components['schemas']['PurchaseSuggestionList']

export type PurchaseSuggestion = PurchaseSuggestions['suggestions'][number]

export type WalletReading = PurchaseSuggestions['walletReadings'][number]

export type WalletReadingStatus = WalletReading['status']

export type WalletRefreshResult = components['schemas']['ProjectWalletRefresh']

export type LinkedTransactionPurchaseInput = {
  transactionId: string
}

export type ManualPurchaseInput = {
  typeId: number
  quantity: number
  unitPrice: number
}

export type CreatePurchaseInput = LinkedTransactionPurchaseInput | ManualPurchaseInput

export type SubmitContributionInput = {
  type: ContributionType
  bomItemId?: string
  quantity: number
  estimatedValue?: number
  valueSource?: ContributionValueSource
  note?: string
}

export type RecordSaleInput = {
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  venue?: string
  channel?: SaleChannel
  soldAt?: string
  sellerCharacterId?: number
}

export type UpdateSaleInput = {
  typeId?: number
  typeName?: string
  quantity?: number
  unitPrice?: number
  venue?: string
  channel?: SaleChannel
  soldAt?: string
  sellerCharacterId?: number
}

export type RecordSaleFromWalletTransactionInput = {
  transactionId: string
  quantity?: number
}

export type RecordedWalletSalesFailure = {
  transactionId: string
  message: string
}

export type RecordedWalletSales = {
  recorded: GroupSale[]
  failures: RecordedWalletSalesFailure[]
}
