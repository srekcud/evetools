import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError, apiFailureMessage, apiRequest } from '@/services/api'
import type {
  ContractScanResult,
  DetectedExpense,
  DetectedLootSale,
  LootSaleScanResult,
  ScanReadFailure,
} from '@/types/pve'

interface LootSalesScanResponse extends Omit<LootSaleScanResult, 'detectedSales' | 'scannedContracts'> {
  detectedSales?: DetectedLootSale[]
  scannedContracts: number
}

interface LootContractsScanResponse {
  detectedContracts?: {
    contractId: number
    description: string
    items: { typeId: number; typeName: string | null; quantity: number }[]
    totalQuantity: number
    contractPrice: number
    suggestedPrice: number
    date: string
    characterName: string
    characterId?: number
  }[]
  scannedContracts: number
  readFailures: ScanReadFailure[]
  rateLimited: boolean
}

export function usePveExpenseScanning(
  onDataRefresh: () => Promise<void>,
  onError: (message: string) => void,
  onOpenLootConfig: () => void,
) {
  const { t } = useI18n()

  // Contract scanning state
  const showScanResults = ref(false)
  const scanResults = ref<ContractScanResult | null>(null)
  const isScanning = ref(false)
  const isImporting = ref(false)

  // Loot sales scanning state
  const showLootScanResults = ref(false)
  const lootScanResults = ref<LootSaleScanResult | null>(null)
  const isScanningLoot = ref(false)
  const isImportingLoot = ref(false)

  // Track seen contracts to avoid duplicates
  const seenContractIds = ref<Set<number>>(new Set())
  const seenTransactionIds = ref<Set<number>>(new Set())

  // Declined counts from backend (persisted)
  const declinedContractsCount = ref(0)
  const declinedTransactionsCount = ref(0)

  function setDeclinedCounts(contracts: number, transactions: number) {
    declinedContractsCount.value = contracts
    declinedTransactionsCount.value = transactions
  }

  function reportHttpFailure(messageKey: string, failure: unknown): void {
    if (!(failure instanceof ApiError)) throw failure
    onError(t(messageKey, { status: failure.status }))
  }

  async function scanContracts(selectedDays: number) {
    isScanning.value = true

    try {
      const data = await apiRequest<ContractScanResult>(`/pve/scan-contracts?days=${selectedDays}`, {
        method: 'POST',
        body: JSON.stringify({})
      })
      data.detectedExpenses = data.detectedExpenses.map((e: DetectedExpense) => ({ ...e, selected: true }))
      scanResults.value = data
      showScanResults.value = true
    } catch (e: unknown) {
      onError(apiFailureMessage(e, t('pve.errors.scanFailed')))
      console.error(e)
    } finally {
      isScanning.value = false
    }
  }

  function toggleExpenseSelection(expense: DetectedExpense) {
    expense.selected = !expense.selected
  }

  function selectAllExpenses() {
    if (scanResults.value) {
      scanResults.value.detectedExpenses.forEach(e => e.selected = true)
    }
  }

  function deselectAllExpenses() {
    if (scanResults.value) {
      scanResults.value.detectedExpenses.forEach(e => e.selected = false)
    }
  }

  async function importSelectedExpenses() {
    if (!scanResults.value) return

    const selectedExpenses = scanResults.value.detectedExpenses.filter(e => e.selected)
    const declinedExpenses = scanResults.value.detectedExpenses.filter(e => !e.selected)

    isImporting.value = true

    try {
      await apiRequest('/pve/import-expenses', {
        method: 'POST',
        body: JSON.stringify({
          expenses: selectedExpenses.map(e => ({
            type: e.type,
            typeId: e.typeId,
            typeName: e.typeName,
            quantity: e.quantity,
            price: e.price,
            dateIssued: e.dateIssued,
            contractId: e.contractId,
            transactionId: e.transactionId,
            characterId: e.characterId,
          })),
          declined: declinedExpenses.map(e => ({
            contractId: e.contractId,
            transactionId: e.transactionId,
          }))
        }),
      })

      showScanResults.value = false
      scanResults.value = null

      await onDataRefresh()
    } catch (e) {
      onError(t('pve.errors.importFailed'))
      console.error(e)
    } finally {
      isImporting.value = false
    }
  }

  async function scanLootSales(selectedDays: number) {
    isScanningLoot.value = true

    try {
      const [lootSalesAttempt, lootContractsAttempt] = await Promise.allSettled([
        apiRequest<LootSalesScanResponse>(`/pve/scan-loot-sales?days=${selectedDays}`, {
          method: 'POST',
          body: JSON.stringify({})
        }),
        apiRequest<LootContractsScanResponse>(`/pve/scan-loot-contracts?days=${selectedDays}`, {
          method: 'POST',
          body: JSON.stringify({})
        })
      ])

      if (lootSalesAttempt.status === 'rejected') {
        reportHttpFailure('pve.errors.lootSalesScanHttpFailure', lootSalesAttempt.reason)
        return
      }
      if (lootContractsAttempt.status === 'rejected') {
        reportHttpFailure('pve.errors.lootContractsScanHttpFailure', lootContractsAttempt.reason)
        return
      }

      const lootSalesData = lootSalesAttempt.value
      const lootContractsData = lootContractsAttempt.value

      const lootSales: DetectedLootSale[] = (lootSalesData.detectedSales || [])
        .filter((s: DetectedLootSale) => s.source !== 'contract')
        .filter((s: DetectedLootSale) => !seenTransactionIds.value.has(s.transactionId))
        .map((s: DetectedLootSale) => ({
          ...s,
          selected: true,
          needsPriceInput: s.source === 'corp_project' && (s.price === null || s.price === 0)
        }))

      const lootContracts: DetectedLootSale[] = (lootContractsData.detectedContracts || [])
        .filter((c: { contractId: number }) => !seenContractIds.value.has(c.contractId))
        .map((c: {
          contractId: number
          description: string
          items: { typeId: number; typeName: string | null; quantity: number }[]
          totalQuantity: number
          contractPrice: number
          suggestedPrice: number
          date: string
          characterName: string
          characterId?: number
        }) => ({
          transactionId: 0,
          contractId: c.contractId,
          type: 'loot_contract',
          typeId: c.items[0]?.typeId || 0,
          typeName: c.description,
          quantity: c.totalQuantity,
          price: c.contractPrice,
          dateIssued: c.date,
          characterName: c.characterName,
          characterId: c.characterId,
          source: 'contract' as const,
          selected: true,
          needsPriceInput: c.contractPrice === 0
        }))

      const allSales = [...lootSales, ...lootContracts]

      const hasNothingToShow = allSales.length === 0
        && lootSalesData.corporationProjectErrors.length === 0
        && lootSalesData.charactersToReconnect.length === 0
        && lootSalesData.readFailures.length === 0
        && lootContractsData.readFailures.length === 0
        && !lootSalesData.rateLimited
        && !lootContractsData.rateLimited
      if (lootSalesData.noLootTypesConfigured && hasNothingToShow) {
        onOpenLootConfig()
        return
      }

      lootScanResults.value = {
        scannedTransactions: lootSalesData.scannedTransactions,
        scannedContracts: lootSalesData.noLootTypesConfigured
          ? lootContractsData.scannedContracts
          : lootSalesData.scannedContracts + lootContractsData.scannedContracts,
        scannedProjects: lootSalesData.scannedProjects,
        charactersToReconnect: lootSalesData.charactersToReconnect,
        corporationProjectErrors: lootSalesData.corporationProjectErrors,
        noLootTypesConfigured: lootSalesData.noLootTypesConfigured,
        readFailures: [...lootSalesData.readFailures, ...lootContractsData.readFailures],
        rateLimited: lootSalesData.rateLimited || lootContractsData.rateLimited,
        detectedSales: allSales
      }
      showLootScanResults.value = true
    } catch (e: unknown) {
      onError(apiFailureMessage(e, t('pve.errors.scanLootFailed')))
      console.error(e)
    } finally {
      isScanningLoot.value = false
    }
  }

  function dropDetectedLootSale(sale: DetectedLootSale) {
    if (!lootScanResults.value) return

    lootScanResults.value.detectedSales = lootScanResults.value.detectedSales.filter(s => s !== sale)
  }

  async function importSingleLootSale(sale: DetectedLootSale) {
    if (!lootScanResults.value) return

    isImportingLoot.value = true

    try {
      if (sale.source === 'contract') {
        const data = await apiRequest<{ rejectedZeroPrice?: number }>('/pve/import-loot-contracts', {
          method: 'POST',
          body: JSON.stringify({
            contracts: [{
              contractId: sale.contractId,
              price: sale.price,
              description: sale.typeName,
              date: sale.dateIssued,
              characterId: sale.characterId,
            }],
            declined: []
          }),
        })

        if (data.rejectedZeroPrice && data.rejectedZeroPrice > 0) {
          onError(t('pve.errors.contractZeroPrice'))
          return
        }

        if (sale.contractId) {
          seenContractIds.value.add(sale.contractId)
        }
      } else if (sale.source === 'corp_project') {
        const data = await apiRequest<{ rejectedContributions?: number }>('/pve/import-loot-sales', {
          method: 'POST',
          body: JSON.stringify({
            sales: [{
              type: 'corp_project',
              typeId: sale.typeId,
              typeName: `${sale.projectName || 'Projet corp'}: ${sale.typeName}`,
              quantity: sale.quantity,
              price: sale.price,
              dateIssued: sale.dateIssued,
              transactionId: sale.transactionId,
              projectId: sale.projectId,
              characterId: sale.characterId,
              accountedQuantity: sale.accountedQuantity,
            }],
            declined: []
          }),
        })

        if (data.rejectedContributions && data.rejectedContributions > 0) {
          dropDetectedLootSale(sale)
          onError(t('pve.errors.corpProjectContributionStale'))
          return
        }

        if (sale.transactionId) {
          seenTransactionIds.value.add(sale.transactionId)
        }
      } else {
        await apiRequest('/pve/import-loot-sales', {
          method: 'POST',
          body: JSON.stringify({
            sales: [{
              type: sale.type,
              typeId: sale.typeId,
              typeName: sale.typeName,
              quantity: sale.quantity,
              price: sale.price,
              dateIssued: sale.dateIssued,
              transactionId: sale.transactionId,
              characterId: sale.characterId,
            }],
            declined: []
          }),
        })

        if (sale.transactionId) {
          seenTransactionIds.value.add(sale.transactionId)
        }
      }

      dropDetectedLootSale(sale)

      await onDataRefresh()
    } catch (e) {
      onError(t('pve.errors.importFailed'))
      console.error(e)
    } finally {
      isImportingLoot.value = false
    }
  }

  async function ignoreLootSale(sale: DetectedLootSale) {
    if (!lootScanResults.value) return

    try {
      if (sale.source === 'contract') {
        await apiRequest('/pve/import-loot-contracts', {
          method: 'POST',
          body: JSON.stringify({
            contracts: [],
            declined: [{ contractId: sale.contractId }]
          }),
        })

        if (sale.contractId) {
          seenContractIds.value.add(sale.contractId)
        }
      } else if (sale.source === 'corp_project') {
        const data = await apiRequest<{ rejectedContributions?: number }>('/pve/import-loot-sales', {
          method: 'POST',
          body: JSON.stringify({
            sales: [],
            declined: [{
              type: 'corp_project',
              transactionId: sale.transactionId,
              projectId: sale.projectId,
              characterId: sale.characterId,
              quantity: sale.quantity,
              accountedQuantity: sale.accountedQuantity,
            }]
          }),
        })

        if (data.rejectedContributions && data.rejectedContributions > 0) {
          dropDetectedLootSale(sale)
          onError(t('pve.errors.corpProjectContributionStale'))
          return
        }

        if (sale.transactionId) {
          seenTransactionIds.value.add(sale.transactionId)
        }
      } else {
        await apiRequest('/pve/import-loot-sales', {
          method: 'POST',
          body: JSON.stringify({
            sales: [],
            declined: [{ transactionId: sale.transactionId }]
          }),
        })

        if (sale.transactionId) {
          seenTransactionIds.value.add(sale.transactionId)
        }
      }

      dropDetectedLootSale(sale)
    } catch (e) {
      onError(t('pve.errors.ignoreFailed'))
      console.error(e)
    }
  }

  async function resetSeenContracts() {
    const keepContractIds: number[] = []
    const keepTransactionIds: number[] = []

    if (lootScanResults.value) {
      for (const sale of lootScanResults.value.detectedSales) {
        if (sale.source === 'contract' && sale.contractId) {
          keepContractIds.push(sale.contractId)
        } else if (sale.transactionId) {
          keepTransactionIds.push(sale.transactionId)
        }
      }
    }

    try {
      await apiRequest('/pve/settings/reset-declined', {
        method: 'POST',
        body: JSON.stringify({
          keepContractIds,
          keepTransactionIds,
        })
      })
      declinedContractsCount.value = keepContractIds.length
      declinedTransactionsCount.value = keepTransactionIds.length
    } catch (e) {
      console.error('Failed to reset declined:', e)
    }
    seenContractIds.value.clear()
    seenTransactionIds.value.clear()
  }

  return {
    // Contract scanning
    showScanResults,
    scanResults,
    isScanning,
    isImporting,
    scanContracts,
    toggleExpenseSelection,
    selectAllExpenses,
    deselectAllExpenses,
    importSelectedExpenses,

    // Loot scanning
    showLootScanResults,
    lootScanResults,
    isScanningLoot,
    isImportingLoot,
    scanLootSales,
    importSingleLootSale,
    ignoreLootSale,

    // Declined management
    declinedContractsCount,
    declinedTransactionsCount,
    setDeclinedCounts,
    resetSeenContracts,
  }
}
