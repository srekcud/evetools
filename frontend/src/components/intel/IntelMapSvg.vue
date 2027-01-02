<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { layoutSystems } from '@/intel/mapLayout'
import { reportAgeBand, reportAgeSeconds, type ReportAgeBand } from '@/intel/reportAge'
import type { ShipPresence, TrailStep } from '@/intel/shipSightings'
import type { IntelMapLink, IntelMapSystem, IntelSystemStat } from '@/types/intel'

const REGULAR_DIMENSIONS = { width: 840, height: 480, padding: 60 }
const COMPACT_DIMENSIONS = { width: 380, height: 300, padding: 52 }
const NODE_RADIUS = 5
const REPORTED_NODE_RADIUS = 7
const KILL_RING_BASE_RADIUS = 10
const KILL_RING_MAX_EXTRA = 8
const JUMP_RING_RADIUS = 15
const BRIDGE_CURVE_OFFSET = 40
const LABEL_OFFSET_X = 11
const LABEL_OFFSET_Y = 4
const FLEET_OFFSET_Y = 17
const FLEET_TYPES_SHOWN = 2
const FLEET_COLOR = '#fcd34d'
const TRAIL_COLOR = '#fbbf24'
const TRAIL_BADGE_RADIUS = 8
const TRAIL_BADGE_TEXT_OFFSET_Y = 4

const BAND_COLOR: Record<ReportAgeBand, string> = {
  fresh: '#f87171',
  recent: '#fb923c',
  aging: '#fbbf24',
  clear: '#34d399',
  old: '#475569',
}

const props = withDefaults(defineProps<{
  compact?: boolean
  systems: IntelMapSystem[]
  links: IntelMapLink[]
  latestReportBySystem: Map<number, ChannelReport>
  statsBySystem: Map<number, IntelSystemStat>
  ownCharacterNamesBySystem: Map<number, string[]>
  nowMs: number
  originId: number | null
  selectedId: number | null
  avoidedIds: number[]
  showBridges: boolean
  showOwnCharacters: boolean
  showKills: boolean
  showJumps: boolean
  fleetBySystem?: Map<number, ShipPresence[]>
  trail?: TrailStep[]
}>(), { compact: false, fleetBySystem: () => new Map(), trail: () => [] })

const emit = defineEmits<{
  select: [solarSystemId: number]
}>()

const { t } = useI18n()

const dimensions = computed(() => (props.compact ? COMPACT_DIMENSIONS : REGULAR_DIMENSIONS))
const layout = computed(() => layoutSystems(props.systems, dimensions.value))
const placedById = computed(() => new Map(layout.value.placed.map(system => [system.solarSystemId, system])))
const nodes = computed(() => layout.value.placed.map(system => ({ system, stat: props.statsBySystem.get(system.solarSystemId) ?? null })))
const drawnLinks = computed(() =>
  props.links
    .map(link => ({ link, from: placedById.value.get(link.fromSolarSystemId), to: placedById.value.get(link.toSolarSystemId) }))
    .filter(entry => entry.from !== undefined && entry.to !== undefined && (props.showBridges || !entry.link.viaAnsiblex)),
)

function bandOf(solarSystemId: number): ReportAgeBand | null {
  const report = props.latestReportBySystem.get(solarSystemId)
  return report === undefined ? null : reportAgeBand(reportAgeSeconds(report.at, props.nowMs), report.status)
}

function colorOf(solarSystemId: number): string {
  const band = bandOf(solarSystemId)
  return band === null ? BAND_COLOR.old : BAND_COLOR[band]
}

function radiusOf(solarSystemId: number): number {
  const band = bandOf(solarSystemId)
  return band === null || band === 'old' ? NODE_RADIUS : REPORTED_NODE_RADIUS
}

function labelOf(system: IntelMapSystem): string {
  const report = props.latestReportBySystem.get(system.solarSystemId)
  const band = bandOf(system.solarSystemId)
  if (report === undefined || band === 'old' || band === 'clear' || report.hostileCount === null) return system.solarSystemName
  return `${system.solarSystemName} · ${report.hostileCount}`
}

