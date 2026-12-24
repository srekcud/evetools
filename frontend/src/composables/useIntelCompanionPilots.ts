import { storeToRefs } from 'pinia'
import { computed, ref, watch, type Ref } from 'vue'
import { highestDanger, idsToLoad } from '@/intel/pilotDanger'
import { buildPilotRows } from '@/intel/pilotRows'
import type { NearestThreat } from '@/intel/threats'
import { useIntelMapStore } from '@/stores/intelMap'
import { useIntelPilotsStore } from '@/stores/intelPilots'

export function useIntelCompanionPilots(threat: Ref<NearestThreat | null>, nowMs: Ref<number>) {
  const intelStore = useIntelMapStore()
  const pilotsStore = useIntelPilotsStore()
  const { resolvedPilots } = storeToRefs(intelStore)
  const { dangers, cards, retryAfterSeconds, errors } = storeToRefs(pilotsStore)
  const selectedCharacterId = ref<number | null>(null)

  const pilotNames = computed(() => (threat.value === null ? [] : threat.value.report.pilots))
  const rows = computed(() => {
    if (threat.value === null) return []
    return buildPilotRows([threat.value.report], resolvedPilots.value, { period: 'hour', query: '', jumpsBySolarSystemId: new Map() }, nowMs.value)
  })
  const resolvedIds = computed(() => rows.value.flatMap(row => (row.characterId === null ? [] : [row.characterId])))
  const topDanger = computed(() => highestDanger(resolvedIds.value, dangers.value))
  const selectedRow = computed(() => rows.value.find(row => row.characterId === selectedCharacterId.value) ?? null)
  const selectedSummary = computed(() => (selectedCharacterId.value === null ? null : (dangers.value.get(selectedCharacterId.value) ?? null)))
  const selectedCard = computed(() => (selectedCharacterId.value === null ? null : (cards.value.get(selectedCharacterId.value) ?? null)))

  watch(() => pilotNames.value.join('\n'), () => void intelStore.resolvePilots(pilotNames.value), { immediate: true })
  watch(() => resolvedIds.value.join(','), () => void pilotsStore.loadDangers(idsToLoad(resolvedIds.value, dangers.value)), { immediate: true })
  watch(selectedRow, row => {
    if (row === null) selectedCharacterId.value = null
  })

  function select(characterId: number): void {
    selectedCharacterId.value = characterId
    void pilotsStore.loadCard(characterId)
  }

  function closeCard(): void {
    selectedCharacterId.value = null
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
    cardError: computed(() => errors.value.card),
    select,
    closeCard,
  }
}
