<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelCheckbox from '@/components/intel/IntelCheckbox.vue'
import IntelRoutePath from '@/components/intel/IntelRoutePath.vue'
import IntelSystemPicker from '@/components/intel/IntelSystemPicker.vue'
import { BUTTON_DEFAULT_CLASS, BUTTON_PRIMARY_CLASS, FIELD_CLASS } from '@/components/intel/intelStyles'
import { useOpenWindow } from '@/composables/useOpenWindow'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'
import { routeCamps, routeDangerSystemIds, routeReasons, routeTraffic, type RouteCamp, type RouteTraffic } from '@/intel/routeAdvice'
import { systemsToAvoid } from '@/intel/threats'
import { useIntelMapStore } from '@/stores/intelMap'
import { INTEL_ROUTE_PREFERENCES, type IntelRoutePreference, type SolarSystemChoice } from '@/types/intel'

const MAX_AVOIDED_SYSTEMS = 50
const SECONDS_PER_MINUTE = 60

const props = defineProps<{
  origin: SolarSystemRef | null
  reports: ChannelReport[]
  nowMs: number
}>()

const { t } = useI18n()
const intelStore = useIntelMapStore()
const queryRoute = useRoute()
const { openWaypoint } = useOpenWindow()

const departureOverride = ref<SolarSystemRef | null>(null)
const destination = ref<SolarSystemRef | null>(null)
const useBridges = ref(true)
const avoidFlagged = ref(true)
const preference = ref<IntelRoutePreference>('shortest')
const waypointOutcome = ref<'posted' | 'failed' | null>(null)

const departure = computed(() => departureOverride.value ?? props.origin)

const avoidedIds = computed(() => {
  const manual = intelStore.avoidedSolarSystemIds
  const ids = avoidFlagged.value ? systemsToAvoid(props.reports, props.nowMs, manual) : [...manual]
  return ids.slice(0, MAX_AVOIDED_SYSTEMS)
})

const shortest = computed(() => intelStore.route?.shortest ?? null)
const retained = computed(() => intelStore.route?.retained ?? null)
const reasons = computed(() => (shortest.value === null ? [] : routeReasons(shortest.value.systems.map(system => system.solarSystemId), props.reports, props.nowMs)))
const displayedPath = computed(() => retained.value ?? shortest.value)
const traffic = computed(() => (displayedPath.value === null ? [] : routeTraffic(displayedPath.value.systems.map(system => system.solarSystemId), intelStore.routeStats)))
const camps = computed(() => (displayedPath.value === null ? null : routeCamps(displayedPath.value.systems.map(system => system.solarSystemId), intelStore.routeDanger, props.nowMs)))
const warnedIds = computed(() => [...new Set([...reasons.value.map(reason => reason.solarSystemId), ...traffic.value.map(entry => entry.solarSystemId), ...(camps.value?.camps ?? []).map(camp => camp.solarSystemId)])])
const avoidedOnShortest = computed(() => (shortest.value === null ? [] : shortest.value.systems.filter(system => avoidedIds.value.includes(system.solarSystemId))))
const bridgeCount = computed(() => (shortest.value === null ? 0 : shortest.value.systems.filter(system => system.viaAnsiblexFromPrevious).length))

function nameOf(solarSystemId: number): string {
  const found = [...(shortest.value?.systems ?? []), ...(retained.value?.systems ?? [])].find(system => system.solarSystemId === solarSystemId)
  return found === undefined ? t('intel.unknown') : found.solarSystemName
}

function reasonText(reason: { solarSystemId: number; hostileCount: number | null; ageSeconds: number }): string {
  const minutes = Math.floor(reason.ageSeconds / SECONDS_PER_MINUTE)
  const system = nameOf(reason.solarSystemId)
  return reason.hostileCount === null
    ? t('intel.route.reasonUnknownCount', { system, minutes })
    : t('intel.route.reason', { system, count: reason.hostileCount, minutes }, reason.hostileCount)
}