function fleetLabelOf(solarSystemId: number): string | null {
  const presences = props.fleetBySystem.get(solarSystemId)
  if (presences === undefined || presences.length === 0) return null
  const shown = presences.slice(0, FLEET_TYPES_SHOWN).map(presence => (presence.count > 1 ? `${presence.count} ${presence.ship}` : presence.ship))
  const hidden = presences.length - FLEET_TYPES_SHOWN
  return hidden > 0 ? `${shown.join(', ')} +${hidden}` : shown.join(', ')
}

const trailLines = computed(() =>
  props.trail.flatMap((step, index) => {
    const next = props.trail[index + 1]
    if (next === undefined) return []
    const from = placedById.value.get(step.system.id)
    const to = placedById.value.get(next.system.id)
    return from === undefined || to === undefined ? [] : [{ key: `${step.order}-${next.order}`, from, to }]
  }),
)

const trailBadges = computed(() =>
  props.trail.flatMap(step => {
    const system = placedById.value.get(step.system.id)
    return system === undefined ? [] : [{ order: step.order, system }]
  }),
)

function killRingRadius(stat: IntelSystemStat): number {
  return KILL_RING_BASE_RADIUS + Math.min(stat.shipKills + stat.podKills, KILL_RING_MAX_EXTRA)
}

function bridgePath(from: { svgX: number; svgY: number }, to: { svgX: number; svgY: number }): string {
  const controlX = (from.svgX + to.svgX) / 2
  const controlY = (from.svgY + to.svgY) / 2 - BRIDGE_CURVE_OFFSET
  return `M${from.svgX} ${from.svgY} Q ${controlX} ${controlY} ${to.svgX} ${to.svgY}`
}

function nodeLabel(system: IntelMapSystem): string {
  const base = t('intel.map.systemAria', { name: system.solarSystemName, jumps: system.jumps }, system.jumps)
  const fleet = fleetLabelOf(system.solarSystemId)
  return fleet === null ? base : `${base} · ${fleet}`
}
</script>

