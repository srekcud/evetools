<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { SETTLED_ROW_STATES, useStartupRefreshStore, type StartupRefreshRow, type StartupRefreshRowState } from '@/stores/startupRefresh'
import type { ProjectPreloadRow, ProjectPreloadRowState } from '@/stores/group-industry/projectPreload'

interface RowAppearance {
  icon: string
  iconClass: string
  nameClass: string
  statusClass: string
}

const SHOWS_LAST_READ: readonly StartupRefreshRowState[] = ['failed', 'timedOut', 'upToDate', 'unavailable']

const WAITING_APPEARANCE: RowAppearance = { icon: '·', iconClass: 'text-slate-500', nameClass: 'text-slate-500', statusClass: 'text-slate-500' }
const RUNNING_APPEARANCE: RowAppearance = { icon: '◌', iconClass: 'text-cyan-400 animate-pulse', nameClass: 'text-slate-300', statusClass: 'text-cyan-400' }
const DONE_APPEARANCE: RowAppearance = { icon: '✓', iconClass: 'text-emerald-400', nameClass: 'text-slate-300', statusClass: 'text-slate-500' }
const WARNING_APPEARANCE: RowAppearance = { icon: '!', iconClass: 'text-amber-400', nameClass: 'text-slate-300', statusClass: 'text-amber-400' }

const APPEARANCE_BY_STATE: Record<StartupRefreshRowState, RowAppearance> = {
  waiting: WAITING_APPEARANCE,
  running: RUNNING_APPEARANCE,
  completed: DONE_APPEARANCE,
  upToDate: DONE_APPEARANCE,
  failed: WARNING_APPEARANCE,
  unavailable: WARNING_APPEARANCE,
  timedOut: WARNING_APPEARANCE,
}

const APPEARANCE_BY_PROJECT_STATE: Record<ProjectPreloadRowState, RowAppearance> = {
  waiting: WAITING_APPEARANCE,
  running: RUNNING_APPEARANCE,
  loaded: DONE_APPEARANCE,
  failed: WARNING_APPEARANCE,
  timedOut: WARNING_APPEARANCE,
}

const { t, te } = useI18n()
const { formatDateTime } = useFormatters()
const store = useStartupRefreshStore()

const settledCount = computed(() => store.rows.filter(row => SETTLED_ROW_STATES.includes(row.state)).length)
const progressPercent = computed(() => (store.rows.length === 0 ? 0 : Math.round((settledCount.value / store.rows.length) * 100)))

function labelOf(row: StartupRefreshRow): string {
  const key = `startupRefresh.syncType.${row.syncType}`
  return te(key) ? t(key) : row.syncType
}

function statusOf(row: StartupRefreshRow): string {
  const state = t(`startupRefresh.state.${row.state}`)
  const parts = [row.state === 'running' && row.progress !== null ? `${state} ${t('startupRefresh.percent', { percent: Math.round(row.progress) })}` : state]
  if (SHOWS_LAST_READ.includes(row.state)) {
    parts.push(row.lastReadAt === null ? t('startupRefresh.neverRead') : t('startupRefresh.lastRead', { date: formatDateTime(row.lastReadAt) }))
  }
  return parts.join(' · ')
}

function projectStatusOf(row: ProjectPreloadRow): string {
  return row.state === 'loaded' ? t('startupRefresh.projects.loaded') : t(`startupRefresh.state.${row.state}`)
}
</script>

