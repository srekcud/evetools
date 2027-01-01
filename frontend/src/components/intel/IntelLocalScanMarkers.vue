<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { markersOfGroup, type GroupMarkerKind } from '@/intel/groupMarkers'
import { useIntelLocalScanStore } from '@/stores/intelLocalScan'
import { useIntelPilotsStore } from '@/stores/intelPilots'

const props = defineProps<{
  groupKey: string
  groupName: string
  pilots: readonly { name: string; characterId: number }[]
}>()

const { t } = useI18n()
const scanStore = useIntelLocalScanStore()
const { markerReads, readingGroupKey } = storeToRefs(scanStore)
const { cards } = storeToRefs(useIntelPilotsStore())

const GATE_MARKERS: readonly GroupMarkerKind[] = ['interdictor', 'gate_camp']

const group = computed(() => markersOfGroup(props.pilots, cards.value))
const attemptedCount = computed(() => props.pilots.filter(pilot => cards.value.has(pilot.characterId)).length)
const status = computed(() => markerReads.value.get(props.groupKey) ?? null)
const isReading = computed(() => readingGroupKey.value === props.groupKey)
const showsButton = computed(() => isReading.value || status.value !== null || attemptedCount.value < props.pilots.length)
const buttonLabel = computed(() => (status.value === null ? t('intel.pilots.local.markers.read') : t('intel.pilots.local.markers.retry')))
const nothingReadable = computed(() => !isReading.value && status.value === null && attemptedCount.value > 0 && group.value.readCount === 0)
const noMarker = computed(() => group.value.readCount > 0 && group.value.markers.length === 0 && group.value.undeterminedCount === 0)

function markerLabel(kind: GroupMarkerKind): string {
  return GATE_MARKERS.includes(kind) ? t(`intel.pilots.card.hints.${kind}`) : t(`intel.pilots.card.hotdropHints.${kind}`)
}

function markerClass(kind: GroupMarkerKind): string {
  return GATE_MARKERS.includes(kind) ? 'border-red-400/50 text-red-400' : 'border-amber-400/60 text-amber-300'
}

function pausedText(retryAfterSeconds: number | null): string {
  return retryAfterSeconds === null ? t('intel.pilots.local.markers.pausedNoDelay') : t('intel.pilots.local.markers.paused', { seconds: retryAfterSeconds })
}

function failedText(cause: string | null): string {
  return cause === null ? t('intel.pilots.local.markers.failedNoCause') : t('intel.pilots.local.markers.failed', { cause })
}

function readMarkers(): void {
  void scanStore.readMarkers(props.groupKey, props.pilots.map(pilot => pilot.characterId))
}
</script>

<template>
  <div class="flex flex-col items-start gap-1" data-testid="intel-local-scan-markers">
    <ul v-if="group.markers.length > 0" class="flex flex-wrap gap-1" :aria-label="t('intel.pilots.local.markers.label', { group: groupName })">
      <li
        v-for="marker in group.markers"
        :key="marker.kind"
        data-testid="intel-local-scan-marker"
        :title="marker.pilotNames.join(', ')"
        class="rounded-sm border px-1.5 py-px font-display text-xs font-bold uppercase tracking-wider"
        :class="markerClass(marker.kind)"
      >{{ markerLabel(marker.kind) }} · {{ marker.pilotNames.length }}</li>
    </ul>
    <p v-if="noMarker" class="text-xs text-slate-400">{{ t('intel.pilots.local.markers.none') }}</p>
    <p v-if="group.undeterminedCount > 0" class="text-xs text-slate-500">{{ t('intel.pilots.local.markers.undetermined', { count: group.undeterminedCount }, group.undeterminedCount) }}</p>
    <p v-if="nothingReadable" class="text-xs text-slate-500">{{ t('intel.pilots.local.markers.nothingReadable') }}</p>
    <p v-if="isReading" role="status" class="text-xs text-slate-400">{{ t('intel.pilots.local.markers.reading', { read: attemptedCount, total: pilots.length }) }}</p>
    <p v-else-if="group.readCount > 0" class="text-xs text-slate-500">{{ t('intel.pilots.local.markers.readCount', { read: group.readCount, total: group.totalCount }) }}</p>
    <p v-if="status !== null && status.state === 'paused'" role="alert" class="text-xs text-amber-300">{{ pausedText(status.retryAfterSeconds) }}</p>
    <p v-if="status !== null && status.state === 'failed'" role="alert" class="text-xs text-red-400">{{ failedText(status.cause) }}</p>
    <button
      v-if="showsButton"
      type="button"
      data-testid="intel-local-scan-read-markers"
      :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]"
      :disabled="readingGroupKey !== null"
      :aria-label="t('intel.pilots.local.markers.readFor', { group: groupName })"
      :title="t('intel.pilots.local.markers.readTitle')"
      @click="readMarkers"
    >{{ buttonLabel }}</button>
  </div>
</template>
