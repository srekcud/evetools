<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import MainLayout from '@/layouts/MainLayout.vue'

const PALETTE_SHORTCUT = 'Ctrl K'

const { t } = useI18n()
const route = useRoute()
const authStore = useAuthStore()
const signedIn = computed(() => authStore.isAuthenticated)
</script>

<template>
  <component
    :is="signedIn ? MainLayout : 'div'"
    :class="signedIn ? undefined : 'min-h-screen bg-eve-dark flex items-center justify-center px-4'"
  >
    <section data-testid="not-found-page" class="max-w-xl w-full mx-auto eve-card p-8 text-center" :class="{ 'mt-12': signedIn }">
      <p class="font-mono text-sm text-cyan-400 mb-2">404</p>
      <component :is="signedIn ? 'h2' : 'h1'" class="text-3xl font-bold text-eve-text-bright mb-3">{{ t('notFound.title') }}</component>
      <p class="text-slate-300 mb-4">{{ t('notFound.message') }}</p>
      <p class="text-xs text-slate-400 mb-6">
        {{ t('notFound.requestedPath') }} :
        <code class="font-mono text-slate-300 break-all">{{ route.fullPath }}</code>
      </p>
      <RouterLink v-if="signedIn" to="/dashboard" class="btn-primary inline-block">{{ t('notFound.dashboardLink') }}</RouterLink>
      <RouterLink v-else to="/login" class="btn-primary inline-block">{{ t('notFound.loginLink') }}</RouterLink>
      <i18n-t v-if="signedIn" keypath="notFound.paletteHint" tag="p" class="text-sm text-slate-400 mt-6">
        <template #shortcut>
          <kbd class="px-1.5 py-0.5 rounded border border-slate-700 font-mono text-xs text-slate-300">{{ PALETTE_SHORTCUT }}</kbd>
        </template>
      </i18n-t>
    </section>
  </component>
</template>
