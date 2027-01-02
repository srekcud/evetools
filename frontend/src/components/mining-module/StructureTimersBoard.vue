<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { chunkTimeZone, formatChunkTime } from '@/composables/useCorporationMiningExtractions'
import { useStructureTimers, type StructureTimer, type StructureTimerKind } from '@/composables/useStructureTimers'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import StructureTimerFormModal from '@/components/mining-module/StructureTimerFormModal.vue'

const CLOCK_TICK_MS = 30_000
const SECONDS_PER_MINUTE = 60
const MINUTES_PER_HOUR = 60
const HOURS_PER_DAY = 24
const MILLISECONDS_PER_MINUTE = SECONDS_PER_MINUTE * 1000
const URGENT_MINUTES = 60
const SOON_MINUTES = 6 * MINUTES_PER_HOUR
const COLUMNS = ['kind', 'structure', 'system', 'exitAt', 'remaining', 'source', 'note', 'actions'] as const

const kindMarks: Record<StructureTimerKind, { glyph: string; badge: string }> = {
  armor: { glyph: '◆', badge: 'border-amber-500/40 text-amber-300' },
  hull: { glyph: '✖', badge: 'border-red-500/40 text-red-300' },
  other: { glyph: '●', badge: 'border-slate-600 text-slate-300' },
}

