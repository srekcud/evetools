<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { authFetch, safeJsonParse } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { useSyncStore } from '@/stores/sync'
import { useNotificationFeed } from '@/composables/useNotificationFeed'
import { useTodoItems, type TodoItem, type TodoLevel } from '@/composables/useTodoItems'
import MainLayout from '@/layouts/MainLayout.vue'
import BridgeProgress from '@/components/dashboard/BridgeProgress.vue'
import BridgeBalance from '@/components/dashboard/BridgeBalance.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import CharacterGrid from '@/components/dashboard/CharacterGrid.vue'
import type { Character } from '@/types'
import { useUpdateFlash } from '@/composables/useUpdateFlash'

const { t } = useI18n()
const authStore = useAuthStore()
const syncStore = useSyncStore()
const { notifications, unreadCount, clearAll, removeNotification } = useNotificationFeed()
const activityUpdated = useUpdateFlash(() => notifications.value.map(notification => notification.id).join())

const { items: todoItems, isLoading: isTodoLoading, isAllCaughtUp, planetaryStats, acknowledge, acknowledgeAll } = useTodoItems()
const hasAcknowledgeableTodoItem = computed(() => todoItems.value.some(todoItem => todoItem.acknowledgeable))
const todoUpdated = useUpdateFlash(() => JSON.stringify(todoItems.value))

const user = computed(() => authStore.user)

interface WalletsAnswer {
  totalBalance?: number
  incomplete?: boolean
  wallets?: { characterId: string; balance: number | null }[]
}

const totalBalance = ref<number | null>(null)
const balances = ref<Record<string, number | null>>({})
const unknownBalanceCount = ref(0)
const isLoadingWallet = ref(false)
const isAddingCharacter = ref(false)
const reauthorizingCharacterId = ref<string | null>(null)
const walletLoadFailed = ref(false)
const addCharacterFailed = ref(false)
const reauthorizeFailed = ref(false)

async function fetchWallets() {
  isLoadingWallet.value = true
  walletLoadFailed.value = false
  try {
    const response = await authFetch('/api/me/wallets', {
      headers: { 'Authorization': `Bearer ${authStore.token}` }
    })
    if (response.ok) {
      const data = await safeJsonParse<WalletsAnswer>(response)
      const wallets = data.wallets ?? []
      const hasKnownBalance = wallets.some((wallet) => wallet.balance !== null)
      const noBalanceRead = data.incomplete === true && wallets.length > 0 && !hasKnownBalance
      balances.value = Object.fromEntries(wallets.map((wallet) => [wallet.characterId, wallet.balance]))
      totalBalance.value = noBalanceRead ? null : (data.totalBalance ?? null)
      unknownBalanceCount.value = data.incomplete
        ? wallets.filter((wallet) => wallet.balance === null).length
        : 0
    } else {
      walletLoadFailed.value = true
    }
  } catch (e) {
    walletLoadFailed.value = true
    console.error('Failed to fetch wallets:', e)
  } finally {
    isLoadingWallet.value = false
  }
}

async function addCharacter() {
  isAddingCharacter.value = true
  addCharacterFailed.value = false
  try {
    const response = await authFetch('/auth/eve/redirect', {
      headers: { 'Authorization': `Bearer ${authStore.token}` }
    })
    const data = await safeJsonParse<{ redirect_url?: string; state?: string }>(response)

    if (data.redirect_url) {
      sessionStorage.setItem('eve_oauth_state', data.state || '')
      sessionStorage.setItem('eve_oauth_action', 'add-character')
      window.location.href = data.redirect_url
    } else {
      addCharacterFailed.value = true
    }
  } catch (e) {
    addCharacterFailed.value = true
    console.error('Failed to add character:', e)
  } finally {
    isAddingCharacter.value = false
  }
}

async function reauthorize(character: Character) {
  reauthorizingCharacterId.value = character.id
  reauthorizeFailed.value = false
  try {
    const response = await authFetch('/auth/eve/redirect', {
      headers: { 'Authorization': `Bearer ${authStore.token}` }
    })
    const data = await safeJsonParse<{ redirect_url?: string; state?: string }>(response)

    if (data.redirect_url) {
      sessionStorage.setItem('eve_oauth_state', data.state || '')
      sessionStorage.setItem('eve_oauth_action', 'reauthorize')
      sessionStorage.setItem('eve_oauth_character_id', character.id)
      window.location.href = data.redirect_url
    } else {
      reauthorizeFailed.value = true
    }
  } catch (e) {
    reauthorizeFailed.value = true
    console.error('Failed to start the re-authorisation:', e)
  } finally {
    reauthorizingCharacterId.value = null
  }
}

