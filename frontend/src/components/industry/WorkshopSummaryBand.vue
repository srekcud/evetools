<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import SummaryBand from '@/components/common/SummaryBand.vue'
import type { SummaryBandCell } from '@/components/common/summaryBand'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useSlotsStore } from '@/stores/industry/slots'
import { useIndustryWorkshopProjectsStore } from '@/stores/industry/workshopProjects'
import { workshopKpis } from '@/utils/workshopKpis'

const UNKNOWN_FREE_SLOTS_MARK = '?'
const SLOTS_LOCATION: RouteLocationRaw = { path: '/industry/production', query: { tab: 'slots' } }
const PROJECTS_LOCATION: RouteLocationRaw = { name: 'industry-projects' }

const { t } = useI18n()
const slotsStore = useSlotsStore()
const groupProjectStore = useGroupProjectStore()
const workshopProjectsStore = useIndustryWorkshopProjectsStore()

const runningJobsCount = computed<number | null>(() =>
  slotsStore.data === null
    ? null
    : slotsStore.data.characters.flatMap(character => character.jobs).filter(job => job.timeLeftSeconds > 0).length,
)

const manufacturingSlots = computed(() => slotsStore.data?.globalKpis.manufacturing ?? null)

const freeSlotsNote = computed(() => {
  const slots = manufacturingSlots.value
  if (slots === null || slotsStore.data === null) return undefined
  const perCharacter = slotsStore.data.characters.map(character => {
    const max = character.slots.manufacturing.max
    const free = max === null ? UNKNOWN_FREE_SLOTS_MARK : String(max - character.slots.manufacturing.used)
    return `${character.characterName} ${free}`
  })
  return [t('industry.workshop.kpis.slots.of', { max: slots.max }), ...perCharacter].join(' · ')
})

const activeProjectIds = computed(() =>
  new Set(groupProjectStore.myProjects.filter(project => project.status !== 'completed').map(project => project.id)),
)

const kpis = computed(() => workshopKpis(workshopProjectsStore.rows, activeProjectIds.value))

function projectFigure(figure: { amount: number | null; unknownCount: number }): Pick<SummaryBandCell, 'value' | 'missingCount'> {
  if (!workshopProjectsStore.isLoaded) return { value: null }
  return { value: figure.amount, missingCount: figure.unknownCount }
}

const cells = computed<SummaryBandCell[]>(() => [
  {
    key: 'jobs',
    label: t('industry.workshop.kpis.jobs.label'),
    value: runningJobsCount.value,
    unit: 'count',
    note: runningJobsCount.value === null ? undefined : t(runningJobsCount.value > 0 ? 'industry.workshop.kpis.jobs.allCharacters' : 'industry.workshop.kpis.jobs.none'),
    to: SLOTS_LOCATION,
  },
  {
    key: 'slots',
    label: t('industry.workshop.kpis.slots.label'),
    value: manufacturingSlots.value === null ? null : manufacturingSlots.value.max - manufacturingSlots.value.used,
    unit: 'count',
    note: freeSlotsNote.value,
    missingCount: slotsStore.data?.unknownSkillsCharacterCount,
    to: SLOTS_LOCATION,
  },
  {
    key: 'capital',
    label: t('industry.workshop.kpis.capital.label'),
    note: t('industry.workshop.kpis.capital.meta'),
    to: PROJECTS_LOCATION,
    ...projectFigure(kpis.value.capital),
  },
  {
    key: 'profit',
    label: t('industry.workshop.kpis.profit.label'),
    note: t('industry.workshop.kpis.profit.meta'),
    tone: 'signed',
    to: PROJECTS_LOCATION,
    ...projectFigure(kpis.value.profit),
  },
])
</script>

<template>
  <SummaryBand :cells="cells" :label="t('industry.workshop.kpis.bandLabel')" />
</template>
