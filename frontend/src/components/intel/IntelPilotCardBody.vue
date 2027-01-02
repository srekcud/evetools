<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelStandingPill from '@/components/intel/IntelStandingPill.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import { LABEL_CLASS } from '@/components/intel/intelStyles'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { readyDanger, type PilotCard, type PilotStanding, type PilotSummary } from '@/intel/pilotDanger'
import { formatSecurityStatus, securityTone, type SecurityTone } from '@/intel/pilotProfile'
import { ownShipsIn, unassignedShipsIn, type PilotRow } from '@/intel/pilotRows'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'

const PORTRAIT_SIZE = 128
const SHIP_ICON_SIZE = 32
const FULL_BAR_PERCENT = 100
const MINIMUM_BAR_PERCENT = 4
const HOUR_LABELS = [0, 6, 12, 18]
const MINIMUM_COMBAT_KILLS = 5
const SECONDS_PER_HOUR = 3600
const SECURITY_TONE_CLASS = {
  negative: 'text-red-400',
  neutral: 'text-slate-100',
  positive: 'text-slate-100',
} as const satisfies Record<SecurityTone, string>
const PANEL_ORDER_CLASS = {
  identity: 'order-1',
  danger: 'order-2',
  figures: 'order-3',
  status: 'order-4',
  ships: 'order-5',
  seenByIntel: 'order-6',
  hotdrop: 'order-7',
  hints: 'order-8',
  topShips: 'order-9',
  combat: 'order-10',
  profile: 'order-11',
  sourceNote: 'order-12',
} as const

type PanelSection = keyof typeof PANEL_ORDER_CLASS

const props = withDefaults(defineProps<{
  row: PilotRow
  nowMs: number
  summary?: PilotSummary | null
  card?: PilotCard | null
  cardError?: string | null
  retryAfterSeconds?: number | null
  panel?: boolean
}>(), { summary: null, card: null, cardError: null, retryAfterSeconds: null, panel: false })

const { t } = useI18n()
const { getCharacterPortraitUrl, getTypeIconUrl, onImageError } = useEveImages()
const { formatDateTime, formatNumber } = useFormatters()

const zkillboard = computed(() => (props.card === null ? null : props.card.zkillboard))
const danger = computed(() => {
  if (zkillboard.value !== null) return zkillboard.value
  return props.summary
})
const figures = computed(() => {
  const source = zkillboard.value ?? props.summary
  if (source === null || source.state !== 'ready' || source.shipsDestroyed === null || source.shipsLost === null) return null
  return { destroyed: source.shipsDestroyed, lost: source.shipsLost }
})
const standing = computed<PilotStanding | null>(() => {
  if (props.card !== null) return props.card.standing
  return props.summary === null ? null : props.summary.standing
})
const retryAfter = computed(() => (zkillboard.value === null ? props.retryAfterSeconds : zkillboard.value.retryAfterSeconds))
const hotdrop = computed(() => (zkillboard.value === null || !showsShips.value ? null : zkillboard.value.hotdrop))
const unknownHotdropHints = computed(() => (hotdrop.value === null ? '' : hotdrop.value.unknownHints.map(hint => t(`intel.pilots.card.hotdropHints.${hint}`)).join(', ')))
const hotdropUnknownTitle = computed(() => (hotdrop.value === null ? undefined : unavailableTitle(hotdrop.value)))
const combat = computed(() => (zkillboard.value === null || !showsShips.value ? null : zkillboard.value.combat))
const combatUnknownTitle = computed(() => (combat.value === null ? undefined : unavailableTitle(combat.value)))
const mostKillsInAnHour = computed(() => (combat.value === null ? 0 : Math.max(...combat.value.hourlyKills)))
const topShips = computed(() => (zkillboard.value === null ? [] : zkillboard.value.topShips))
const mostKills = computed(() => Math.max(...topShips.value.map(ship => ship.kills)))
const showsShips = computed(() => zkillboard.value !== null && danger.value !== null && readyDanger(danger.value) !== null)
const profile = computed(() => (props.card === null ? null : props.card.profile))
const securityStatusText = computed(() => (profile.value === null ? null : formatSecurityStatus(profile.value.securityStatus)))
const securityStatusClass = computed(() => {
  if (profile.value === null || profile.value.securityStatus === null) return ''
  return SECURITY_TONE_CLASS[securityTone(profile.value.securityStatus)]
})
const collapsibleTag = computed(() => (props.panel ? 'details' : 'div'))
const collapsibleTitleTag = computed(() => (props.panel ? 'summary' : 'p'))
const collapsibleTitleClass = computed(() => [LABEL_CLASS, props.panel ? 'cursor-pointer' : 'mb-1.5'])
const combatOpenAttributes = computed(() => (props.panel ? { open: true } : {}))

