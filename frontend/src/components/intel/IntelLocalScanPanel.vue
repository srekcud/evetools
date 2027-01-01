<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelLocalScanMarkers from '@/components/intel/IntelLocalScanMarkers.vue'
import IntelStandingPill from '@/components/intel/IntelStandingPill.vue'
import { BUTTON_DEFAULT_CLASS, BUTTON_PRIMARY_CLASS, LABEL_CLASS, TABLE_CELL_CLASS, TABLE_HEAD_CLASS } from '@/components/intel/intelStyles'
import { allianceGroupKey, corporationGroupKey, pilotsOfAlliance } from '@/intel/groupMarkers'
import { aggregateLocal, MAX_LOCAL_PILOTS } from '@/intel/localScan'
import { useIntelLocalScanStore } from '@/stores/intelLocalScan'
import { useIntelPilotsStore } from '@/stores/intelPilots'

const { t } = useI18n()
const scanStore = useIntelLocalScanStore()
const { names, ignoredCount, resolved, resolving, error } = storeToRefs(scanStore)
const { dangers } = storeToRefs(useIntelPilotsStore())

const pasted = ref('')

const scan = computed(() => aggregateLocal(names.value, resolved.value, dangers.value))
const hasScan = computed(() => names.value.length > 0)
const ratedCount = computed(() => resolved.value.length - scan.value.pendingCount)
const isRating = computed(() => !resolving.value && scan.value.pendingCount > 0)

function rate(): void {
  void scanStore.scan(pasted.value)
}

function clear(): void {
  pasted.value = ''
  scanStore.clear()
}

function pilotNamesOf(pilots: readonly { name: string }[]): string {
  return pilots.map(pilot => pilot.name).join(', ')
}
</script>

