<script setup lang="ts">
import ChainStepMark from './ChainStepMark.vue'
import { computed, nextTick, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IskAmount from '@/components/common/IskAmount.vue'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { useJobDisplayLabel } from '@/composables/useJobDisplayLabel'
import { useNow } from '@/composables/useNow'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, ChainJob, ChainNode, ChainSkillGap, ChainStage, ChainStatus, JobMatch } from '@/stores/group-industry/types'
import { showsBlueprintEfficiency } from './blueprintEfficiency'
import BlueprintNameCopyButton from './BlueprintNameCopyButton.vue'
import { chainStatusChipClass, chainStatusDotClass } from './chainStatus'
import { filterChainNodes } from './chainStatusFilter'
import { copyGroupTotalsOf, type GroupJobMatch } from './copyGroupTotals'
import { collapseIdenticalCopyNodes } from './copyNodeGroups'
import ChainJobLocations from './ChainJobLocations.vue'
import ContainerLineStatus from './ContainerLineStatus.vue'
import { containerLineOf, isPartlyCoveredByTheContainer } from './jobContainerCoverage'
import { formatCountdown } from './jobCountdown'
import { jobDisplayOf } from './jobDisplayState'
import { isLinkableActivity } from './jobLinking'
import LinePurchases from './LinePurchases.vue'
import LineReservation from './LineReservation.vue'
import UnclaimedStockBadge from './UnclaimedStockBadge.vue'
import UnknownContributionValue from './UnknownContributionValue.vue'

type LevelHeader = {
  kind: 'header'
  key: string
  levelKey: string
  level: number | null
  jobCount: number
}

type JobRow = {
  kind: 'row'
  key: string
  node: ChainNode
  endDate: string | null
  copyCount: number
  totalCopySeconds: number | null
  runs: number | null
  matchedRuns: number | undefined
  jobMatches: GroupJobMatch[]
}

type CharacterEntry = {
  key: string
  name: string | null
  quantity: number | null
}

const STAGE_RANK: Partial<Record<ChainStage, number>> = {
  blueprint: 0,
  component: 1,
  product: 2,
}

const JOB_NOT_SEEN_STATUSES: readonly ChainStatus[] = ['todo', 'missing_materials']
const UNKNOWN_LEVEL_KEY = 'unknown'
const PLANNED_OUTSIDE_FAVORITE_SYSTEM = 'best_outside_favorite_system'

const props = defineProps<{
  nodes: ChainNode[]
  selectedId: string | null
  projectId?: string
  canMark?: boolean
  markableNodeIds?: readonly string[]
  canLinkJobs?: boolean
  canUnlinkJobs?: boolean
  statusFilter?: readonly ChainStatus[]
}>()

defineEmits<{
  marked: []
  contribute: [bomItem: BomItem]
  'link-job': [line: BomItem]
  'unlink-job': [matchId: string]
}>()

const { t } = useI18n()

function skillGapLabel(gap: ChainSkillGap): string {
  const skill = gap.skillName ?? `#${gap.skillId}`
  return gap.heldLevel === null
    ? t('groupIndustry.chain.skillGaps.itemUnknown', { skill, required: gap.requiredLevel })
    : t('groupIndustry.chain.skillGaps.item', { skill, required: gap.requiredLevel, held: gap.heldLevel })
}
const { jobDisplayLabel } = useJobDisplayLabel()
const now = useNow()

function countdownWithDays(days: number, clock: string): string {
  return t('common.time.countdownWithDays', { days, clock })
}

function displayOf(jobMatch: JobMatch) {
  return jobDisplayOf(jobMatch, now.value)
}

function countdownOf(jobMatch: JobMatch): string | null {
  const display = displayOf(jobMatch)
  if (jobMatch.endDate === null || display.state !== 'running' || display.remainingMs === null) return null
  return formatCountdown(jobMatch.endDate, now.value, countdownWithDays)
}
const projectStore = useGroupProjectStore()
const isSoloProject = computed(() => projectStore.currentProject?.solo === true)
const bomItemById = computed(() => new Map(projectStore.bomItems.map(item => [item.id, item])))

function bomItemOf(node: ChainNode): BomItem | undefined {
  return bomItemById.value.get(node.id)
}
const { getTypeIconUrl, onImageError } = useEveImages()
const { formatDateTime, formatDuration, formatNumber } = useFormatters()

const COLUMN_KEYS = ['element', 'runs', 'character', 'status', 'realCost', 'inOut', 'structure', 'reservation'] as const