function formatTimeAgo(date: Date): string {
  const seconds = Math.floor((Date.now() - date.getTime()) / 1000)
  if (seconds < 60) return t('common.time.justNow')
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) return t('common.time.minutesAgo', { minutes })
  const hours = Math.floor(minutes / 60)
  return t('common.time.hoursAgo', { hours })
}

function todoLineLabel(todoItem: TodoItem): string {
  return todoItem.count === null ? t(`dashboard.todo.${todoItem.labelKey}`) : t(`dashboard.todo.${todoItem.labelKey}`, todoItem.count)
}

function getTodoLevelClasses(level: TodoLevel | null): string {
  switch (level) {
    case 'critical': return 'border-red-500/30 bg-red-500/10 text-red-300 hover:border-red-500/60'
    case 'warning': return 'border-amber-500/30 bg-amber-500/10 text-amber-300 hover:border-amber-500/60'
    case 'info': return 'border-cyan-500/30 bg-cyan-500/10 text-cyan-300 hover:border-cyan-500/60'
    default: return 'border-slate-700 bg-slate-800/50 text-slate-300 hover:border-slate-500'
  }
}

function getLevelDot(level: string): string {
  switch (level) {
    case 'success': return 'bg-emerald-400'
    case 'error': return 'bg-red-400'
    case 'warning': return 'bg-amber-400'
    default: return 'bg-cyan-400'
  }
}

onMounted(() => {
  fetchWallets()
})
</script>

