<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { AdminStats, AdminQueues } from '@/stores/admin'
import SummaryBand from '@/components/common/SummaryBand.vue'
import type { SummaryBandCell } from '@/components/common/summaryBand'

export type AdminKpiScope = 'operations' | 'users' | 'statistics'

interface KpiBand {
  key: string
  label: string
  cells: SummaryBandCell[]
}

const props = defineProps<{
  stats: AdminStats | null
  queues: AdminQueues | null
  scope: AdminKpiScope
}>()

const { t } = useI18n()

function cell(key: string, label: string, value: number | null | undefined, note?: string): SummaryBandCell {
  return {
    key,
    label,
    value: value ?? null,
    unit: 'count',
    unknownReason: t('admin.kpi.unknownReason'),
    note,
  }
}

const operationsBands = computed<KpiBand[]>(() => {
  const characters = props.stats?.characters
  const syncScopeNote = characters?.total === undefined
    ? undefined
    : `/ ${characters.total.toLocaleString('fr-FR')} ${t('admin.kpi.characters').toLowerCase()}`
  return [{
    key: 'operations',
    label: t('admin.kpi.band.operations'),
    cells: [
      cell('invalid-auth', t('admin.kpi.invalidAuth'), props.stats?.users?.invalid),
      cell('expiring-24h', t('admin.kpi.expiring24h'), props.stats?.tokens?.expiring24h),
      cell('expired', t('admin.kpi.expired'), props.stats?.tokens?.expired),
      cell('sync-scope', t('admin.kpi.syncScope'), characters?.activeSyncScope, syncScopeNote),
      cell('queue', t('admin.kpi.queue'), props.queues?.queues?.async),
      cell('failed', t('admin.kpi.failed'), props.queues?.queues?.failed),
    ],
  }]
})

const usersBands = computed<KpiBand[]>(() => [
  {
    key: 'accounts',
    label: t('admin.kpi.band.accounts'),
    cells: [
      cell('users', t('admin.users'), props.stats?.users?.total),
      cell('valid-auth', t('admin.kpi.validAuth'), props.stats?.users?.valid),
      cell('active-7d', t('admin.kpi.active7d'), props.stats?.users?.activeLastWeek),
      cell('active-30d', t('admin.kpi.active30d'), props.stats?.users?.activeLastMonth),
    ],
  },
  {
    key: 'characters-tokens',
    label: t('admin.kpi.band.charactersTokens'),
    cells: [
      cell('characters', t('admin.kpi.characters'), props.stats?.characters?.total),
      cell('tokens', t('admin.kpi.tokens'), props.stats?.tokens?.total),
      cell('tokens-healthy', t('admin.kpi.tokensHealthy'), props.stats?.tokens?.healthy),
    ],
  },
])

const statisticsBands = computed<KpiBand[]>(() => [
  {
    key: 'platform',
    label: t('admin.kpi.band.platform'),
    cells: [
      cell('assets', t('admin.kpi.assets'), props.stats?.assets?.totalItems),
      cell('active-projects', t('admin.kpi.activeProjects'), props.stats?.industry?.activeProjects),
      cell('esi-jobs', t('admin.kpi.esiJobs'), props.stats?.industryJobs?.activeJobs),
      cell('structures', t('admin.kpi.structures'), props.stats?.syncs?.structuresCached),
    ],
  },
  {
    key: 'notifications',
    label: t('admin.kpi.band.notifications'),
    cells: [
      cell('notifications', t('admin.kpi.notifications'), props.stats?.notifications?.total),
      cell('unread', t('admin.kpi.unread'), props.stats?.notifications?.unread),
      cell('push-subs', t('admin.kpi.pushSubs'), props.stats?.notifications?.pushSubscriptions),
    ],
  },
  {
    key: 'market',
    label: t('admin.kpi.band.market'),
    cells: [
      cell('history-types', t('admin.kpi.historyTypes'), props.stats?.market?.historyTypes),
      cell('alerts-active', t('admin.kpi.alertsActive'), props.stats?.market?.alertsActive),
      cell('alerts-triggered', t('admin.kpi.alertsTriggered'), props.stats?.market?.alertsTriggered),
      cell('favorites', t('admin.kpi.favorites'), props.stats?.market?.favorites),
    ],
  },
])

const bands = computed<KpiBand[]>(() => {
  if (props.scope === 'operations') return operationsBands.value
  if (props.scope === 'users') return usersBands.value
  return statisticsBands.value
})
</script>

<template>
  <SummaryBand v-for="band in bands" :key="band.key" :label="band.label" :cells="band.cells" />
</template>
