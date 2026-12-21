<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { apiRequest } from '@/services/api'
import { useFormatters } from '@/composables/useFormatters'
import type { StartupRefreshPolicy } from '@/stores/startupRefresh'
import { isProjectPreloadEnabled, setProjectPreloadEnabled } from '@/utils/startupPreloadPreference'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'

interface StartupRefreshSettingsPayload {
  startupRefreshPolicy: StartupRefreshPolicy
  startupRefreshLastRunAt: string | null
}

interface PolicyChoice {
  policy: StartupRefreshPolicy
  label: string
  hint: string
}

const POLICY_CHOICES: readonly PolicyChoice[] = [
  { policy: 'always', label: 'startupRefresh.settings.always', hint: 'startupRefresh.settings.alwaysHint' },
  { policy: 'daily', label: 'startupRefresh.settings.daily', hint: 'startupRefresh.settings.dailyHint' },
  { policy: 'never', label: 'startupRefresh.settings.never', hint: 'startupRefresh.settings.neverHint' },
]

const SETTINGS_ENDPOINT = '/me/settings'

const { t } = useI18n()
const { formatDateTime } = useFormatters()

const policy = ref<StartupRefreshPolicy | null>(null)
const lastRunAt = ref<string | null>(null)
const isLoading = ref(true)
const loadFailed = ref(false)
const saveFailed = ref(false)
const preloadProjects = ref(isProjectPreloadEnabled())

const preloadDisabled = computed(() => policy.value === 'never')

const lastRunLabel = computed(() => (lastRunAt.value === null ? null : t('startupRefresh.settings.lastRun', { date: formatDateTime(lastRunAt.value) })))

async function loadSettings(): Promise<void> {
  try {
    const settings = await apiRequest<StartupRefreshSettingsPayload>(SETTINGS_ENDPOINT)
    policy.value = settings.startupRefreshPolicy
    lastRunAt.value = settings.startupRefreshLastRunAt
  } catch {
    loadFailed.value = true
  } finally {
    isLoading.value = false
  }
}

async function choosePolicy(chosen: StartupRefreshPolicy): Promise<void> {
  const previous = policy.value
  policy.value = chosen
  saveFailed.value = false
  try {
    await apiRequest(SETTINGS_ENDPOINT, {
      method: 'PATCH',
      body: JSON.stringify({ startupRefreshPolicy: chosen }),
    })
  } catch {
    policy.value = previous
    saveFailed.value = true
  }
}

function changePreloadProjects(enabled: boolean): void {
  preloadProjects.value = enabled
  setProjectPreloadEnabled(enabled)
}

onMounted(loadSettings)
</script>

<template>
  <section data-testid="startup-refresh-settings" class="border border-slate-700 bg-slate-900/60 p-4">
    <h3 class="font-display text-base font-bold uppercase tracking-wider text-slate-100">{{ t('startupRefresh.settings.title') }}</h3>
    <p class="mb-3 mt-1 text-xs text-slate-400">{{ t('startupRefresh.settings.description') }}</p>
    <div v-if="isLoading" class="flex items-center gap-2 py-2 text-sm text-slate-500">
      <LoadingSpinner size="sm" class="text-cyan-500" />
      {{ t('startupRefresh.settings.loading') }}
    </div>
    <p v-else-if="loadFailed" role="alert" class="text-sm text-amber-500">{{ t('startupRefresh.settings.loadError') }}</p>
    <div v-else class="space-y-2">
      <label
        v-for="choice in POLICY_CHOICES"
        :key="choice.policy"
        class="flex cursor-pointer items-start gap-3 border px-3 py-2"
        :class="policy === choice.policy ? 'border-cyan-600 bg-cyan-900/20' : 'border-slate-700 hover:border-slate-500'"
      >
        <input
          type="radio"
          name="startup-refresh-policy"
          class="mt-1 accent-cyan-400"
          :data-testid="`startup-refresh-policy-${choice.policy}`"
          :value="choice.policy"
          :checked="policy === choice.policy"
          @change="choosePolicy(choice.policy)"
        />
        <span class="min-w-0">
          <span class="block text-sm text-slate-100">{{ t(choice.label) }}</span>
          <span class="block text-xs text-slate-400">{{ t(choice.hint) }}</span>
          <span
            v-if="choice.policy === 'daily' && lastRunLabel !== null"
            data-testid="startup-refresh-last-run"
            class="mt-0.5 block text-xs text-slate-500"
          >{{ lastRunLabel }}</span>
        </span>
      </label>
      <label
        class="flex items-start gap-3 border border-slate-700 px-3 py-2"
        :class="preloadDisabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-slate-500'"
      >
        <input
          type="checkbox"
          class="mt-1 accent-cyan-400"
          data-testid="startup-preload-projects"
          :checked="preloadProjects"
          :disabled="preloadDisabled"
          @change="changePreloadProjects(($event.target as HTMLInputElement).checked)"
        />
        <span class="min-w-0">
          <span class="block text-sm text-slate-100">{{ t('startupRefresh.settings.preloadProjects') }}</span>
          <span class="block text-xs text-slate-400">{{ t('startupRefresh.settings.preloadProjectsHint') }}</span>
          <span v-if="preloadDisabled" class="mt-0.5 block text-xs text-amber-500">{{ t('startupRefresh.settings.preloadProjectsNeedsRefresh') }}</span>
        </span>
      </label>
      <p v-if="saveFailed" role="alert" class="text-sm text-red-400">{{ t('startupRefresh.settings.saveError') }}</p>
    </div>
  </section>
</template>