<template>
  <MainLayout>
    <div class="space-y-6">
    <section data-testid="dashboard-todo" class="relative bg-slate-900 rounded-2xl p-5 border border-slate-800" :class="{ 'hud-updated': todoUpdated }">
      <h3 class="text-sm font-semibold text-slate-200 uppercase tracking-wider mb-3">{{ t('dashboard.todo.title') }}</h3>
      <ul v-if="todoItems.length > 0" class="space-y-2">
        <li v-for="todoItem in todoItems" :key="todoItem.labelKey" class="flex items-stretch gap-2">
          <RouterLink
            :to="todoItem.link"
            data-testid="dashboard-todo-item"
            :class="['flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 rounded-lg border text-sm font-medium transition-colors', getTodoLevelClasses(todoItem.level)]"
          >
            <span>{{ todoLineLabel(todoItem) }}</span>
            <span v-if="todoItem.characterNames.length > 0" class="text-xs font-normal opacity-80">{{ ` ${todoItem.characterNames.join(', ')}` }}</span>
          </RouterLink>
          <span
            v-if="todoItem.level !== null"
            data-testid="dashboard-todo-level"
            :class="['flex shrink-0 items-center px-3 rounded-lg border text-xs font-semibold uppercase tracking-wider', getTodoLevelClasses(todoItem.level)]"
          >{{ t(`dashboard.todo.level.${todoItem.level}`) }}</span>
          <button
            v-if="todoItem.acknowledgeable"
            type="button"
            data-testid="dashboard-todo-acknowledge"
            :aria-label="t('dashboard.todo.acknowledgeLine', { line: todoLineLabel(todoItem) })"
            class="flex shrink-0 items-center px-3 rounded-lg border border-slate-700 bg-slate-800/50 text-xs font-semibold uppercase tracking-wider text-slate-400 transition-colors hover:border-slate-500 hover:text-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400/60"
            @click="acknowledge(todoItem)"
          >{{ t('dashboard.todo.acknowledge') }}</button>
        </li>
      </ul>
      <div v-if="hasAcknowledgeableTodoItem" class="mt-3 flex justify-end">
        <button
          type="button"
          data-testid="dashboard-todo-acknowledge-all"
          :aria-label="t('dashboard.todo.acknowledgeAllLabel')"
          class="px-3 py-1.5 rounded-lg border border-slate-700 bg-slate-800/50 text-xs font-semibold uppercase tracking-wider text-slate-400 transition-colors hover:border-slate-500 hover:text-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400/60"
          @click="acknowledgeAll()"
        >{{ t('dashboard.todo.acknowledgeAll') }}</button>
      </div>
      <div v-if="isTodoLoading" data-testid="dashboard-todo-loading" class="flex items-center py-2">
        <LoadingSpinner size="sm" />
      </div>
      <p v-else-if="isAllCaughtUp" class="text-sm text-slate-500">{{ t('dashboard.todo.allCaughtUp') }}</p>
    </section>

    <BridgeProgress :planetary-stats="planetaryStats" />

    <BridgeBalance />

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Left column: Stats + Characters (2 cols) -->
      <div class="lg:col-span-2 space-y-6">
        <ErrorBanner v-if="walletLoadFailed" data-testid="dashboard-wallet-error" :message="t('dashboard.walletLoadError')">
          <template #action>
            <button type="button" class="btn-secondary px-3 py-1 text-xs" @click="fetchWallets">{{ t('common.actions.retry') }}</button>
          </template>
        </ErrorBanner>

        <ErrorBanner v-if="syncStore.connectionError" :message="syncStore.connectionError" />

        <ErrorBanner v-if="addCharacterFailed" data-testid="dashboard-add-character-error" :message="t('dashboard.addCharacterError')" dismissible @dismiss="addCharacterFailed = false" />

        <ErrorBanner v-if="reauthorizeFailed" data-testid="dashboard-reauthorize-error" :message="t('dashboard.reauthorizeError')" dismissible @dismiss="reauthorizeFailed = false" />

        <div>
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-slate-200">{{ t('dashboard.yourCharacters') }}</h3>
            <button
              type="button"
              @click="addCharacter"
              :disabled="isAddingCharacter"
              class="btn-primary px-4 py-2 text-sm flex items-center gap-2"
            >
              <LoadingSpinner v-if="isAddingCharacter" size="sm" />
              <svg v-else aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              {{ t('dashboard.addCharacter') }}
            </button>
          </div>
          <CharacterGrid
            :characters="user?.characters ?? []"
            :balances="balances"
            :is-loading="isLoadingWallet"
            :load-failed="walletLoadFailed"
            :total="walletLoadFailed ? null : totalBalance"
            :unknown-balance-count="unknownBalanceCount"
            :reauthorizing-id="reauthorizingCharacterId"
            @reauthorize="reauthorize"
          />
        </div>
      </div>

      <!-- Right column: Activity Feed -->
      <div class="lg:col-span-1">
        <div class="bg-slate-900 rounded-2xl border border-slate-800 overflow-hidden sticky top-4" :class="{ 'hud-updated': activityUpdated }">
          <div class="flex items-center justify-between px-5 py-4 border-b border-slate-800">
            <div class="flex items-center gap-2">
              <h3 class="text-sm font-semibold text-slate-200 uppercase tracking-wider">{{ t('dashboard.activity') }}</h3>
              <span v-if="unreadCount > 0" class="text-xs px-1.5 py-0.5 bg-cyan-500/20 text-cyan-400 rounded-full font-medium">
                {{ unreadCount }}
              </span>
            </div>
            <div class="flex items-center gap-2">
              <div :class="['w-2 h-2 rounded-full', syncStore.isConnected ? 'bg-emerald-400' : 'bg-slate-600']" :title="syncStore.isConnected ? t('dashboard.mercureConnected') : t('dashboard.disconnected')"></div>
              <button v-if="notifications.length > 0" @click="clearAll" class="text-xs text-slate-500 hover:text-slate-300 transition-colors">
                {{ t('common.actions.clear') }}
              </button>
            </div>
          </div>
          <div class="max-h-[600px] overflow-y-auto">
            <div v-if="notifications.length === 0" class="px-5 py-12 text-center">
              <svg class="w-8 h-8 text-slate-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
              </svg>
              <p class="text-sm text-slate-500">{{ t('dashboard.noRecentActivity') }}</p>
              <p class="text-xs text-slate-500 mt-1">{{ t('dashboard.realtimeEventsWillAppear') }}</p>
            </div>
            <div v-else class="divide-y divide-slate-800/50">
              <div
                v-for="notif in notifications"
                :key="notif.id"
                class="px-4 py-3 hover:bg-slate-800/30 transition-colors group/notif"
              >
                <div class="flex items-start gap-3">
                  <div :class="['w-2 h-2 rounded-full mt-1.5 shrink-0', getLevelDot(notif.level)]"></div>
                  <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-xs font-medium text-slate-300">{{ notif.title }}</span>
                      <span class="text-xs text-slate-500 shrink-0">{{ formatTimeAgo(notif.timestamp) }}</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5 truncate">{{ notif.message }}</p>
                  </div>
                  <button
                    @click="removeNotification(notif.id)"
                    class="opacity-0 group-hover/notif:opacity-100 text-slate-500 hover:text-slate-400 transition-all shrink-0"
                    :aria-label="t('common.actions.delete')"
                  >
                    <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    </div>
  </MainLayout>
</template>