function trafficText(entry: RouteTraffic): string {
  return t('intel.route.traffic', { system: nameOf(entry.solarSystemId), ships: entry.shipKills, pods: entry.podKills, jumps: entry.jumps })
}

function campText(camp: RouteCamp): string {
  return t('intel.route.camp', {
    system: nameOf(camp.solarSystemId),
    hints: camp.hints.map(hint => t(`intel.route.campHint.${hint}`)).join(', '),
    kills: camp.killCount,
    minutes: camp.lastKillAgeMinutes,
    readMinutes: camp.readAgeMinutes,
  })
}

function pickDestination(system: SolarSystemChoice): void {
  destination.value = { id: system.solarSystemId, name: system.solarSystemName }
}

function pickDeparture(system: SolarSystemChoice): void {
  departureOverride.value = { id: system.solarSystemId, name: system.solarSystemName }
}

function reverse(): void {
  if (departure.value === null || destination.value === null) return
  const previousDeparture = departure.value
  departureOverride.value = destination.value
  destination.value = previousDeparture
}

async function postRoute(): Promise<void> {
  if (destination.value === null) return
  waypointOutcome.value = (await openWaypoint(destination.value.id)) ? 'posted' : 'failed'
}

function applyQueryDestination(): void {
  const id = Number(queryRoute.query.to)
  const name = queryRoute.query.toName
  if (Number.isInteger(id) && typeof name === 'string') destination.value = { id, name }
}

watch(
  () => [departure.value?.id, destination.value?.id, useBridges.value, preference.value, avoidedIds.value.join(',')] as const,
  () => {
    waypointOutcome.value = null
    if (departure.value === null || destination.value === null) {
      intelStore.clearRoute()
      return
    }
    void intelStore.loadRoute({
      fromSolarSystemId: departure.value.id,
      toSolarSystemId: destination.value.id,
      useBridges: useBridges.value,
      avoidSolarSystemIds: avoidedIds.value,
      preference: preference.value,
    })
  },
  { immediate: true },
)

watch(
  () => intelStore.route,
  route => {
    if (route === null || route.shortest === null) return
    const pathSystems = [...route.shortest.systems, ...(route.retained?.systems ?? [])]
    void intelStore.loadRouteStats([...new Set(pathSystems.map(system => system.solarSystemId))])
    void intelStore.loadRouteDanger(routeDangerSystemIds((route.retained ?? route.shortest).systems.map(system => system.solarSystemId)))
  },
)

watch(() => queryRoute.query.to, applyQueryDestination, { immediate: true })
</script>

