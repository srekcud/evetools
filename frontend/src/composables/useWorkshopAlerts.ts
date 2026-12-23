import { computed, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useIndustryStore } from '@/stores/industry'
import { useSlotsStore } from '@/stores/industry/slots'
import { useStockpileStore } from '@/stores/industry/stockpile'

export type WorkshopAlertSeverity = 'warning' | 'info'

export type WorkshopAlert = {
  id: string
  severity: WorkshopAlertSeverity
  title: string
  description: string
  action?: () => void
}

const CRITICAL_STOCKPILE_PERCENT = 25
const MAX_CRITICAL_STOCKPILE_ALERTS = 3

export function useWorkshopAlerts(): { alerts: ComputedRef<WorkshopAlert[]>, hasCriticalStockpile: ComputedRef<boolean> } {
  const { t, n } = useI18n()
  const industryStore = useIndustryStore()
  const slotsStore = useSlotsStore()
  const stockpileStore = useStockpileStore()
  const { formatIsk } = useFormatters()

  const readyJobsCount = computed(() =>
    (slotsStore.data?.characters ?? [])
      .flatMap(character => character.jobs)
      .filter(job => job.timeLeftSeconds <= 0).length,
  )

  const freeSlotsCount = computed(() => {
    const kpis = slotsStore.data?.globalKpis
    if (kpis === undefined) return 0
    return [kpis.manufacturing, kpis.reaction, kpis.science].reduce((free, usage) => free + usage.max - usage.used, 0)
  })

  const criticalStockpileItems = computed(() =>
    Object.values(stockpileStore.stockpileStatus?.stages ?? {})
      .flatMap(stage => stage.items)
      .filter(item => item.percent < CRITICAL_STOCKPILE_PERCENT),
  )

  const hasCriticalStockpile = computed(() => criticalStockpileItems.value.length > 0)

  function openSlots(): void {
    industryStore.navigationIntent = { target: 'slots' }
  }

  function openStockpile(): void {
    industryStore.navigationIntent = { target: 'stockpile' }
  }

  const alerts = computed<WorkshopAlert[]>(() => {
    const result: WorkshopAlert[] = []

    if (readyJobsCount.value > 0) {
      result.push({
        id: 'jobs-ready',
        severity: 'warning',
        title: t('industry.dashboard.alerts.jobsReadyTitle', { count: readyJobsCount.value }),
        description: t('industry.dashboard.alerts.jobsReadyDesc'),
        action: openSlots,
      })
    }

    const itemsWithoutProposal = criticalStockpileItems.value.filter(item => item.suggestedProjectRuns === null)
    for (const item of itemsWithoutProposal.slice(0, MAX_CRITICAL_STOCKPILE_ALERTS)) {
      result.push({
        id: `stockpile-${item.typeId}`,
        severity: 'warning',
        title: t('industry.dashboard.alerts.stockpileCriticalTitle', { name: item.typeName, percent: item.percent }),
        description: t('industry.dashboard.alerts.stockpileCriticalDesc', {
          stock: n(item.stock),
          target: n(item.targetQuantity),
          cost: item.deficitCost === null ? t('industry.inventionUnknown.label') : `${formatIsk(item.deficitCost)} ISK`,
        }),
        action: openStockpile,
      })
    }

    if (slotsStore.data !== null && freeSlotsCount.value > 0) {
      result.push({
        id: 'free-slots',
        severity: 'info',
        title: t('industry.dashboard.alerts.freeSlotsTitle', { count: freeSlotsCount.value }),
        description: t('industry.dashboard.alerts.freeSlotsDesc'),
        action: openSlots,
      })
    }

    return result
  })

  return { alerts, hasCriticalStockpile }
}
