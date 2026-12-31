import { computed, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSourcingToAct } from '@/composables/useSourcingToAct'
import { useFormatters } from '@/composables/useFormatters'
import { useGroupCourierStore } from '@/stores/group-industry/courier'
import { useGroupMaterialSourcingStore } from '@/stores/group-industry/materialSourcing'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupPurchasesToDeliverStore } from '@/stores/group-industry/purchasesToDeliver'
import type { ProjectMaterialSourcing } from '@/stores/group-industry/types'

export type SourcingPanelId = 'where-to-buy' | 'purchases' | 'courier' | 'containers'

export interface SourcingPanel {
  id: SourcingPanelId
  anchorId: string
  title: string
  summary: string
  visible: boolean
  warn: boolean
  defaultOpen: boolean
  count: number | null
}

export function sourcingPanelAnchorId(id: SourcingPanelId): string {
  return `sourcing-${id}`
}

export function useSourcingPanels(containerNames: Readonly<Ref<readonly string[]>>) {
  const { t } = useI18n()
  const { formatIsk } = useFormatters()
  const projectStore = useGroupProjectStore()
  const sourcingStore = useGroupMaterialSourcingStore()
  const deliveriesStore = useGroupPurchasesToDeliverStore()
  const courierStore = useGroupCourierStore()
  const { awaitingStations, containersToActCount } = useSourcingToAct()

  function whereToBuySummary(sourcing: ProjectMaterialSourcing | null): string {
    if (sourcing === null) return ''
    if ((sourcing.rows ?? []).length === 0) return t('groupIndustry.materialSourcing.empty')
    return t('groupIndustry.sourcingPanels.whereToBuySummary', { jita: formatIsk(sourcing.totals.jitaWithImport), structure: formatIsk(sourcing.totals.structure) })
  }

  const whereToBuy = computed<SourcingPanel>(() => {
    const sourcing = sourcingStore.sourcing
    const needsSetup = sourcingStore.error !== null || (sourcing !== null && (sourcing.structureId === null || !sourcing.structureSynced))
    return {
      id: 'where-to-buy',
      anchorId: sourcingPanelAnchorId('where-to-buy'),
      title: t('groupIndustry.materialSourcing.title'),
      summary: whereToBuySummary(sourcing),
      visible: true,
      warn: needsSetup,
      defaultOpen: needsSetup,
      count: null,
    }
  })

  const purchases = computed<SourcingPanel>(() => {
    const deliveries = deliveriesStore.deliveries
    const toBring = (deliveries?.rows ?? []).length
    const visible = deliveriesStore.error !== null
      || (deliveries === null && deliveriesStore.loading)
      || (deliveries !== null && deliveries.purchaseCount > 0)
    let summary = ''
    if (deliveriesStore.error !== null) summary = t('groupIndustry.purchasesToDeliver.error')
    else if (deliveries !== null) summary = toBring === 0 ? t('groupIndustry.purchasesToDeliver.allDelivered') : t('groupIndustry.sourcingPanels.purchasesSummary', { count: toBring }, toBring)
    return {
      id: 'purchases',
      anchorId: sourcingPanelAnchorId('purchases'),
      title: t('groupIndustry.purchasesToDeliver.title'),
      summary,
      visible,
      warn: false,
      defaultOpen: toBring > 0 || deliveriesStore.error !== null,
      count: deliveries === null ? null : toBring,
    }
  })

  const courier = computed<SourcingPanel>(() => {
    const read = courierStore.courier
    const hasQuote = read !== null && read.quoteStatus !== 'no_purchases'
    const hasUnknownOrigin = read !== null && read.unknownOriginLines.length > 0
    const linked = read !== null && read.contract !== null
    return {
      id: 'courier',
      anchorId: sourcingPanelAnchorId('courier'),
      title: t('groupIndustry.courier.title'),
      summary: read === null ? '' : t(linked ? 'groupIndustry.sourcingPanels.courierLinked' : 'groupIndustry.sourcingPanels.courierNotLinked'),
      visible: read === null || linked || hasQuote || hasUnknownOrigin,
      warn: false,
      defaultOpen: read !== null && !linked && (hasQuote || hasUnknownOrigin),
      count: null,
    }
  })

  const containers = computed<SourcingPanel>(() => {
    const awaiting = awaitingStations.value.length
    let summary = containerNames.value.map(name => `"${name}"`).join(', ')
    if (awaiting > 0) summary = t('groupIndustry.sourcingPanels.stationsWithoutContainer', { count: awaiting }, awaiting)
    else if (containersToActCount.value > 0) summary = t('groupIndustry.sourcingPanels.containersToCheck')
    return {
      id: 'containers',
      anchorId: sourcingPanelAnchorId('containers'),
      title: t('groupIndustry.sourcingPanels.containers'),
      summary,
      visible: containerNames.value.length > 0,
      warn: containersToActCount.value > 0,
      defaultOpen: containersToActCount.value > 0,
      count: containersToActCount.value > 0 ? containersToActCount.value : null,
    }
  })

  const panels = computed(() => [whereToBuy.value, purchases.value, courier.value, containers.value])
  const materialsCount = computed(() => projectStore.materials.length)

  return { panels, materialsCount }
}