<template>
  <IntelCard :title="t('intel.route.title')">
    <div class="flex flex-col gap-2.5 px-3.5 py-3">
      <div class="grid grid-cols-2 gap-2">
        <IntelSystemPicker :label="t('intel.route.from')" :selected-name="departure === null ? null : departure.name" @pick="pickDeparture" />
        <IntelSystemPicker :label="t('intel.route.to')" :selected-name="destination === null ? null : destination.name" @pick="pickDestination" />
      </div>
      <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
        <select v-model="preference" :aria-label="t('intel.route.preference.label')" :class="FIELD_CLASS">
          <option v-for="option in INTEL_ROUTE_PREFERENCES" :key="option" :value="option">{{ t(`intel.route.preference.${option}`) }}</option>
        </select>
        <IntelCheckbox v-model="useBridges" :label="t('intel.route.useBridges')" />
        <IntelCheckbox v-model="avoidFlagged" :label="t('intel.route.avoidFlagged')" />
      </div>
      <p v-if="intelStore.errors.route !== null" role="alert" class="text-xs text-red-400">{{ t('intel.route.failed', { cause: intelStore.errors.route }) }}</p>
      <p v-else-if="departure === null" class="text-[13px] text-slate-400">{{ t('intel.route.noDeparture') }}</p>
      <p v-else-if="destination === null" class="text-[13px] text-slate-400">{{ t('intel.route.pickDestination') }}</p>
      <p v-else-if="intelStore.loading.route" class="text-[13px] text-slate-400">{{ t('intel.route.loading') }}</p>
      <p v-else-if="shortest === null" class="text-[13px] text-amber-300">{{ t('intel.route.noPath') }}</p>
      <template v-else>
        <div class="grid grid-cols-2 gap-2">
          <div class="rounded-md border bg-slate-950/60 px-2.5 py-2" :class="reasons.length > 0 ? 'border-amber-400/40' : 'border-slate-800'">
            <p class="font-display text-[10.5px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ t('intel.route.shortest') }}</p>
            <p class="font-mono text-[22px] text-slate-100">{{ shortest.jumps }} <small class="font-sans text-xs text-slate-400">{{ t('intel.route.jumps', shortest.jumps) }}<template v-if="bridgeCount > 0"> {{ t('intel.route.includingBridges', { count: bridgeCount }, bridgeCount) }}</template></small></p>
            <p v-for="reason in reasons" :key="reason.solarSystemId" class="mt-0.5 text-[11.5px] text-amber-300">{{ reasonText(reason) }}</p>
          </div>
          <div class="rounded-md border border-cyan-400/50 bg-cyan-400/10 px-2.5 py-2">
            <p class="font-display text-[10.5px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ t('intel.route.retained') }}</p>
            <template v-if="retained !== null">
              <p class="font-mono text-[22px] text-cyan-400">{{ retained.jumps }} <small class="font-sans text-xs text-slate-400">{{ t('intel.route.jumps', retained.jumps) }}</small></p>
              <p v-if="avoidedOnShortest.length > 0" class="mt-0.5 text-[11.5px] text-slate-400">{{ t('intel.route.avoids', { systems: avoidedOnShortest.map(system => system.solarSystemName).join(', ') }) }}</p>
            </template>
            <p v-else class="mt-1 text-[12.5px] text-amber-300">{{ t('intel.route.noAvoidingPath') }}</p>
          </div>
        </div>
        <p v-for="entry in traffic" :key="entry.solarSystemId" class="text-[11.5px] text-amber-300">{{ trafficText(entry) }}</p>
        <p v-if="intelStore.errors.routeStats !== null" role="status" class="text-[11.5px] text-slate-400">{{ t('intel.route.trafficUnknown') }}</p>
        <p v-for="camp in camps?.camps ?? []" :key="`camp-${camp.solarSystemId}`" class="text-[11.5px] text-red-300">{{ campText(camp) }}</p>
        <p v-if="!intelStore.loading.routeDanger && camps !== null && camps.unknownCount > 0" role="status" class="text-[11.5px] text-slate-400">{{ t('intel.route.campsUnknown', { count: camps.unknownCount }, camps.unknownCount) }}</p>
        <p v-if="camps !== null && camps.uncheckedCount > 0" role="status" class="text-[11.5px] text-slate-400">{{ t('intel.route.campsUnchecked', { count: camps.uncheckedCount }, camps.uncheckedCount) }}</p>
        <IntelRoutePath v-if="retained !== null" :systems="retained.systems" :warned-ids="warnedIds" />
      </template>
      <div class="flex items-center gap-2">
        <button type="button" :class="BUTTON_PRIMARY_CLASS" :disabled="destination === null" @click="postRoute">{{ t('intel.route.post') }}</button>
        <button type="button" :class="BUTTON_DEFAULT_CLASS" :disabled="departure === null || destination === null" @click="reverse">{{ t('intel.route.reverse') }}</button>
      </div>
      <p v-if="waypointOutcome === 'posted' && destination !== null" role="status" class="text-xs text-emerald-300">{{ t('intel.route.posted', { system: destination.name }) }}</p>
      <p v-else-if="waypointOutcome === 'failed'" role="alert" class="text-xs text-red-400">{{ t('intel.route.postFailed') }}</p>
    </div>
  </IntelCard>
</template>