const props = defineProps<{
  corporationIds: number[]
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const { timers, hasError, load, create, remove } = useStructureTimers()

const timeZone = chunkTimeZone('eve')
const now = ref(Date.now())
const formVisible = ref(false)
const timerToRemove = ref<StructureTimer | null>(null)
const removing = ref(false)
const removeFailure = ref(false)
let clock: ReturnType<typeof setInterval> | null = null

function corporationLabel(corporationId: number): string {
  const character = authStore.user?.characters.find(candidate => candidate.corporationId === corporationId)
  return character?.corporationName ?? t('miningModule.structures.timers.corporation', { id: corporationId })
}

const corporationOptions = computed(() => props.corporationIds.map(id => ({ id, label: corporationLabel(id) })))

function minutesLeft(timer: StructureTimer): number {
  return Math.floor((new Date(timer.exitAt).getTime() - now.value) / MILLISECONDS_PER_MINUTE)
}

function remainingText(timer: StructureTimer): string {
  const minutes = minutesLeft(timer)
  if (minutes <= 0) return t('miningModule.structures.timers.remaining.exited')
  const totalHours = Math.floor(minutes / MINUTES_PER_HOUR)
  if (totalHours >= HOURS_PER_DAY) {
    return t('miningModule.structures.timers.remaining.daysHours', { days: Math.floor(totalHours / HOURS_PER_DAY), hours: totalHours % HOURS_PER_DAY })
  }
  if (totalHours >= 1) {
    return t('miningModule.structures.timers.remaining.hoursMinutes', { hours: totalHours, minutes: minutes % MINUTES_PER_HOUR })
  }
  return t('miningModule.structures.timers.remaining.minutes', { minutes })
}

function urgency(timer: StructureTimer): 'exited' | 'urgent' | 'soon' | 'later' {
  const minutes = minutesLeft(timer)
  if (minutes <= 0) return 'exited'
  if (minutes <= URGENT_MINUTES) return 'urgent'
  if (minutes <= SOON_MINUTES) return 'soon'
  return 'later'
}

const urgencyClasses: Record<ReturnType<typeof urgency>, string> = {
  exited: 'text-slate-500',
  urgent: 'text-red-300',
  soon: 'text-amber-300',
  later: 'text-slate-200',
}

function structureLabel(timer: StructureTimer): string | null {
  if (timer.structureName !== null) return timer.structureName
  if (timer.structureTypeName !== null) return timer.structureTypeName
  if (timer.structureId !== null) return t('miningModule.structures.timers.unnamedStructure', { id: timer.structureId })
  return null
}

async function confirmRemoval(): Promise<void> {
  const timer = timerToRemove.value
  if (timer === null) return
  removing.value = true
  removeFailure.value = false
  try {
    await remove(timer.id)
    timerToRemove.value = null
  } catch (cause) {
    console.error('Failed to remove the structure timer:', cause)
    removeFailure.value = true
  } finally {
    removing.value = false
  }
}

function askRemoval(timer: StructureTimer): void {
  removeFailure.value = false
  timerToRemove.value = timer
}

onMounted(() => {
  void load()
  clock = setInterval(() => {
    now.value = Date.now()
  }, CLOCK_TICK_MS)
})

onBeforeUnmount(() => {
  if (clock !== null) clearInterval(clock)
})
</script>

<template>
  <section class="space-y-3" data-structure-timers>
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h3 class="text-lg font-semibold text-white">{{ t('miningModule.structures.timers.title') }}</h3>
        <p class="text-sm text-slate-400">{{ t('miningModule.structures.timers.subtitle') }}</p>
      </div>
      <button v-if="corporationOptions.length > 0" type="button" data-add-timer class="rounded-md btn-primary px-4 py-2 text-sm" @click="formVisible = true">
        {{ t('miningModule.structures.timers.add') }}
      </button>
    </div>

    <ErrorBanner v-if="hasError" :message="t('miningModule.structures.timers.loadError')" />

    <p v-else-if="timers.length === 0" data-empty-timers class="text-sm text-slate-500">
      {{ t('miningModule.structures.timers.empty') }}
    </p>

    <div v-else class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900">
      <table class="w-full">
        <thead class="bg-slate-900/50">
          <tr>
            <th
              v-for="column in COLUMNS"
              :key="column"
              scope="col"
              class="whitespace-nowrap px-3 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-400"
            >
              {{ t(`miningModule.structures.timers.columns.${column}`) }}
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
          <tr v-for="timer in timers" :key="timer.id" :data-timer-id="timer.id" :data-urgency="urgency(timer)" class="text-sm text-slate-200">
            <td class="whitespace-nowrap px-3 py-2">
              <span class="inline-flex items-center gap-1 rounded-sm border px-2 py-0.5 text-xs font-medium uppercase tracking-wider" :class="kindMarks[timer.kind].badge">
                <span aria-hidden="true">{{ kindMarks[timer.kind].glyph }}</span>
                <span data-timer-kind>{{ t(`miningModule.structures.timers.kind.${timer.kind}`) }}</span>
              </span>
            </td>
            <td class="max-w-64 px-3 py-2">
              <span v-if="structureLabel(timer) !== null" data-timer-structure class="block truncate" :title="structureLabel(timer) ?? undefined">{{ structureLabel(timer) }}</span>
              <UnknownValue v-else />
              <span v-if="corporationOptions.length > 1" data-timer-corporation class="block truncate text-xs text-slate-500">{{ corporationLabel(timer.corporationId) }}</span>
            </td>
            <td class="whitespace-nowrap px-3 py-2">
              <span v-if="timer.solarSystemName !== null" data-timer-system>{{ timer.solarSystemName }}</span>
              <UnknownValue v-else />
            </td>
            <td class="whitespace-nowrap px-3 py-2 tabular-nums">
              <time data-timer-exit-at :datetime="timer.exitAt">{{ formatChunkTime(timer.exitAt, timeZone) }}</time>
            </td>
            <td class="whitespace-nowrap px-3 py-2 tabular-nums" :class="urgencyClasses[urgency(timer)]">
              <span data-timer-remaining>{{ remainingText(timer) }}</span>
            </td>
            <td class="whitespace-nowrap px-3 py-2 text-slate-400">
              <span data-timer-source>{{ t(`miningModule.structures.timers.source.${timer.source}`) }}</span>
            </td>
            <td class="max-w-48 px-3 py-2">
              <span v-if="timer.note !== null" data-timer-note class="block truncate" :title="timer.note">{{ timer.note }}</span>
            </td>
            <td class="whitespace-nowrap px-3 py-2">
              <button type="button" data-remove-timer class="rounded-md border border-slate-700 px-2 py-1 text-xs text-slate-300 hover:bg-slate-800" :aria-label="t('miningModule.structures.timers.delete')" @click="askRemoval(timer)">
                <span aria-hidden="true">✕</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <StructureTimerFormModal :show="formVisible" :corporations="corporationOptions" :submit="create" @close="formVisible = false" />

    <ConfirmModal
      :show="timerToRemove !== null"
      :title="t('miningModule.structures.timers.deleteTitle')"
      :message="removeFailure ? t('miningModule.structures.timers.deleteError') : t('miningModule.structures.timers.deleteMessage')"
      :confirm-label="t('common.actions.delete')"
      :is-loading="removing"
      @confirm="confirmRemoval"
      @cancel="timerToRemove = null"
    />
  </section>
</template>
