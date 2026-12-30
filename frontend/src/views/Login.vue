<script setup lang="ts">
import { trackEvent } from '@/analytics/trackEvent'
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { safeJsonParse } from '@/services/api'
import { internalRedirectTarget, LOGIN_REDIRECT_STORAGE_KEY, rememberRedirectTarget, takeRedirectTarget } from '@/utils/loginRedirect'
import LegalFooter from '@/components/LegalFooter.vue'
import { APP_VERSION } from '@/version'
import SkeletonBlock from '@/components/common/SkeletonBlock.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'

const { t } = useI18n()

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const isLoading = ref(false)
const error = ref('')
const esiMaintenance = ref(false)
const esiStatus = ref<string | null>(null)
const DEFAULT_LANDING_PATH = '/dashboard'

async function checkEsiStatus() {
  try {
    const response = await fetch('https://esi.evetech.net/status.json', {
      method: 'GET',
      headers: { Accept: 'application/json' },
    })
    if (!response.ok) {
      if (response.status === 503) {
        esiMaintenance.value = true
        esiStatus.value = t('auth.esiMaintenanceMode')
      }
      return
    }
    const data = await safeJsonParse(response)
    // ESI status.json returns an array of endpoint statuses
    // If all endpoints have issues, we're in maintenance
    if (Array.isArray(data) && data.every((s: { status: string }) => s.status !== 'green')) {
      esiMaintenance.value = true
      esiStatus.value = t('auth.esiDegraded')
    }
  } catch {
    // Network error - ESI might be completely down
    esiMaintenance.value = true
    esiStatus.value = t('auth.cannotReachEsi')
  }
}

onMounted(async () => {
  // Check ESI status
  checkEsiStatus()

  // Check if we have an OAuth code from EVE callback
  const code = route.query.code as string
  const state = route.query.state as string
  if (code) {
    isLoading.value = true
    try {
      // Check if this is an add-character or reauthorize flow
      const oauthAction = sessionStorage.getItem('eve_oauth_action')
      const existingToken = authStore.token || localStorage.getItem('jwt_token')

      // Build request headers
      const headers: Record<string, string> = {}
      if (oauthAction && existingToken) {
        headers['Authorization'] = `Bearer ${existingToken}`
      }

      // Build exchange URL with code and state
      const params = new URLSearchParams({ code })
      if (state) {
        params.set('state', state)
      }

      const response = await fetch(`/auth/eve/exchange?${params.toString()}`, {
        headers,
      })
      const data = await safeJsonParse<{ error?: boolean; message?: string; token?: string }>(response)

      // Clean up sessionStorage
      sessionStorage.removeItem('eve_oauth_action')
      sessionStorage.removeItem('eve_oauth_state')
      sessionStorage.removeItem('eve_oauth_character_id')

      if (oauthAction === 'add-character' || oauthAction === 'reauthorize') {
        // Character was added/reauthorized, redirect to characters page
        if (data.error) {
          error.value = data.message || t('auth.failedAddCharacter')
        } else {
          // Refresh user data to get updated characters list
          await authStore.fetchUser()
          router.push('/characters')
        }
        return
      }

      if (data.token) {
        authStore.setToken(data.token)
        await authStore.fetchUser()
        trackEvent('sign_in_completed', {})
        router.push(takeRedirectTarget() ?? DEFAULT_LANDING_PATH)
        return
      } else {
        error.value = data.message || t('auth.authFailed')
      }
    } catch (e) {
      // Check if this might be an ESI maintenance issue
      await checkEsiStatus()
      if (esiMaintenance.value) {
        error.value = t('auth.authFailedMaintenance')
      } else {
        error.value = t('auth.authError')
      }
      console.error(e)
    } finally {
      isLoading.value = false
    }
    return
  }

  // Check if we have a JWT token from the OAuth callback (legacy)
  const token = route.query.token as string
  if (token) {
    authStore.setToken(token)
    await authStore.fetchUser()
    router.push(takeRedirectTarget() ?? DEFAULT_LANDING_PATH)
    return
  }

  // If already authenticated, redirect to dashboard
  if (authStore.isAuthenticated) {
    router.push(internalRedirectTarget(route.query.redirect) ?? DEFAULT_LANDING_PATH)
  }
})