<template>
  <IntelCard :title="t('intel.pilots.local.title')" :count="hasScan ? names.length : undefined" data-testid="intel-local-scan">
    <div class="flex flex-col gap-2 px-3.5 py-3">
      <label for="intel-local-scan-input" :class="LABEL_CLASS">{{ t('intel.pilots.local.label') }}</label>
      <textarea
        id="intel-local-scan-input"
        v-model="pasted"
        rows="4"
        spellcheck="false"
        autocomplete="off"
        :placeholder="t('intel.pilots.local.placeholder')"
        class="w-full rounded border border-slate-600 bg-slate-900 px-2.5 py-2 font-mono text-[13px] text-slate-300 placeholder:text-slate-500 focus:border-cyan-500 focus:outline-none"
      ></textarea>
      <p class="text-xs text-slate-500">{{ t('intel.pilots.local.hint') }}</p>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" :class="BUTTON_PRIMARY_CLASS" :disabled="pasted.trim() === '' || resolving" @click="rate">{{ t('intel.pilots.local.rate') }}</button>
        <button type="button" :class="BUTTON_DEFAULT_CLASS" :disabled="pasted === '' && !hasScan" @click="clear">{{ t('intel.pilots.local.clear') }}</button>
      </div>
    </div>
    <p v-if="error !== null" role="alert" class="px-3.5 pb-3 text-sm text-red-400">{{ t('intel.pilots.local.resolveFailed', { cause: error }) }}</p>
    <template v-if="hasScan">
      <p v-if="resolving" role="status" class="border-t border-slate-800 px-3.5 py-2.5 text-xs text-slate-400">{{ t('intel.pilots.local.resolving') }}</p>
      <template v-else>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-800 px-3.5 py-2.5 text-xs text-slate-400">
          <span data-testid="intel-local-scan-summary">{{ t('intel.pilots.local.summary', { count: scan.pilotCount, unknown: scan.unknownCount }, scan.pilotCount) }}</span>
          <span v-if="isRating" role="status" data-testid="intel-local-scan-progress">{{ t('intel.pilots.local.progress', { rated: ratedCount, total: resolved.length }) }}</span>
          <span v-if="ignoredCount > 0" class="text-amber-300">{{ t('intel.pilots.local.ignored', { count: ignoredCount, limit: MAX_LOCAL_PILOTS }, ignoredCount) }}</span>
        </div>
        <p v-if="scan.alliances.length === 0" class="px-3.5 py-4 text-[13px] text-slate-400">{{ t('intel.pilots.local.noRecord') }}</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full border-collapse">
            <thead>
              <tr>
                <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.local.columns.group') }}</th>
                <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.local.columns.standing') }}</th>
                <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.local.columns.pilots') }}</th>
                <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.local.columns.unknown') }}</th>
                <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.local.columns.danger') }}</th>
                <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.local.columns.markers') }}</th>
              </tr>
            </thead>
            <tbody v-for="alliance in scan.alliances" :key="alliance.allianceId ?? 'no-alliance'" data-testid="intel-local-scan-alliance">
              <tr class="bg-slate-800/30">
                <th scope="row" :class="[TABLE_CELL_CLASS, 'text-left font-display text-[15px] font-bold text-slate-100']">
                  <span class="block max-w-64 truncate" :title="alliance.allianceName ?? t('intel.pilots.noAlliance')">{{ alliance.allianceName ?? t('intel.pilots.noAlliance') }}</span>
                </th>
                <td :class="TABLE_CELL_CLASS"><IntelStandingPill :standing="{ state: alliance.standing, value: null, source: null, reason: null }" /></td>
                <td :class="[TABLE_CELL_CLASS, 'text-right font-mono']">{{ alliance.pilotCount }}</td>
                <td :class="[TABLE_CELL_CLASS, 'text-right font-mono text-slate-300']">{{ alliance.unknownCount }}</td>
                <td :class="[TABLE_CELL_CLASS, 'text-right']"><IntelDangerScore :danger="alliance.maxDanger === null ? null : { state: 'ready', ...alliance.maxDanger }" meter /></td>
                <td :class="TABLE_CELL_CLASS">
                  <IntelLocalScanMarkers :group-key="allianceGroupKey(alliance.allianceId)" :group-name="alliance.allianceName ?? t('intel.pilots.noAlliance')" :pilots="pilotsOfAlliance(alliance)" />
                </td>
              </tr>
              <tr v-for="corporation in alliance.corporations" :key="corporation.corporationId" data-testid="intel-local-scan-corporation">
                <th scope="row" :class="[TABLE_CELL_CLASS, 'pl-7 text-left font-normal']">
                  <span class="block max-w-64 truncate text-slate-200" :title="corporation.corporationName">{{ corporation.corporationName }}</span>
                  <span class="block max-w-64 truncate text-xs text-slate-400" :title="pilotNamesOf(corporation.pilots)">{{ pilotNamesOf(corporation.pilots) }}</span>
                </th>
                <td :class="TABLE_CELL_CLASS"><IntelStandingPill :standing="{ state: corporation.standing, value: null, source: null, reason: null }" /></td>
                <td :class="[TABLE_CELL_CLASS, 'text-right font-mono']">{{ corporation.pilotCount }}</td>
                <td :class="[TABLE_CELL_CLASS, 'text-right font-mono text-slate-300']">{{ corporation.unknownCount }}</td>
                <td :class="[TABLE_CELL_CLASS, 'text-right']"><IntelDangerScore :danger="corporation.maxDanger === null ? null : { state: 'ready', ...corporation.maxDanger }" meter /></td>
                <td :class="TABLE_CELL_CLASS">
                  <IntelLocalScanMarkers :group-key="corporationGroupKey(corporation.corporationId)" :group-name="corporation.corporationName" :pilots="corporation.pilots" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="scan.unresolvedNames.length > 0" class="border-t border-slate-800 px-3.5 py-2.5 text-xs text-slate-400" data-testid="intel-local-scan-unresolved">
          <span class="font-display font-semibold uppercase tracking-[0.12em] text-amber-300">{{ t('intel.pilots.local.unresolvedTitle') }}</span>
          <span class="ml-2 font-mono text-slate-300">{{ scan.unresolvedNames.join(', ') }}</span>
        </div>
        <p class="px-3.5 pt-2.5 text-xs text-slate-500">{{ t('intel.pilots.local.unknownNote') }}</p>
        <p class="px-3.5 pb-2.5 pt-1 text-xs text-slate-500">{{ t('intel.pilots.local.markers.note') }}</p>
      </template>
    </template>
  </IntelCard>
</template>