const COLUMN_WIDTH_PERCENT: Record<(typeof COLUMN_KEYS)[number], number> = {
  element: 20,
  runs: 10,
  character: 11,
  status: 15,
  realCost: 9,
  inOut: 12,
  structure: 10,
  reservation: 13,
}

const rowElements = new Map<string, Element>()

const jobNodes = computed(() => props.nodes.filter(node => STAGE_RANK[node.stage] !== undefined))

function levelKeyOf(level: number | null): string {
  return level === null ? UNKNOWN_LEVEL_KEY : String(level)
}

function levelRank(node: ChainNode): number {
  return node.level ?? Number.POSITIVE_INFINITY
}

function stageRank(node: ChainNode): number {
  return STAGE_RANK[node.stage] ?? Number.POSITIVE_INFINITY
}

const jobNodeById = computed(() => new Map(jobNodes.value.map(node => [node.id, node])))

function sortName(node: ChainNode): string {
  const target = node.stage === 'blueprint' && node.parentId !== null ? jobNodeById.value.get(node.parentId) : undefined
  return (target ?? node).typeName ?? ''
}

function compareJobs(left: ChainNode, right: ChainNode): number {
  if (levelRank(left) !== levelRank(right)) return levelRank(left) < levelRank(right) ? -1 : 1
  return sortName(left).localeCompare(sortName(right)) || stageRank(left) - stageRank(right)
}

const listItems = computed<(LevelHeader | JobRow)[]>(() => {
  const items: (LevelHeader | JobRow)[] = []
  let currentHeader: LevelHeader | null = null
  const visibleNodes = [...filterChainNodes(jobNodes.value, props.statusFilter ?? [])].sort(compareJobs)
  for (const { node, copyCount, totalCopySeconds, memberIds } of collapseIdenticalCopyNodes(visibleNodes)) {
    if (currentHeader === null || currentHeader.level !== node.level) {
      currentHeader = { kind: 'header', key: `level-${levelKeyOf(node.level)}`, levelKey: levelKeyOf(node.level), level: node.level, jobCount: 0 }
      items.push(currentHeader)
    }
    currentHeader.jobCount += 1
    const members = memberIds.flatMap(memberId => {
      const member = jobNodeById.value.get(memberId)
      return member === undefined ? [] : [member]
    })
    const { runs, matchedRuns, jobMatches } = copyGroupTotalsOf(members, bomItemOf)
    items.push({ kind: 'row', key: `row-${node.id}`, node, endDate: latestEndDate(node.jobs), copyCount, totalCopySeconds, runs, matchedRuns, jobMatches })
  }
  return items
})

function trackRow(nodeId: string, element: unknown): void {
  if (element instanceof Element) rowElements.set(nodeId, element)
  else rowElements.delete(nodeId)
}

function scrollToSelected(): void {
  if (props.selectedId === null) return
  rowElements.get(props.selectedId)?.scrollIntoView({ block: 'center' })
}

onMounted(scrollToSelected)

watch(
  () => props.selectedId,
  () => { void nextTick(scrollToSelected) },
)

function characterEntries(node: ChainNode): CharacterEntry[] {
  if (node.suppliers.length > 0) {
    return node.suppliers.map(supplier => ({
      key: `${supplier.participantId}-${supplier.type}`,
      name: supplier.characterName,
      quantity: node.suppliers.length > 1 ? supplier.quantity : null,
    }))
  }
  const installers = new Set(node.jobs.flatMap(job => (job.characterName === null ? [] : [job.characterName])))
  return [...installers].map(name => ({ key: name, name, quantity: null }))
}

function latestEndDate(jobs: ChainJob[]): string | null {
  const ends = jobs.flatMap(job => (job.endDate === null ? [] : [job.endDate]))
  if (ends.length === 0) return null
  return ends.reduce((latest, end) => (new Date(end) > new Date(latest) ? end : latest))
}

function plansStructure(node: ChainNode): boolean {
  return node.activity === 'manufacturing' || node.activity === 'reaction'
}
</script>

