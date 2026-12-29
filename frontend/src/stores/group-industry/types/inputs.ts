import type { ContributionValueSource } from './contribution'
import type { ContributionType, GroupProject } from './project'
import type { GroupSale, GroupSaleSuggestion, SaleChannel } from './sales'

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
  templateId?: string
  sellStructureId?: number
}

export type AvailableJob = {
  esiJobId: number
  blueprintTypeId: number
  productTypeId: number
  productTypeName: string | null
  runs: number
  cost: number | null
  status: string
  startDate: string
  endDate: string | null
  characterName: string
  linkedToBomLineId: string | null
  linkedToBomLineName: string | null
  matchId: string | null
  linkedRuns: number
  remainingRuns: number
  linkableBomLineIds: string[]
  linkedToAnotherProject: boolean
}

export type PurchaseSuggestion = {
  transactionId: number
  transactionUuid: string
  typeId: number
  typeName: string | null
  quantity: number
  unitPrice: number
  totalPrice: number
  date: string
  characterName: string
  locationId: number | null
  alreadyLinked: boolean
}

export type WalletReadingStatus = 'read' | 'never_read' | 'missing_scope' | 'no_token'

export type WalletReading = {
  characterName: string
  status: WalletReadingStatus
  readAt: string | null
  nextReadAt: string | null
}

export type WalletRefreshResult = {
  queuedCharacters: number
  notDueCharacters: number
}

export type PurchaseSuggestions = {
  suggestions: PurchaseSuggestion[]
  totalCount: number
  walletReadings: WalletReading[]
}

export type GroupSaleSuggestionList = {
  id: string
  suggestions: GroupSaleSuggestion[]
  walletReadings: WalletReading[]
}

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

// --- Cockpit ---
