<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ScanReadFailure } from '@/types/pve'

const props = defineProps<{
  readFailures: ScanReadFailure[]
  rateLimited: boolean
}>()

const { t } = useI18n()

const concernedCharacters = computed(() => [...new Set(props.readFailures.map(failure => failure.characterName))])
</script>

<template>
  <div v-if="readFailures.length > 0 || rateLimited" class="px-6 pt-4 space-y-3">
    <div
      v-if="rateLimited"
      role="alert"
      class="bg-amber-500/10 border border-amber-500/20 rounded-xl p-4 text-sm text-amber-400"
    >
      {{ t('pve.scanRateLimited') }}
    </div>
    <div
      v-if="readFailures.length > 0"
      role="alert"
      class="bg-amber-500/10 border border-amber-500/20 rounded-xl p-4 text-sm text-amber-400"
    >
      <p>{{ t('pve.scanReadFailures', { count: readFailures.length }) }}</p>
      <p class="text-xs mt-1">{{ t('pve.scanReadFailureCharacters', { names: concernedCharacters.join(', ') }) }}</p>
    </div>
  </div>
</template>
