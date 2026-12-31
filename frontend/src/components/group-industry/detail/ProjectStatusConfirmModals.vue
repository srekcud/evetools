<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import ClosingChecksList from '@/components/group-industry/ClosingChecksList.vue'
import { useFormatters } from '@/composables/useFormatters'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupSettlementStore } from '@/stores/group-industry/settlement'
import type { GroupProject } from '@/stores/group-industry/types'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { unfinishedLinesOf } from '@/views/GroupIndustry/sellingConfirmation'

const props = defineProps<{
  project: GroupProject | null
  isAdvancing: boolean
  statusError: string | null
}>()

const emit = defineEmits<{
  confirm: []
  'open-tab': [tab: ProjectDetailTab]
}>()

const showComplete = defineModel<boolean>('complete', { required: true })
const showSelling = defineModel<boolean>('selling', { required: true })
const showStart = defineModel<boolean>('start', { required: true })

const { t } = useI18n()
const { formatNumber } = useFormatters()
const projectStore = useGroupProjectStore()
const settlementStore = useGroupSettlementStore()

const unfinishedLines = computed(() => unfinishedLinesOf(projectStore.bomItems))
const startLocks = computed(() => {
  const lockedProject = props.project
  if (!lockedProject) return null
  const blacklistedGroups = lockedProject.blacklistGroupIds.length
  const blacklistedItems = lockedProject.blacklistTypeIds.length
  return {
    blacklist: blacklistedGroups + blacklistedItems > 0
      ? t('groupIndustry.detail.startConfirm.blacklist', { groups: blacklistedGroups, items: blacklistedItems })
      : t('groupIndustry.detail.startConfirm.blacklistNone'),
    invention: lockedProject.excludesInvention
      ? t('groupIndustry.detail.startConfirm.inventionExcluded')
      : t('groupIndustry.detail.startConfirm.inventionIncluded'),
  }
})

function startActionLabel(): string {
  return t('groupIndustry.detail.statusActions.in_progress')
}
</script>

<template>
  <ConfirmModal
    :show="showComplete"
    :title="t('groupIndustry.detail.completeConfirm.title')"
    :message="t('groupIndustry.detail.completeConfirm.message')"
    :confirm-label="t('groupIndustry.detail.completeConfirm.confirm')"
    confirm-color="emerald"
    icon="check"
    size="md"
    :is-loading="isAdvancing"
    @confirm="emit('confirm')"
    @cancel="showComplete = false"
  >
    <template v-if="settlementStore.settlement">
      <h3 class="mt-4 mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.completeConfirm.checksTitle') }}</h3>
      <ClosingChecksList :checks="settlementStore.settlement.checks" :personal-use="project?.personalUse" @open-tab="emit('open-tab', $event)" />
    </template>
    <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
  </ConfirmModal>

  <ConfirmModal
    :show="showSelling"
    :title="t('groupIndustry.detail.sellingConfirm.title')"
    :message="t('groupIndustry.detail.sellingConfirm.message')"
    :confirm-label="t('groupIndustry.detail.sellingConfirm.confirm')"
    confirm-color="emerald"
    icon="check"
    size="md"
    test-id="selling-confirm"
    confirm-test-id="selling-confirm-button"
    cancel-test-id="selling-confirm-cancel"
    :is-loading="isAdvancing"
    @confirm="emit('confirm')"
    @cancel="showSelling = false"
  >
    <section v-if="unfinishedLines.uncoveredMaterials.length > 0" class="mt-4" data-testid="selling-confirm-uncovered">
      <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.sellingConfirm.uncoveredTitle') }}</h3>
      <ul class="max-h-40 space-y-1 overflow-y-auto rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
        <li v-for="line in unfinishedLines.uncoveredMaterials" :key="line.id" class="flex justify-between gap-3 font-mono text-xs">
          <span class="min-w-0 truncate" :title="line.typeName">{{ line.typeName }}</span>
          <span>× {{ formatNumber(line.remainingQuantity, 0) }}</span>
        </li>
      </ul>
    </section>
    <section v-if="unfinishedLines.undeliveredJobs.length > 0" class="mt-4" data-testid="selling-confirm-undelivered">
      <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.sellingConfirm.undeliveredTitle') }}</h3>
      <ul class="max-h-40 space-y-1 overflow-y-auto rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
        <li v-for="line in unfinishedLines.undeliveredJobs" :key="line.id" class="flex justify-between gap-3 font-mono text-xs">
          <span class="min-w-0 truncate" :title="line.typeName">{{ line.typeName }}</span>
          <span class="shrink-0">
            <template v-if="line.runs !== null">{{ t('groupIndustry.detail.sellingConfirm.runsDelivered', { delivered: formatNumber(line.deliveredRuns, 0), runs: formatNumber(line.runs, 0) }) }} · </template>× {{ formatNumber(line.remainingQuantity, 0) }}
          </span>
        </li>
      </ul>
    </section>
    <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
  </ConfirmModal>

  <ConfirmModal
    :show="showStart"
    :title="startActionLabel()"
    :message="t('groupIndustry.detail.startConfirm.message')"
    :confirm-label="startActionLabel()"
    confirm-color="cyan"
    icon="check"
    size="md"
    test-id="start-confirm"
    confirm-test-id="start-confirm-button"
    cancel-test-id="start-confirm-cancel"
    :is-loading="isAdvancing"
    @confirm="emit('confirm')"
    @cancel="showStart = false"
  >
    <section v-if="startLocks" class="mt-4" data-testid="start-confirm-locks">
      <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.startConfirm.locksTitle') }}</h3>
      <ul class="space-y-1 rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
        <li class="text-xs">{{ startLocks.blacklist }}</li>
        <li class="text-xs">{{ startLocks.invention }}</li>
      </ul>
    </section>
    <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
  </ConfirmModal>
</template>