<template>
  <div>
    <div class="relative overflow-hidden rounded-lg border border-slate-800 bg-gray-950">
      <svg :viewBox="`0 0 ${dimensions.width} ${dimensions.height}`" role="group" :aria-label="t('intel.map.svgLabel')" class="block h-auto w-full">
        <template v-for="entry in drawnLinks" :key="`${entry.link.fromSolarSystemId}-${entry.link.toSolarSystemId}`">
          <path
            v-if="entry.link.viaAnsiblex && entry.from !== undefined && entry.to !== undefined"
            :d="bridgePath(entry.from, entry.to)"
            fill="none"
            stroke="#a78bfa"
            stroke-width="1.8"
            stroke-dasharray="6 4"
          />
          <line
            v-else-if="entry.from !== undefined && entry.to !== undefined"
            :x1="entry.from.svgX"
            :y1="entry.from.svgY"
            :x2="entry.to.svgX"
            :y2="entry.to.svgY"
            stroke="#334155"
            stroke-width="1.3"
          />
        </template>
        <g
          v-for="{ system, stat } in nodes"
          :key="system.solarSystemId"
          role="button"
          tabindex="0"
          :aria-label="nodeLabel(system)"
          :aria-pressed="system.solarSystemId === selectedId"
          class="cursor-pointer outline-none focus-visible:opacity-80"
          @click="emit('select', system.solarSystemId)"
          @keydown.enter.prevent="emit('select', system.solarSystemId)"
          @keydown.space.prevent="emit('select', system.solarSystemId)"
        >
          <title>{{ nodeLabel(system) }}</title>
          <circle v-if="system.solarSystemId === originId" :cx="system.svgX" :cy="system.svgY" r="13" fill="none" stroke="#22d3ee" stroke-width="1.6" />
          <circle v-if="system.solarSystemId === selectedId" :cx="system.svgX" :cy="system.svgY" r="11" fill="none" stroke="#f1f5f9" stroke-width="1.2" />
          <circle v-if="showKills && stat !== null" :cx="system.svgX" :cy="system.svgY" :r="killRingRadius(stat)" fill="#f8717122" />
          <circle v-if="showJumps && stat !== null" :cx="system.svgX" :cy="system.svgY" :r="JUMP_RING_RADIUS" fill="none" stroke="#38bdf8" stroke-width="1" stroke-dasharray="2 3" />
          <circle :cx="system.svgX" :cy="system.svgY" :r="radiusOf(system.solarSystemId)" :fill="colorOf(system.solarSystemId)" :stroke="avoidedIds.includes(system.solarSystemId) ? '#f87171' : 'none'" stroke-width="2" />
          <rect
            v-if="showOwnCharacters && ownCharacterNamesBySystem.has(system.solarSystemId)"
            :x="system.svgX - 4"
            :y="system.svgY - 20"
            width="8"
            height="8"
            fill="#22d3ee"
            :transform="`rotate(45 ${system.svgX} ${system.svgY - 16})`"
          />
          <text :x="system.svgX + LABEL_OFFSET_X" :y="system.svgY + LABEL_OFFSET_Y" font-family="JetBrains Mono, monospace" font-size="11" :fill="system.solarSystemId === originId ? '#f1f5f9' : '#94a3b8'">
            {{ labelOf(system) }}
          </text>
          <text
            v-if="fleetLabelOf(system.solarSystemId) !== null"
            :x="system.svgX + LABEL_OFFSET_X"
            :y="system.svgY + FLEET_OFFSET_Y"
            :data-testid="`intel-map-fleet-${system.solarSystemId}`"
            font-family="JetBrains Mono, monospace"
            font-size="10"
            :fill="FLEET_COLOR"
          >
            {{ fleetLabelOf(system.solarSystemId) }}
          </text>
        </g>
        <g v-if="trail.length > 0" pointer-events="none" aria-hidden="true">
          <line
            v-for="segment in trailLines"
            :key="segment.key"
            data-testid="intel-map-trail-line"
            :x1="segment.from.svgX"
            :y1="segment.from.svgY"
            :x2="segment.to.svgX"
            :y2="segment.to.svgY"
            :stroke="TRAIL_COLOR"
            stroke-width="2"
            stroke-dasharray="5 3"
          />
          <g v-for="badge in trailBadges" :key="badge.order" font-family="JetBrains Mono, monospace" font-size="10" font-weight="700" text-anchor="middle">
            <circle :cx="badge.system.svgX" :cy="badge.system.svgY" :r="TRAIL_BADGE_RADIUS" :fill="TRAIL_COLOR" />
            <text :data-testid="`intel-map-trail-badge-${badge.order}`" :x="badge.system.svgX" :y="badge.system.svgY + TRAIL_BADGE_TEXT_OFFSET_Y" fill="#0b1222">{{ badge.order }}</text>
          </g>
        </g>
      </svg>
      <ul class="absolute bottom-2 left-2.5 flex flex-wrap gap-3 rounded bg-gray-950/80 px-1.5 py-0.5 font-display text-xs font-semibold uppercase tracking-wider text-slate-500">
        <li><span class="mr-1 inline-block h-2 w-2 bg-red-400"></span>{{ t('intel.map.legend.fresh') }}</li>
        <li><span class="mr-1 inline-block h-2 w-2 bg-orange-400"></span>{{ t('intel.map.legend.recent') }}</li>
        <li><span class="mr-1 inline-block h-2 w-2 bg-amber-400"></span>{{ t('intel.map.legend.aging') }}</li>
        <li><span class="mr-1 inline-block h-2 w-2 bg-emerald-400"></span>{{ t('intel.map.legend.clear') }}</li>
        <li><span class="mr-1 inline-block h-2 w-2 bg-violet-400"></span>{{ t('intel.map.legend.bridge') }}</li>
        <li><span class="mr-1 inline-block h-2 w-2 rotate-45 bg-cyan-400"></span>{{ t('intel.map.legend.character') }}</li>
      </ul>
    </div>
    <div v-if="layout.unplaced.length > 0" class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-slate-400">
      <span>{{ t('intel.map.unplaced') }}</span>
      <button
        v-for="system in layout.unplaced"
        :key="system.solarSystemId"
        type="button"
        class="rounded border border-slate-700 px-1.5 py-0.5 font-mono text-slate-300 hover:border-slate-500"
        @click="emit('select', system.solarSystemId)"
      >
        {{ system.solarSystemName }}
      </button>
    </div>
  </div>
</template>
