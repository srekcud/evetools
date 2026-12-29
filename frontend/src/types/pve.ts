export type BountyEntry = {
  id: number
  date: string
  refType: string
  refTypeLabel: string
  amount: number
  description: string
  characterName: string
}

export type Expense = {
  id: string
  type: string
  description: string
  amount: number
  date: string
}

export type LootSaleEntry = {
  id: string
  type: string
  description: string
  amount: number
  date: string
}

export type EscalationIncomeEntry = {
  id: string
  date: string
  refType: string
  refTypeLabel: string
  amount: number
  description: string
}

export type PveData = {
  period: { from: string; to: string; days: number }
  lastSyncAt: string | null
  bounties: { total: number; count: number; entries: BountyEntry[] }
  lootSales: { total: number; count: number; entries: LootSaleEntry[] }
  escalations?: { total: number; count: number; entries: EscalationIncomeEntry[] }
  expenses: { total: number; byType: Record<string, number> }
  profit: number
}

export type AmmoType = {
  typeId: number
  typeName: string | null
}

export type DetectedExpense = {
  contractId: number
  transactionId: number
  type: string
  typeId: number
  typeName: string
  quantity: number
  price: number
  dateIssued: string
  source: 'contract' | 'market'
  characterId?: number
  selected: boolean
}

export type ScanReadFailure = {
  characterName: string
  contractId: number | null
  reason: string
  httpStatus: number | null
}

export type ContractScanResult = {
  scannedContracts: number
  scannedTransactions: number
  detectedExpenses: DetectedExpense[]
  readFailures: ScanReadFailure[]
  rateLimited: boolean
}

export type DetectedLootSale = {
  transactionId: number
  contractId?: number
  projectId?: string | null
  projectName?: string
  characterId?: number
  accountedQuantity?: number
  type: string
  typeId: number
  typeName: string
  quantity: number
  price: number | null
  dateIssued: string
  characterName: string
  source?: 'market' | 'contract' | 'corp_project'
  selected: boolean
  needsPriceInput?: boolean
}

export type CorporationProjectError = {
  corporationName: string
  projectName: string | null
  characterName: string | null
  reason: string
  httpStatus: number | null
}

export type LootSaleScanResult = {
  scannedTransactions: number | null
  scannedContracts?: number | null
  scannedProjects: number | null
  detectedSales: DetectedLootSale[]
  charactersToReconnect: string[]
  corporationProjectErrors: CorporationProjectError[]
  noLootTypesConfigured: boolean
  readFailures: ScanReadFailure[]
  rateLimited: boolean
}
