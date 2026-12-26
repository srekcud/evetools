<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRouter, type RouteLocationRaw } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import MainLayout from '@/layouts/MainLayout.vue'

defineProps<{
  backTo: RouteLocationRaw
  backLabel: string
  label?: string
}>()

const BACK_CLASS = 'flex items-center gap-2 text-sm text-cyan-400 hover:text-cyan-300 transition-colors'
const BACK_ICON_CLASS = 'w-4 h-4'
const BACK_ARROW_PATH = 'M10 19l-7-7m0 0l7-7m-7 7h18'

const router = useRouter()
const authStore = useAuthStore()

const signedIn = computed(() => authStore.isAuthenticated)
const cameFromAnotherPage = computed(() => {
  const previous = router.options.history.state.back
  return typeof previous === 'string' && previous !== ''
})
</script>

<template>
  <MainLayout v-if="signedIn">
    <div class="max-w-4xl mx-auto">
      <div v-if="$slots.header" class="mb-8">
        <slot name="header" />
      </div>
      <slot />
    </div>
  </MainLayout>

  <div v-else class="min-h-screen bg-slate-900 text-slate-300">
    <header data-testid="info-page-header" class="sticky top-0 z-10 bg-slate-900/95 backdrop-blur border-b border-slate-800">
      <div class="max-w-4xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
        <button
          v-if="cameFromAnotherPage"
          type="button"
          data-testid="info-page-back"
          :class="BACK_CLASS"
          @click="router.back()"
        >
          <svg :class="BACK_ICON_CLASS" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="BACK_ARROW_PATH" />
          </svg>
          {{ backLabel }}
        </button>
        <RouterLink v-else :to="backTo" data-testid="info-page-back" :class="BACK_CLASS">
          <svg :class="BACK_ICON_CLASS" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="BACK_ARROW_PATH" />
          </svg>
          {{ backLabel }}
        </RouterLink>
        <span v-if="label" class="text-sm font-mono uppercase tracking-wider text-slate-400">{{ label }}</span>
        <slot name="header" />
      </div>
    </header>

    <main class="max-w-4xl mx-auto px-6 py-12">
      <slot />
    </main>
  </div>
</template>
