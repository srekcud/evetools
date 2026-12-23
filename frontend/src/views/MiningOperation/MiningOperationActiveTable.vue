<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import MiningStatusBadge from '@/components/mining-operation/MiningStatusBadge.vue'
import type { MiningOperation } from '@/stores/miningOperation'
import { formatEveDateTime } from './miningOperationTime'
import { moonAnchorTarget, operationDetailTarget, operationJoinTarget } from './miningOperationTargets'

defineProps<{
  operations: MiningOperation[]
  mode: 'mine' | 'available'
}>()

const { t } = useI18n()
</script>

<template>
  <div class="eve-card overflow-x-auto p-2">
    <table class="w-full text-left text-sm">
      <thead>
        <tr class="border-b border-slate-800 font-mono text-xs uppercase tracking-wider text-slate-400">
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.archive.columns.operation') }}</th>
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.list.columns.start') }}</th>
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.archive.columns.system') }}</th>
          <th class="px-3 py-2 text-right font-medium">{{ t('miningOperation.archive.columns.participants') }}</th>
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.list.columns.visibility') }}</th>
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.archive.columns.status') }}</th>
          <th class="px-3 py-2 font-medium">{{ t('miningOperation.list.columns.action') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="operation in operations" :key="operation.id" class="border-b border-slate-800/60" data-testid="operation-row">
          <td class="max-w-56 px-3 py-2.5" data-column="operation">
            <component
              :is="mode === 'mine' ? RouterLink : 'span'"
              v-bind="mode === 'mine' ? { to: operationDetailTarget(operation) } : {}"
              class="block text-slate-100"
              :class="mode === 'mine' ? 'hover:text-cyan-200' : ''"
            >
              <span class="block truncate font-display font-semibold" :title="operation.label">
                <span v-if="operation.recurrenceId !== null" class="mr-1 text-violet-300" role="img" :aria-label="t('miningOperation.recurrence.icon')">↻</span>{{ operation.label }}
              </span>
            </component>
            <router-link
              v-if="operation.chunk !== null"
              :to="moonAnchorTarget(operation.chunk.id)"
              data-linked-chunk
              :title="operation.chunk.moonName ?? String(operation.chunk.moonId)"
              class="block truncate text-xs text-cyan-300 hover:text-cyan-200"
            >{{ t('miningOperation.list.linkedChunk') }}</router-link>
          </td>
          <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-cyan-200" data-column="start">{{ formatEveDateTime(operation.plannedStartAt) }} EVE</td>
          <td class="max-w-40 px-3 py-2.5 text-slate-300 [overflow-wrap:anywhere]" :title="operation.solarSystemName ?? ''" data-column="system">{{ operation.solarSystemName ?? t('miningOperation.start.systemNone') }}</td>
          <td class="px-3 py-2.5 text-right font-mono text-slate-300" data-column="participants">{{ operation.participantsCount }}</td>
          <td class="px-3 py-2.5" data-column="visibility">
            <span class="rounded-sm border border-slate-600 bg-slate-800 px-2 py-0.5 font-mono text-xs text-slate-300">{{ t(`miningOperation.visibility.${operation.visibility}`) }}</span>
          </td>
          <td class="px-3 py-2.5" data-column="status"><MiningStatusBadge :status="operation.status" /></td>
          <td class="px-3 py-2.5" data-column="action">
            <router-link
              v-if="mode === 'mine'"
              :to="operationDetailTarget(operation)"
              class="rounded-md border border-slate-600 px-4 py-1.5 text-sm text-slate-100 hover:bg-slate-800"
            >{{ t('miningOperation.list.open') }}</router-link>
            <router-link
              v-else-if="operation.joinCode !== null"
              :to="operationJoinTarget(operation.joinCode)"
              class="btn-primary px-4 py-1.5 text-sm"
            >{{ t('miningOperation.list.join') }}</router-link>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
