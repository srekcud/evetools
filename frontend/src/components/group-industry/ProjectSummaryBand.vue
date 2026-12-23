<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SummaryBand from '@/components/common/SummaryBand.vue'
import type { SummaryBandCell } from '@/components/common/summaryBand'
import type { GroupProject } from '@/stores/group-industry/types'

interface PartialSum {
  value: number | null
  missingCount: number
}

const { t } = useI18n()

const props = defineProps<{
  projects: GroupProject[]
}>()

function sumKnown(values: (number | null)[]): PartialSum {
  const known = values.filter((value): value is number => value !== null)
  const missingCount = values.length - known.length
  if (known.length === 0 && missingCount > 0) return { value: null, missingCount }
  return { value: known.reduce((sum, value) => sum + value, 0), missingCount }
}

const contributions = computed(() => sumKnown(props.projects.map(project => project.approvedContributionValue)))

const pipeline = computed(() =>
  sumKnown(props.projects.filter(project => project.status !== 'completed').map(project => project.totalBomValue)),
)

const pendingApprovals = computed(() =>
  props.projects.reduce((sum, project) => (project.pendingContributionCount == null ? sum : sum + project.pendingContributionCount), 0),
)

function countOf(status: GroupProject['status']): number {
  return props.projects.filter(project => project.status === status).length
}

function iskCell(key: string, label: string, note: string, sum: PartialSum): SummaryBandCell {
  return {
    key,
    label,
    note,
    value: sum.value,
    missingCount: sum.missingCount,
    unknownReason: sum.value === null ? t('groupIndustry.kpis.noKnownValue', { count: sum.missingCount }) : undefined,
  }
}

const cells = computed<SummaryBandCell[]>(() => [
  { key: 'active', label: t('groupIndustry.kpis.activeProjects'), value: countOf('in_progress'), unit: 'count', note: t('groupIndustry.kpis.activeDesc') },
  { key: 'selling', label: t('groupIndustry.kpis.sellingProjects'), value: countOf('selling'), unit: 'count', note: t('groupIndustry.kpis.sellingDesc') },
  iskCell('contributions', t('groupIndustry.kpis.totalContributions'), t('groupIndustry.kpis.contributionsDesc'), contributions.value),
  { key: 'approvals', label: t('groupIndustry.kpis.pendingApprovals'), value: pendingApprovals.value, unit: 'count', note: t('groupIndustry.kpis.approvalsDesc') },
  iskCell('pipeline', t('groupIndustry.kpis.pipelineValue'), t('groupIndustry.kpis.pipelineDesc'), pipeline.value),
])
</script>

<template>
  <SummaryBand :cells="cells" :label="t('groupIndustry.kpis.bandLabel')" />
</template>