function orderOf(section: PanelSection): string {
  return props.panel ? PANEL_ORDER_CLASS[section] : ''
}

function unavailableTitle(reading: { state: string; retryAfterSeconds: number | null }): string | undefined {
  if (reading.state !== 'unavailable') return undefined
  return reading.retryAfterSeconds === null ? t('intel.danger.unavailableNoDelay') : t('intel.danger.unavailable', { seconds: reading.retryAfterSeconds })
}

function hourBarPercent(kills: number): number {
  return mostKillsInAnHour.value === 0 ? 0 : Math.max(MINIMUM_BAR_PERCENT, (kills / mostKillsInAnHour.value) * FULL_BAR_PERCENT)
}

function seenAt(at: number): string {
  const ageSeconds = reportAgeSeconds(at, props.nowMs)
  const age = formatReportAge(ageSeconds)
  if (age === null) return t('intel.unknown')
  return ageSeconds < SECONDS_PER_HOUR ? t('intel.pilots.ago', { age }) : formatDateTime(new Date(at).toISOString())
}
</script>

<template>
  <div class="flex flex-col gap-3" :class="panel ? 'text-slate-200' : 'p-3.5'" data-testid="intel-pilot-card-body">
    <div class="grid grid-cols-[72px_1fr] items-center gap-3" :class="orderOf('identity')">
      <img loading="lazy" decoding="async" :src="getCharacterPortraitUrl(row.characterId, PORTRAIT_SIZE)" alt="" class="h-[72px] w-[72px] rounded" @error="onImageError" />
      <div class="min-w-0">
        <p class="truncate font-display text-[19px] font-bold text-slate-100" :title="row.name">{{ row.name }}</p>
        <p v-if="row.unresolved" class="text-[12.5px] text-amber-300">{{ t('intel.pilots.unresolved') }}</p>
        <template v-else>
          <p class="truncate text-[12.5px] text-slate-400" :title="row.corporationName ?? undefined">{{ row.corporationName }}</p>
          <p class="truncate text-[12.5px] text-slate-400" :title="row.allianceName ?? undefined">{{ row.allianceName === null ? t('intel.pilots.noAlliance') : row.allianceName }}</p>
        </template>
        <p class="mt-0.5 flex items-center gap-1.5 text-[12.5px] text-slate-400">
          {{ t('intel.danger.standing.label') }}
          <IntelStandingPill :standing="standing" />
          <span v-if="standing !== null && standing.source !== null" class="truncate">{{ t(`intel.danger.standing.sources.${standing.source}`) }}</span>
        </p>
      </div>
    </div>
    <div class="flex items-center justify-between gap-3" :class="orderOf('danger')">
      <span :class="LABEL_CLASS">{{ t('intel.pilots.columns.danger') }}</span>
      <IntelDangerScore :danger="danger" :retry-after-seconds="retryAfter" level large />
    </div>
    <div v-if="figures !== null" class="grid grid-cols-3 gap-px overflow-hidden rounded-md bg-slate-800" :class="orderOf('figures')">
      <div class="bg-slate-900 px-2.5 py-2">
        <p :class="LABEL_CLASS">{{ t('intel.pilots.card.destroyed') }}</p>
        <p class="font-mono text-lg text-slate-100">{{ formatNumber(figures.destroyed, 0) }}</p>
      </div>
      <div class="bg-slate-900 px-2.5 py-2">
        <p :class="LABEL_CLASS">{{ t('intel.pilots.card.lost') }}</p>
        <p class="font-mono text-lg text-slate-100">{{ formatNumber(figures.lost, 0) }}</p>
      </div>
      <div v-if="zkillboard !== null" class="bg-slate-900 px-2.5 py-2">
        <p :class="LABEL_CLASS">{{ t('intel.pilots.card.recentActivity') }}</p>
        <p class="font-mono text-lg text-slate-100">{{ t('intel.pilots.card.recentKills', { count: zkillboard.recentKills }, zkillboard.recentKills) }}</p>
      </div>
    </div>
    <component :is="collapsibleTag" v-if="profile !== null" :class="orderOf('profile')" data-testid="intel-pilot-profile">
      <component :is="collapsibleTitleTag" :class="collapsibleTitleClass">{{ t('intel.pilots.card.profile.title') }}</component>
      <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-md bg-slate-800" :class="panel ? 'mt-1.5' : ''">
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.profile.age') }}</dt>
          <dd class="font-mono text-lg text-slate-100">
            <template v-if="profile.ageDays !== null">{{ t('intel.pilots.card.profile.ageDays', { count: formatNumber(profile.ageDays, 0) }, profile.ageDays) }}</template>
            <UnknownValue v-else />
          </dd>
        </div>
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.profile.securityStatus') }}</dt>
          <dd class="font-mono text-lg" :class="securityStatusClass">
            <template v-if="securityStatusText !== null">{{ securityStatusText }}</template>
            <UnknownValue v-else />
          </dd>
        </div>
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.profile.corporations') }}</dt>
          <dd class="font-mono text-lg text-slate-100">
            <template v-if="profile.recentCorporationCount !== null">{{ formatNumber(profile.recentCorporationCount, 0) }}</template>
            <UnknownValue v-else />
          </dd>
        </div>
      </dl>
      <p class="mt-1 text-[12.5px] leading-snug text-slate-500">{{ t('intel.pilots.card.profile.note') }}</p>
    </component>
    <div v-if="showsShips && topShips.length > 0" :class="orderOf('topShips')">
      <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.pilots.card.topShips') }}</p>
      <ul class="flex flex-col gap-1.5">
        <li v-for="ship in topShips" :key="ship.shipTypeId" class="flex items-center gap-2 text-[13px] text-slate-200">
          <img loading="lazy" decoding="async" :src="getTypeIconUrl(ship.shipTypeId, SHIP_ICON_SIZE)" alt="" class="h-[26px] w-[26px] shrink-0 rounded-sm" @error="onImageError" />
          <span class="w-24 shrink-0 truncate" :title="`${ship.shipName} · ${ship.groupName}`">{{ ship.shipName }}</span>
          <span class="relative h-1 min-w-0 flex-1 bg-white/10" aria-hidden="true">
            <i class="absolute inset-y-0 left-0 bg-slate-400" :style="{ width: `${(ship.kills / mostKills) * FULL_BAR_PERCENT}%` }"></i>
          </span>
          <span class="w-8 shrink-0 text-right font-mono text-xs text-slate-400">{{ ship.kills }}</span>
        </li>
      </ul>
    </div>
    <ul v-if="showsShips && zkillboard !== null && zkillboard.hints.length > 0" class="flex flex-wrap gap-1.5" :class="orderOf('hints')">
      <li v-for="hint in zkillboard.hints" :key="hint" class="rounded-sm border border-red-400/50 px-2 py-px font-display text-xs font-bold uppercase tracking-wider text-red-400">{{ t(`intel.pilots.card.hints.${hint}`) }}</li>
    </ul>
    <div v-if="hotdrop !== null && (hotdrop.hints.length > 0 || hotdrop.unknownHints.length > 0)" class="flex flex-col" :class="[panel ? 'gap-1.5' : 'gap-3', orderOf('hotdrop')]" data-testid="intel-pilot-hotdrop">
      <p v-if="panel && hotdrop.hints.length > 0" :class="LABEL_CLASS">{{ t('intel.pilots.card.hotdropLabel') }}</p>
      <ul v-if="hotdrop.hints.length > 0" class="flex flex-wrap gap-1.5" :aria-label="t('intel.pilots.card.hotdropLabel')">
        <li v-for="hint in hotdrop.hints" :key="hint" class="rounded-sm border border-amber-400/60 px-2 py-px font-display text-xs font-bold uppercase tracking-wider text-amber-300">{{ t(`intel.pilots.card.hotdropHints.${hint}`) }}</li>
      </ul>
      <p v-if="hotdrop.unknownHints.length > 0" class="text-xs text-slate-500" :title="hotdropUnknownTitle">{{ t('intel.pilots.card.hotdropUnknown', { hints: unknownHotdropHints }) }}</p>
    </div>
    <component :is="collapsibleTag" v-if="combat !== null && combat.state === 'ready' && combat.killCount !== null && combat.soloPercentage !== null && combat.averageGangSize !== null" v-bind="combatOpenAttributes" :class="orderOf('combat')" data-testid="intel-pilot-combat">
      <component :is="collapsibleTitleTag" :class="collapsibleTitleClass">{{ t('intel.pilots.card.combatTitle') }}</component>
      <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-md bg-slate-800" :class="panel ? 'mt-1.5' : ''">
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.combatSolo') }}</dt>
          <dd class="font-mono text-lg text-slate-100">{{ formatNumber(combat.soloPercentage, 0) }} %</dd>
        </div>
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.combatGang') }}</dt>
          <dd class="font-mono text-lg text-slate-100">{{ formatNumber(combat.averageGangSize, 1) }}</dd>
        </div>
        <div class="bg-slate-900 px-2.5 py-2">
          <dt :class="LABEL_CLASS">{{ t('intel.pilots.card.combatKills') }}</dt>
          <dd class="font-mono text-lg text-slate-100">{{ formatNumber(combat.killCount, 0) }}</dd>
        </div>
      </dl>
      <p :class="[LABEL_CLASS, 'mb-1 mt-2']">{{ t('intel.pilots.card.combatHours') }}</p>
      <ol class="flex h-10 items-end gap-px" data-testid="combat-hours">
        <li v-for="(kills, hour) in combat.hourlyKills" :key="hour" class="flex h-full flex-1 items-end" :title="t('intel.pilots.card.combatHourKills', { hour, count: kills }, kills)">
          <i class="block w-full" :class="kills === 0 ? 'bg-white/10' : 'bg-slate-300'" :style="{ height: `${kills === 0 ? MINIMUM_BAR_PERCENT : hourBarPercent(kills)}%` }"></i>
        </li>
      </ol>
      <div class="mt-0.5 flex justify-between font-mono text-xs text-slate-500" aria-hidden="true">
        <span v-for="hour in HOUR_LABELS" :key="hour">{{ hour }}</span>
      </div>
      <div class="mt-2 grid grid-cols-2 gap-3">
        <div>
          <p :class="[LABEL_CLASS, 'mb-1']">{{ t('intel.pilots.card.combatSystems') }}</p>
          <ul class="flex flex-col gap-0.5 text-[12.5px] text-slate-200">
            <li v-for="system in combat.systems" :key="system.solarSystemId" class="flex justify-between gap-2">
              <span class="min-w-0 truncate"><template v-if="system.solarSystemName !== null">{{ system.solarSystemName }}</template><UnknownValue v-else /></span>
              <span class="shrink-0 font-mono text-slate-400">{{ system.kills }}</span>
            </li>
          </ul>
        </div>
        <div>
          <p :class="[LABEL_CLASS, 'mb-1']">{{ t('intel.pilots.card.combatShips') }}</p>
          <ul class="flex flex-col gap-0.5 text-[12.5px] text-slate-200">
            <li v-for="ship in combat.ships" :key="ship.shipTypeId" class="flex justify-between gap-2">
              <span class="min-w-0 truncate"><template v-if="ship.shipName !== null">{{ ship.shipName }}</template><UnknownValue v-else /></span>
              <span class="shrink-0 font-mono text-slate-400">{{ ship.kills }}</span>
            </li>
          </ul>
        </div>
      </div>
      <p class="mt-1 text-[12.5px] leading-snug text-slate-500">{{ t('intel.pilots.card.combatNote') }}</p>
    </component>
    <p v-else-if="combat !== null" class="text-xs text-slate-500" :class="orderOf('combat')" :title="combatUnknownTitle">{{ t('intel.pilots.card.combatUnknown', { count: MINIMUM_COMBAT_KILLS }) }}</p>
    <p v-if="cardError !== null" role="alert" class="text-xs text-red-400" :class="orderOf('status')">{{ t('intel.pilots.card.failed', { cause: cardError }) }}</p>
    <p v-else-if="card === null && row.characterId !== null" class="text-xs text-slate-400" :class="orderOf('status')" role="status">{{ t('intel.pilots.card.loading') }}</p>
    <div :class="orderOf('ships')">
      <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.pilots.columns.ships') }}</p>
      <p class="text-[13px] text-slate-200">
        <template v-if="row.ships.length > 0">{{ row.ships.join(', ') }}</template>
        <span v-else class="text-slate-400">{{ t('intel.pilots.shipsUnspecified') }}</span>
      </p>
      <p v-if="row.unassignedShips.length > 0" class="text-xs text-slate-400">{{ t('intel.pilots.shipsUnassigned', { ships: row.unassignedShips.join(', ') }) }}</p>
    </div>
    <div :class="orderOf('seenByIntel')">
      <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.pilots.card.seenByIntel') }}</p>
      <ul class="flex flex-col gap-1 text-[12.5px] text-slate-300">
        <li v-for="report in row.history" :key="`${report.at}-${report.channel}-${report.system.id}`" class="flex justify-between gap-3">
          <span class="min-w-0 truncate">{{ report.system.name }}<template v-if="ownShipsIn(report, row.name).length > 0"> · {{ ownShipsIn(report, row.name).join(', ') }}</template><template v-if="unassignedShipsIn(report).length > 0"> · {{ t('intel.pilots.shipsUnassigned', { ships: unassignedShipsIn(report).join(', ') }) }}</template></span>
          <span class="shrink-0 font-mono text-slate-400">{{ seenAt(report.at) }}</span>
        </li>
      </ul>
    </div>
    <p class="text-[12.5px] leading-snug text-slate-500" :class="orderOf('sourceNote')">{{ t('intel.pilots.card.sourceNote') }}</p>
  </div>
</template>
