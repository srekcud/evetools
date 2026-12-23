<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import type { CharacterThreatDistance } from '@/intel/intelCompanion'

const PORTRAIT_SIZE = 64
const CLOSE_THREAT_JUMPS = 2

defineProps<{
  distances: CharacterThreatDistance[]
  hasThreat: boolean
  error: string | null
}>()

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
</script>

<template>
  <section class="mt-2.5" :aria-label="t('intel.characters.title')">
    <h3 class="mx-3 mb-1 flex items-center gap-1.5 font-display text-[11px] font-bold uppercase tracking-[0.14em] text-cyan-400">
      {{ t('intel.characters.title') }}
      <span class="font-mono font-normal tracking-normal text-slate-400">{{ distances.length }}</span>
    </h3>
    <p v-if="error !== null" role="alert" class="mx-3 mb-1 border-l-2 border-red-500 bg-red-500/10 px-2 py-1 text-xs text-red-300">{{ t('intelCompanion.characters.routeFailed', { cause: error }) }}</p>
    <p v-if="distances.length === 0" class="px-3 py-1 text-xs text-slate-400">{{ t('intel.characters.empty') }}</p>
    <ul v-else class="flex flex-col gap-0.5 px-3" data-testid="intel-companion-characters">
      <li v-for="{ character, jumps } in distances" :key="character.eveCharacterId" class="grid grid-cols-[28px_1fr_auto] items-center gap-2 bg-white/[0.02] py-0.5 pr-1.5">
        <img :src="getCharacterPortraitUrl(character.eveCharacterId, PORTRAIT_SIZE)" alt="" class="h-7 w-7 rounded" @error="onImageError" />
        <span class="min-w-0">
          <span class="block truncate text-[13px] font-semibold text-slate-100" :title="character.name">{{ character.name }}</span>
          <span class="block truncate font-mono text-[11.5px] text-slate-400">{{ character.solarSystemName === null ? t('intel.unknown') : character.solarSystemName }}</span>
        </span>
        <span v-if="!hasThreat" class="font-mono text-xs text-slate-400">{{ t('intel.characters.calm') }}</span>
        <span v-else-if="jumps === null" class="font-mono text-xs text-slate-400">{{ t('intel.unknown') }}</span>
        <span v-else class="font-mono text-xs" :class="jumps <= CLOSE_THREAT_JUMPS ? 'text-red-400' : 'text-amber-400'">{{ t('intelCompanion.jumps', { count: jumps }, jumps) }}</span>
      </li>
    </ul>
  </section>
</template>
