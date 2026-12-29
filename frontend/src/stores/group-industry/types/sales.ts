export type SaleChannel = 'market' | 'contract'

export type GroupSale = {
  id: string
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  totalPrice: number
  venue: string | null
  channel: SaleChannel
  soldAt: string
  recordedByCharacterName: string | null
  sellerCharacterId: number | null
  sellerCharacterName: string | null
  linkedToWalletTransaction: boolean
  heldByViewer?: boolean
  contractId?: number | null
  contractFees?: number | null
  createdAt: string
}

export type GroupSaleSuggestion = {
  transactionId: string
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  totalPrice: number
  date: string
  sellerCharacterId: number
  sellerCharacterName: string
  locationId: number
  possibleDuplicateSaleIds: string[]
}

// --- Distribution ---

export type MemberDistribution = {
  memberId: string
  characterName: string | null
  totalCostsEngaged: number | null
  materialCosts: number | null
  jobInstallCosts: number | null
  bpcCosts: number | null
  lineRentalCosts: number | null
  courierCosts: number | null
  sharePercent: number | null
  profitPart: number | null
  payoutTotal: number | null
}

export type UnsoldProduct = {
  typeId: number
  typeName: string
  unsoldQuantity: number
  lastUnitPrice: number | null
}

export type UnmatchedSale = {
  typeId: number
  typeName: string
  quantity: number
  revenue: number
}

export type SellForecastMarket = {
  name: string
  unitPrice: number | null
  coveragePercent: number | null
  feeRate: number | null
  netUnitPrice: number | null
  netRevenue: number | null
  daysToSell: number | null
}

export type SellForecastProduct = {
  typeId: number
  typeName: string
  quantity: number
  structure: SellForecastMarket | null
  jita: SellForecastMarket
}

export type SellForecast = {
  projectId: string
  sellStructure: { id: number; name: string } | null
  products: SellForecastProduct[]
  totals: {
    structureNetRevenue: number | null
    jitaNetRevenue: number | null
    structureUnknownProductCount: number
    jitaUnknownProductCount: number
    remainingCost: number | null
    remainingCostUnknownLineCount: number
    structureProfit: number | null
    jitaProfit: number | null
  }
}

export type UnclaimedStockLine = {
  bomLineId: string
  typeId: number
  typeName: string
  quantity: number
}

export type Distribution = {
  id: string
  totalRevenue: number
  brokerFee: number | null
  salesTax: number | null
  netRevenue: number | null
  totalProjectCost: number | null
  committedCost?: number | null
  marginPercent: number | null
  awaitingSales: boolean
  unsoldProducts: UnsoldProduct[]
  unmatchedSales?: UnmatchedSale[]
  projectedMarginPercent: number | null
  breakEvenPerUnit?: number | null
  breakEvenUnknownReason?: string | null
  costPerUnit?: number | null
  costPerUnitUnknownReason?: string | null
  unclaimedStockLines?: UnclaimedStockLine[]
  marketRevenue?: number
  contractRevenue?: number
  contractFees?: number | null
  surplusStored?: boolean
  storedSurplusValue?: number | null
  members: MemberDistribution[]
}

export type ContractSaleCandidate = {
  contractId: number
  typeId: number
  typeName: string
  quantity: number
  price: number
  unitPrice: number
  completedAt: string
  sellerCharacterId: number
  sellerCharacterName: string
  contractFees: number | null
}

export type ContractSaleSuggestions = {
  projectId: string
  candidates: ContractSaleCandidate[]
  unreadableCharacters: { characterId: number; reason: string }[]
}

// --- Settlement ---
