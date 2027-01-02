import { storeToRefs } from 'pinia'
import { computed, ref, watch, type Ref } from 'vue'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { highestDanger, idsToLoad, rowsByDanger } from '@/intel/pilotDanger'
import { nextPilotId, pilotPosition } from '@/intel/pilotNavigation'
import { buildPilotRows } from '@/intel/pilotRows'
import { reportDanger, reportPilotIds, type ReportDanger } from '@/intel/reportDanger'
import type { NearestThreat } from '@/intel/threats'
import { useIntelMapStore } from '@/stores/intelMap'
import { useIntelPilotsStore } from '@/stores/intelPilots'

const NO_REPORTS: Ref<ChannelReport[]> = ref([])

export function useIntelCompanionPilots(threat: Ref<NearestThreat | null>, nowMs: Ref<number>, shownReports: Ref<ChannelReport[]> = NO_REPORTS) {
  const intelStore = useIntelMapStore()
  const pilotsStore = useIntelPilotsStore()
  const { resolvedPilots } = storeToRefs(intelStore)
  const { dangers, cards, retryAfterSeconds, errors } = storeToRefs(pilotsStore)
  const selectedCharacterId = ref<number | null>(null)
  const scopeReport = ref<ChannelReport | null>(null)

  const threatPilotNames = computed(() => (threat.value === null ? [] : threat.value.report.pilots))
  const pilotNames = computed(() => [...threatPilotNames.value, ...shownReports.value.flatMap(report => report.pilots)])
  const rows = computed(() => {
    if (threat.value === null) return []
    return buildPilotRows([threat.value.report], resolvedPilots.value, { period: 'hour', query: '', jumpsBySolarSystemId: new Map() }, nowMs.value)
  })
  const panelRows = computed(() => {
    if (scopeReport.value === null) return rows.value
    return buildPilotRows([scopeReport.value], resolvedPilots.value, { period: 'week', query: '', jumpsBySolarSystemId: new Map() }, nowMs.value)
  })
  const threatIds = computed(() => rows.value.flatMap(row => (row.characterId === null ? [] : [row.characterId])))
  const resolvedIds = computed(() => [...new Set([...threatIds.value, ...shownReports.value.flatMap(report => reportPilotIds(report, resolvedPilots.value))])])
  const navigableIds = computed(() => rowsByDanger(panelRows.value, dangers.value).flatMap(row => (row.characterId === null ? [] : [row.characterId])))
  const position = computed(() => pilotPosition(navigableIds.value, selectedCharacterId.value))
  const topDanger = computed(() => highestDanger(threatIds.value, dangers.value))
  const selectedRow = computed(() => panelRows.value.find(row => row.characterId === selectedCharacterId.value) ?? null)
  const selectedSummary = computed(() => (selectedCharacterId.value === null ? null : (dangers.value.get(selectedCharacterId.value) ?? null)))
  const selectedCard = computed(() => (selectedCharacterId.value === null ? null : (cards.value.get(selectedCharacterId.value) ?? null)))

  watch(() => pilotNames.value.join('\n'), () => void intelStore.resolvePilots(pilotNames.value), { immediate: true })
  watch(() => resolvedIds.value.join(','), () => void pilotsStore.loadDangers(idsToLoad(resolvedIds.value, dangers.value)), { immediate: true })
  watch(selectedRow, row => {
    if (row === null) {
      selectedCharacterId.value = null
      scopeReport.value = null
    }
  })

  function dangerOfReport(report: ChannelReport): ReportDanger | null {
    return reportDanger(report, resolvedPilots.value, dangers.value)
  }

  function select(characterId: number, report: ChannelReport | null = null): void {
    scopeReport.value = report
    selectedCharacterId.value = characterId
    void pilotsStore.loadCard(characterId)
  }

  function selectNext(): void {
    const next = nextPilotId(navigableIds.value, selectedCharacterId.value)
    if (next !== null) select(next)
  }

  function closeCard(): void {
    selectedCharacterId.value = null
    scopeReport.value = null
  }

  return {
    rows,
    dangers,
    retryAfterSeconds,
    topDanger,
    selectedCharacterId,
    selectedRow,
    selectedSummary,
    selectedCard,
    position,
    dangerOfReport,
    cardError: computed(() => errors.value.card),
    select,
    selectNext,
    closeCard,
  }
}