<template>
  <div
    v-if="store.phase === 'running'"
    data-testid="startup-refresh-screen"
    role="dialog"
    aria-modal="true"
    aria-labelledby="startup-refresh-title"
    class="fixed inset-0 z-60 flex items-center justify-center bg-slate-950/85 p-4 backdrop-blur-sm"
  >
    <div class="relative w-full max-w-xl border border-cyan-700 bg-[#060c19] shadow-2xl shadow-black/80">
      <span class="pointer-events-none absolute -left-0.5 -top-0.5 h-3.5 w-3.5 border-l-2 border-t-2 border-cyan-400" aria-hidden="true" />
      <span class="pointer-events-none absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 border-b-2 border-r-2 border-cyan-400" aria-hidden="true" />
      <h2 id="startup-refresh-title" class="px-5 pb-3 pt-4 font-display text-lg font-bold uppercase tracking-[0.14em] text-cyan-400">
        {{ t('startupRefresh.title') }}
      </h2>
      <div class="mx-5 mb-3 h-1.5 bg-slate-800" role="progressbar" :aria-valuenow="progressPercent" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full bg-linear-to-r from-cyan-600 to-cyan-400 transition-all duration-300" :style="{ width: `${progressPercent}%` }" />
      </div>
      <ul class="border-t border-slate-800">
        <li
          v-for="row in store.rows"
          :key="row.syncType"
          :data-testid="`startup-refresh-row-${row.syncType}`"
          class="flex items-center gap-3 border-b border-slate-900 px-5 py-2 text-sm"
        >
          <span class="w-4 shrink-0 text-center font-bold" :class="APPEARANCE_BY_STATE[row.state].iconClass" aria-hidden="true">{{ APPEARANCE_BY_STATE[row.state].icon }}</span>
          <span class="min-w-0 flex-1 truncate" :class="APPEARANCE_BY_STATE[row.state].nameClass" :title="labelOf(row)">{{ labelOf(row) }}</span>
          <span class="max-w-[55%] shrink-0 truncate font-mono text-xs" :class="APPEARANCE_BY_STATE[row.state].statusClass" :title="statusOf(row)">{{ statusOf(row) }}</span>
        </li>
      </ul>
      <section v-if="store.projectsShown" data-testid="startup-refresh-projects" class="border-t border-slate-800">
        <h3 data-testid="startup-refresh-projects-title" class="px-5 pb-1 pt-3 font-display text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ t('startupRefresh.projects.title') }}</h3>
        <ul class="max-h-48 overflow-y-auto">
          <li
            v-if="store.projectListFailed"
            data-testid="startup-refresh-projects-list-failed"
            class="flex items-center gap-3 border-b border-slate-900 px-5 py-2 text-sm"
          >
            <span class="w-4 shrink-0 text-center font-bold" :class="WARNING_APPEARANCE.iconClass" aria-hidden="true">{{ WARNING_APPEARANCE.icon }}</span>
            <span class="min-w-0 flex-1 truncate" :class="WARNING_APPEARANCE.nameClass">{{ t('startupRefresh.projects.title') }}</span>
            <span class="shrink-0 font-mono text-xs" :class="WARNING_APPEARANCE.statusClass">{{ t('startupRefresh.state.failed') }}</span>
          </li>
          <li
            v-else-if="store.projectRows.length === 0"
            data-testid="startup-refresh-projects-empty"
            class="px-5 py-2 text-sm text-slate-500"
          >
            {{ t('startupRefresh.projects.empty') }}
          </li>
          <li
            v-for="row in store.projectRows"
            :key="row.projectId"
            :data-testid="`startup-refresh-project-${row.projectId}`"
            class="flex items-center gap-3 border-b border-slate-900 px-5 py-2 text-sm"
          >
            <span class="w-4 shrink-0 text-center font-bold" :class="APPEARANCE_BY_PROJECT_STATE[row.state].iconClass" aria-hidden="true">{{ APPEARANCE_BY_PROJECT_STATE[row.state].icon }}</span>
            <span class="min-w-0 flex-1 truncate" :class="APPEARANCE_BY_PROJECT_STATE[row.state].nameClass" :title="row.name">{{ row.name }}</span>
            <span class="shrink-0 font-mono text-xs" :class="APPEARANCE_BY_PROJECT_STATE[row.state].statusClass">{{ projectStatusOf(row) }}</span>
          </li>
        </ul>
      </section>
      <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-xs text-slate-500">
        <span>{{ t('startupRefresh.progress', { done: settledCount, total: store.rows.length }) }}</span>
        <button
          type="button"
          data-testid="startup-refresh-skip"
          class="text-slate-400 underline decoration-slate-600 underline-offset-2 hover:text-cyan-400"
          @click="store.skip()"
        >
          {{ t('startupRefresh.skip') }}
        </button>
      </div>
    </div>
  </div>
</template>
