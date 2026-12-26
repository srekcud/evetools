<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupMember, UnclaimedStockAllocationMode, UnclaimedStockLine } from '@/stores/group-industry/types'

const props = defineProps<{
  lines: UnclaimedStockLine[]
}>()

const { t } = useI18n()
const projectStore = useGroupProjectStore()
const distributionStore = useGroupDistributionStore()

const allocationMode = ref<UnclaimedStockAllocationMode | null>(null)
const participantId = ref('')
const participants = ref<GroupMember[]>([])
const isSubmitting = ref(false)
const failureMessage = ref<string | null>(null)

const projectId = computed(() => projectStore.currentProject?.id ?? null)
const isOwner = computed(() => projectStore.currentProject?.myRole === 'owner')
const isAssignment = computed(() => allocationMode.value === 'assign')
const isFormValid = computed(() => allocationMode.value !== null && (!isAssignment.value || participantId.value !== ''))

const skippedLineIds = computed(() => new Set(
  props.lines
    .filter(line => projectStore.bomItems.find(item => item.id === line.bomLineId)?.launchPrice == null)
    .map(line => line.bomLineId),
))

async function open(mode: UnclaimedStockAllocationMode): Promise<void> {
  allocationMode.value = mode
  failureMessage.value = null
  participantId.value = ''
  if (mode !== 'assign' || projectId.value === null) return
  try {
    const members = await projectStore.fetchMembers(projectId.value)
    participants.value = members.filter(member => member.status === 'accepted')
  } catch (e) {
    failureMessage.value = e instanceof Error ? e.message : ''
  }
}

async function submit(): Promise<void> {
  if (!isFormValid.value || isSubmitting.value || projectId.value === null || allocationMode.value === null) return
  isSubmitting.value = true
  failureMessage.value = null
  try {
    await projectStore.allocateAllUnclaimedStock(projectId.value, isAssignment.value
      ? { mode: 'assign', participantId: participantId.value }
      : { mode: 'donate' })
    await distributionStore.fetchDistribution(projectId.value)
    allocationMode.value = null
  } catch (e) {
    failureMessage.value = e instanceof Error ? e.message : ''
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <div data-testid="unclaimed-stock-notice" class="space-y-1">
    <p>{{ t('groupIndustry.distribution.unclaimedStockNotice') }}</p>
    <p class="text-xs">{{ t('groupIndustry.distribution.unclaimedStockLines') }}</p>
    <ul class="text-xs font-mono list-disc list-inside">
      <li v-for="line in lines" :key="line.bomLineId">
        {{ line.typeName }} × {{ line.quantity }}
        <span
          v-if="skippedLineIds.has(line.bomLineId)"
          data-testid="unclaimed-stock-line-skipped"
          class="text-amber-200/80"
        >— {{ t('groupIndustry.distribution.allocateAll.skipped') }}</span>
      </li>
    </ul>
    <div v-if="isOwner" class="flex flex-wrap items-center gap-2 pt-1">
      <button
        type="button"
        data-testid="unclaimed-stock-assign-all"
        class="rounded border border-violet-400/40 px-2 py-0.5 text-xs text-violet-200 transition-colors hover:bg-violet-500/20"
        @click="open('assign')"
      >{{ t('groupIndustry.distribution.allocateAll.assignAll') }}</button>
      <button
        type="button"
        data-testid="unclaimed-stock-donate-all"
        class="rounded border border-violet-400/40 px-2 py-0.5 text-xs text-violet-200 transition-colors hover:bg-violet-500/20"
        @click="open('donate')"
      >{{ t('groupIndustry.distribution.allocateAll.donateAll') }}</button>
    </div>
    <div v-if="isOwner && allocationMode !== null" class="space-y-2 pt-1">
      <p class="text-xs text-violet-300/80">{{ t(isAssignment ? 'groupIndustry.distribution.allocateAll.assignHint' : 'groupIndustry.distribution.allocateAll.donateHint') }}</p>
      <select
        v-if="isAssignment"
        v-model="participantId"
        data-testid="allocate-all-participant"
        :aria-label="t('groupIndustry.distribution.allocateAll.participant')"
        class="rounded-lg border border-slate-700 bg-slate-800 px-2 py-1 text-xs text-slate-200 focus:border-cyan-500 focus:outline-none"
      >
        <option value="" disabled>{{ t('groupIndustry.distribution.allocateAll.participantPlaceholder') }}</option>
        <option v-for="participant in participants" :key="participant.id" :value="participant.id">{{ participant.characterName }}</option>
      </select>
      <button
        type="button"
        data-testid="allocate-all-submit"
        :disabled="!isFormValid || isSubmitting"
        class="btn-primary px-3 py-1 text-xs transition-colors disabled:cursor-not-allowed disabled:opacity-50"
        @click="submit"
      >{{ t('groupIndustry.distribution.allocateAll.submit') }}</button>
    </div>
    <p v-if="failureMessage !== null" data-testid="allocate-all-error" class="text-xs text-amber-400">{{ t('groupIndustry.distribution.allocateAll.failed', { message: failureMessage }) }}</p>
  </div>
</template>
