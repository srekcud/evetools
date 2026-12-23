<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useReprocessingProfile } from '@/composables/useReprocessingProfile'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import MiningValuationChoices from '@/components/ledger/MiningValuationChoices.vue'
import ReprocessingProfilePanel from '@/components/ledger/ReprocessingProfilePanel.vue'

const { t } = useI18n()
const authStore = useAuthStore()
const { profile, hasError: hasProfileError, load: loadProfile, save: saveProfile, refresh: refreshProfile } = useReprocessingProfile()

const characters = computed(() => authStore.user?.characters ?? [])

onMounted(loadProfile)
</script>

<template>
  <div class="space-y-4">
    <p class="flex flex-wrap items-center gap-x-3 text-sm text-slate-300">
      <span>{{ t('miningModule.oreValue.settingsHint') }}</span>
      <router-link :to="{ name: 'mining-ore-value' }" class="text-cyan-300 hover:text-cyan-200">{{ t('miningModule.oreValue.openSetting') }}</router-link>
    </p>
    <MiningValuationChoices />
    <ErrorBanner v-if="hasProfileError" :message="t('ledger.mining.reprocessingProfile.requestError')" />
    <ReprocessingProfilePanel :profile="profile" :characters="characters" @save="saveProfile" @refresh="refreshProfile" />
  </div>
</template>