<template>
  <div data-testid="chain-tree">
    <table class="w-full table-fixed text-sm">
      <colgroup>
        <col v-for="column in COLUMN_KEYS" :key="column" :style="{ width: `${COLUMN_WIDTH_PERCENT[column]}%` }" />
      </colgroup>
      <thead>
        <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800">
          <th
            v-for="column in COLUMN_KEYS"
            :key="column"
            class="py-2.5 px-2 break-words"
            :class="column === 'runs' || column === 'realCost' ? 'text-right' : 'text-left'"
          >{{ column === 'reservation' ? (isSoloProject ? '' : t('groupIndustry.reservation.reservedBy')) : t(`groupIndustry.chain.columns.${column}`) }}</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-800/30">
        <tr v-if="listItems.length === 0 && jobNodes.length > 0" data-testid="chain-filter-empty">
          <td :colspan="COLUMN_KEYS.length" class="py-6 px-2 text-center text-slate-500">{{ t('groupIndustry.chain.filter.empty') }}</td>
        </tr>
        <template v-for="item in listItems" :key="item.key">
          <tr
            v-if="item.kind === 'header'"
            :data-testid="`chain-level-${item.levelKey}`"
            class="bg-slate-800/40"
          >
            <th :colspan="COLUMN_KEYS.length" scope="colgroup" class="py-1.5 px-2 text-left text-xs uppercase tracking-wider text-cyan-300">
              <template v-if="item.level !== null">{{ t('groupIndustry.chain.level.title', { level: item.level }) }}</template>
              <template v-else>
                {{ t('groupIndustry.chain.level.unknown') }}
                <span class="ml-2 normal-case tracking-normal text-violet-300">{{ t('groupIndustry.chain.level.unknownCause') }}</span>
              </template>
              <span class="ml-2 font-mono normal-case tracking-normal text-slate-500">{{ t('groupIndustry.chain.level.count', item.jobCount) }}</span>
            </th>
          </tr>
          <tr
            v-else
            :ref="element => trackRow(item.node.id, element)"
            :data-testid="`chain-row-${item.node.id}`"
            :aria-selected="item.node.id === selectedId"
            class="hover:bg-slate-800/30 align-top"
            :class="item.node.id === selectedId ? 'bg-cyan-500/10' : ''"
          >
          <td class="py-2 px-2">
            <div class="flex items-center gap-1.5 min-w-0">
              <img
                loading="lazy"
                decoding="async"
                width="24"
                height="24"
                v-if="item.node.typeId !== null"
                :src="getTypeIconUrl(item.node.typeId, 32)"
                alt=""
                class="w-6 h-6 rounded border border-slate-700 shrink-0"
                @error="onImageError"
              />
              <span v-else data-testid="chain-icon-placeholder" class="w-6 h-6 shrink-0" aria-hidden="true"></span>
              <span class="block truncate min-w-0 font-medium text-slate-200" :title="item.node.typeName ?? undefined">{{ item.node.typeName }}</span>
              <span
                v-if="item.copyCount > 1"
                data-testid="chain-copy-count"
                class="shrink-0 px-1 rounded-sm bg-cyan-500/10 font-mono text-xs text-cyan-300"
                :title="t('groupIndustry.chain.copyCount.title', { count: item.copyCount })"
              >{{ t('groupIndustry.chain.copyCount.label', { count: item.copyCount }) }}</span>
              <BlueprintNameCopyButton :blueprint-name="item.node.blueprintName" />
            </div>
            <p
              v-if="item.node.activity !== null"
              data-testid="chain-activity"
              class="mt-0.5 text-xs text-slate-400"
              :title="t('groupIndustry.chain.columns.activity')"
            >{{ t(`groupIndustry.chain.activity.${item.node.activity}`) }}</p>
            <ul
              v-if="item.node.skillGaps.length > 0"
              data-testid="chain-skill-gaps"
              class="mt-1 flex flex-wrap gap-1 text-xs"
              :title="t('groupIndustry.chain.skillGaps.title')"
            >
              <li
                v-for="gap in item.node.skillGaps"
                :key="gap.skillId"
                data-testid="chain-skill-gap"
                :class="['px-1 rounded-sm', gap.heldLevel === null ? 'bg-amber-500/10 text-amber-400' : 'bg-red-500/10 text-red-400']"
              >{{ skillGapLabel(gap) }}</li>
            </ul>
            <template v-if="bomItemOf(item.node) !== undefined">
              <ContainerLineStatus v-if="containerLineOf(bomItemOf(item.node)!) !== undefined" :verification="containerLineOf(bomItemOf(item.node)!)!" />
              <p
                v-if="isPartlyCoveredByTheContainer(bomItemOf(item.node)!)"
                data-testid="job-container-remaining"
                class="mt-1 text-xs text-sky-400"
              >{{ t('groupIndustry.jobs.containerRemaining', { covered: formatNumber(bomItemOf(item.node)!.containerQuantity ?? 0, 0), required: formatNumber(bomItemOf(item.node)!.requiredQuantity, 0), remaining: formatNumber(bomItemOf(item.node)!.remainingQuantity, 0) }) }}</p>
              <p
                v-if="bomItemOf(item.node)!.expectedBlueprintCopies !== undefined && bomItemOf(item.node)!.expectedBlueprintCopies !== null"
                data-testid="invention-expected-copies"
                class="mt-1 text-xs text-sky-400"
              >{{ t('groupIndustry.jobs.expectedBlueprintCopies', { count: formatNumber(bomItemOf(item.node)!.expectedBlueprintCopies, 1) }) }}</p>
              <UnclaimedStockBadge v-if="bomItemOf(item.node)!.jobGroup === 'component'" :item="bomItemOf(item.node)!" />
              <ul v-if="item.jobMatches.length > 0" class="mt-1 space-y-0.5">
                <li
                  v-for="{ match: jobMatch, lineCount } in item.jobMatches"
                  :key="jobMatch.id"
                  data-testid="job-match"
                  class="text-xs text-slate-500"
                >
                  <span v-if="jobMatch.characterName !== null" class="text-slate-400">{{ jobMatch.characterName }}</span>
                  &middot; {{ formatNumber(jobMatch.runs, 0) }} {{ t('groupIndustry.jobs.runs') }}
                  &middot; <span data-testid="job-match-state" :data-state="displayOf(jobMatch).state">{{ jobDisplayLabel(displayOf(jobMatch).state) }}</span>
                  <template v-if="countdownOf(jobMatch) !== null">
                    &middot; <span data-testid="job-match-countdown" class="font-mono tabular-nums">{{ countdownOf(jobMatch) }}</span>
                  </template>
                  <template v-if="jobMatch.successfulRuns !== undefined && jobMatch.successfulRuns !== null">
                    &middot; <span data-testid="job-match-obtained-copies" class="text-sky-400">{{ t('groupIndustry.jobs.obtainedBlueprintCopies', { count: formatNumber(jobMatch.successfulRuns, 0) }) }}</span>
                  </template>
                  <button
                    v-if="canUnlinkJobs === true && lineCount === 1"
                    type="button"
                    data-testid="job-match-unlink"
                    class="ml-2 px-1.5 py-0.5 rounded-sm text-xs text-slate-400 hover:text-red-400 border border-slate-700 hover:border-red-500/30 transition-colors"
                    @click="$emit('unlink-job', jobMatch.id)"
                  >{{ t('groupIndustry.jobs.unlink') }}</button>
                </li>
              </ul>
              <button
                v-if="canLinkJobs === true && isLinkableActivity(bomItemOf(item.node)!)"
                type="button"
                data-testid="link-job-open"
                class="mt-1 px-2 py-0.5 rounded-sm text-xs bg-slate-700 hover:bg-slate-600 text-slate-200 transition-colors"
                @click="$emit('link-job', bomItemOf(item.node)!)"
              >{{ t('groupIndustry.jobs.linkJob') }}</button>
              <LinePurchases v-if="bomItemOf(item.node)!.jobGroup === 'component'" :item="bomItemOf(item.node)!" />
            </template>
          </td>

          <td class="py-2 px-2 text-right font-mono text-slate-300">
            <span data-testid="chain-runs" class="block">
              <template v-if="item.runs !== null">{{ formatNumber(item.runs, 0) }}</template>
            </span>
            <span
              v-if="item.matchedRuns !== undefined"
              data-testid="matched-runs"
              class="block text-xs font-sans text-cyan-400"
            >{{ t('groupIndustry.jobs.matchedRuns', { runs: formatNumber(item.matchedRuns, 0) }) }}</span>
            <span
              data-testid="chain-me-te"
              class="block text-xs font-sans text-slate-400 break-words"
              :title="t('groupIndustry.chain.columns.meTe')"
            >
              <template v-if="showsBlueprintEfficiency(item.node.activity) && item.node.meLevel !== null && item.node.teLevel !== null">{{ t('groupIndustry.chain.meTeValue', { me: item.node.meLevel, te: item.node.teLevel }) }}</template>
            </span>
          </td>

          <td class="py-2 px-2 text-slate-300">
            <span v-for="entry in characterEntries(item.node)" :key="entry.key" class="block truncate" :title="entry.name ?? undefined">
              <template v-if="entry.name !== null">{{ entry.name }}</template>
              <span v-else class="text-violet-300">{{ t('groupIndustry.chain.characterUnknown') }}</span>
              <span v-if="entry.quantity !== null" class="ml-1 font-mono text-xs text-slate-500">×{{ formatNumber(entry.quantity, 0) }}</span>
            </span>
          </td>

          <td class="py-2 px-2">
            <span
              data-testid="chain-status"
              class="inline-flex items-center gap-1.5 px-1.5 py-0.5 rounded-sm border text-xs"
              :class="chainStatusChipClass(item.node.status)"
            >
              <i class="inline-block w-1.5 h-1.5 rounded-full" :class="chainStatusDotClass(item.node.status)"></i>{{ t(`groupIndustry.chain.status.${item.node.status}`) }}
            </span>
            <ChainStepMark
              v-if="item.node.activity !== null && projectId !== undefined"
              :project-id="projectId"
              :node="item.node"
              :can-mark="canMark === true || markableNodeIds?.includes(item.node.id) === true"
              @marked="$emit('marked')"
            />

            <div data-testid="chain-end" class="mt-1 text-slate-400 break-words" :title="t('groupIndustry.chain.columns.end')">
              <template v-if="item.endDate !== null">{{ formatDateTime(item.endDate) }}</template>
              <template v-else-if="item.node.plannedCopyDuration !== null">
                <span
                  v-if="item.node.plannedCopyDuration.seconds !== null"
                  data-testid="chain-planned-copy-duration"
                  class="font-mono tabular-nums text-cyan-300"
                  :title="item.node.plannedCopyDuration.characterName ?? undefined"
                >{{ item.totalCopySeconds === null
                  ? t('groupIndustry.chain.plannedCopyDuration.planned', { duration: formatDuration(item.node.plannedCopyDuration.seconds) })
                  : t('groupIndustry.chain.plannedCopyDuration.plannedTotal', { duration: formatDuration(item.totalCopySeconds), count: item.copyCount }) }}</span>
                <template v-else>
                  <span data-testid="chain-planned-copy-duration-unknown" class="block text-violet-300">{{ t('groupIndustry.chain.plannedCopyDuration.unknown') }}</span>
                  <span v-for="missing in item.node.plannedCopyDuration.missingData" :key="missing.reason" class="block text-xs text-violet-300 whitespace-normal">{{ t(`groupIndustry.chain.plannedCopyDuration.reason.${missing.reason}`) }}</span>
                </template>
              </template>
              <p
                v-if="item.node.jobs.length === 0 && JOB_NOT_SEEN_STATUSES.includes(item.node.status)"
                data-testid="chain-job-not-seen-hint"
                class="text-xs text-slate-500 whitespace-normal"
              >{{ t('groupIndustry.chain.jobNotSeenHint') }}</p>
            </div>
          </td>

          <td class="py-2 px-2 text-right font-mono text-slate-300">
            <IskAmount v-if="item.node.costState === 'known'" :value="item.node.realCost" short />
            <template v-else-if="item.node.costState === 'unknown'">
              <UnknownContributionValue data-testid="chain-cost-unknown" />
              <span class="block mt-1 text-xs font-sans text-violet-300 whitespace-normal ml-auto">{{ t('groupIndustry.chain.unknownCostCause') }}</span>
            </template>
            <span v-else class="text-slate-500">—</span>
          </td>

          <td class="py-2 px-2">
            <template v-for="job in item.node.jobs" :key="job.esiJobId">
              <ChainJobLocations v-if="job.locations" :locations="job.locations" />
            </template>
          </td>

          <td class="py-2 px-2 text-slate-300">
            <div class="min-w-0">
              <span v-for="structure in item.node.structures" :key="structure" class="block truncate" :title="structure">{{ structure }}</span>
              <template v-if="item.node.plannedStructure !== null">
                <span data-testid="chain-planned-structure" class="block text-xs text-slate-400">
                  <span class="text-cyan-400" aria-hidden="true">★</span>
                  {{ t('groupIndustry.chain.structure.planned') }}
                  <span v-if="item.node.plannedStructure.name !== null" class="block truncate text-slate-300" :title="item.node.plannedStructure.name">{{ item.node.plannedStructure.name }}</span>
                  <span v-else class="block text-violet-300">{{ t('groupIndustry.chain.structure.deleted') }}</span>
                </span>
                <span
                  v-if="item.node.plannedStructure.status === PLANNED_OUTSIDE_FAVORITE_SYSTEM"
                  data-testid="chain-structure-warning"
                  class="block mt-0.5 text-xs text-amber-400 whitespace-normal"
                >{{ t('groupIndustry.chain.structure.outsideFavoriteSystem') }}</span>
              </template>
              <template v-else-if="item.node.structures.length === 0 && plansStructure(item.node)">
                <UnknownContributionValue />
                <span class="block mt-1 text-xs text-violet-300 whitespace-normal">{{ t('groupIndustry.chain.structure.unknown') }}</span>
              </template>
            </div>
          </td>

          <td class="py-2 px-2">
            <LineReservation v-if="bomItemOf(item.node) !== undefined" :item="bomItemOf(item.node)!" @contribute="$emit('contribute', $event)" />
          </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>