async function loginWithEve() {
  isLoading.value = true
  error.value = ''
  sessionStorage.removeItem(LOGIN_REDIRECT_STORAGE_KEY)
  rememberRedirectTarget(route.query.redirect)

  try {
    const response = await fetch('/auth/eve/redirect')
    const data = await safeJsonParse<{ redirect_url?: string; state?: string }>(response)

    if (data.redirect_url) {
      // Store state in sessionStorage for CSRF verification
      sessionStorage.setItem('eve_oauth_state', data.state || '')
      window.location.href = data.redirect_url
    } else {
      error.value = t('auth.failedRedirect')
    }
  } catch (e) {
    await checkEsiStatus()
    if (esiMaintenance.value) {
      error.value = t('auth.cannotConnect')
    } else {
      error.value = t('auth.authError')
    }
    console.error(e)
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-eve-dark flex items-center justify-center relative overflow-hidden">
    <!-- Animated background -->
    <div class="absolute inset-0">
      <div class="absolute inset-0 bg-linear-to-br from-eve-dark via-[#0d1015] to-eve-dark"></div>
      <div class="absolute inset-0 opacity-10">
        <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-eve-accent rounded-full filter blur-[100px] animate-pulse-slow"></div>
        <div class="absolute bottom-1/4 right-1/4 w-96 h-96 bg-eve-accent-dim rounded-full filter blur-[100px] animate-pulse-slow" style="animation-delay: 1s"></div>
      </div>
      <!-- Grid overlay -->
      <div class="absolute inset-0 opacity-5" style="background-image: linear-gradient(rgba(0,212,255,0.1) 1px, transparent 1px), linear-gradient(90deg, rgba(0,212,255,0.1) 1px, transparent 1px); background-size: 50px 50px;"></div>
    </div>

    <!-- Login card -->
    <div class="relative z-10 eve-card p-12 max-w-md w-full mx-4">
      <!-- Logo -->
      <div class="text-center mb-10">
        <div class="inline-flex items-center justify-center w-20 h-20 mb-6">
          <svg viewBox="0 0 100 100" class="w-full h-full">
            <defs>
              <linearGradient id="logoGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" style="stop-color:var(--color-eve-accent)" />
                <stop offset="100%" style="stop-color:var(--color-eve-accent-dim)" />
              </linearGradient>
            </defs>
            <polygon fill="url(#logoGrad)" points="50,5 95,27.5 95,72.5 50,95 5,72.5 5,27.5" />
            <text x="50" y="62" text-anchor="middle" class="fill-eve-dark" font-family="Rajdhani, sans-serif" font-size="36" font-weight="bold">E</text>
          </svg>
        </div>
        <h1 class="text-4xl font-bold text-eve-text-bright mb-2 tracking-wide">EVE Tools</h1>
        <p class="text-eve-text">{{ t('auth.tagline') }}</p>
      </div>

      <!-- ESI Maintenance warning -->
      <div v-if="esiMaintenance" class="mb-6 p-4 bg-amber-500/20 border border-amber-500/50 rounded-lg">
        <div class="flex items-center gap-3">
          <svg class="w-5 h-5 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          <div>
            <p class="text-amber-200 text-sm font-medium">{{ t('auth.eveMaintenanceTitle') }}</p>
            <p class="text-amber-200/70 text-xs mt-1">{{ esiStatus }}</p>
          </div>
        </div>
      </div>

      <!-- Error message -->
      <ErrorBanner v-if="error" :message="error" class="mb-6" />

      <!-- Loading state -->
      <div v-if="isLoading" role="status" class="flex flex-col items-center gap-4">
        <div aria-hidden="true" class="max-w-full">
          <SkeletonBlock width="270px" :height="45" />
        </div>
        <p class="text-eve-text">{{ t('auth.connectingToEve') }}</p>
      </div>

      <!-- EVE SSO Login button (official) -->
      <button
        v-else
        @click="loginWithEve"
        class="w-full flex justify-center transition-all duration-300 hover:scale-105 hover:drop-shadow-[0_0_15px_rgba(0,212,255,0.4)] focus:outline-hidden focus:ring-2 focus:ring-eve-accent/50 rounded-sm"
      >
        <img
          loading="lazy"
          decoding="async"
          src="https://web.ccpgamescdn.com/eveonlineassets/developers/eve-sso-login-black-large.png"
          :alt="t('auth.ssoButtonAlt')"
          class="h-auto max-w-full"
        />
      </button>

      <!-- Info text -->
      <p class="text-center text-eve-text/60 text-sm mt-8">
        {{ t('auth.secureAuth') }}
      </p>
      <p class="text-center text-eve-text/40 text-xs mt-2">
        {{ t('auth.noCredentialsShared') }}
      </p>
    </div>

    <!-- Footer -->
    <div class="absolute bottom-0 left-0 right-0 flex flex-col items-center gap-1 pb-3">
      <LegalFooter />
      <span class="text-eve-text/40 font-mono text-xs">v{{ APP_VERSION }}</span>
    </div>
  </div>
</template>
