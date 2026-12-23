<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelCompanionSecurity from '@/components/intel/IntelCompanionSecurity.vue'
import IntelCompanionSizes from '@/components/intel/IntelCompanionSizes.vue'
import { LABEL_CLASS } from '@/components/intel/intelStyles'
import type { IntelCompanionSizeKey } from '@/intel/intelCompanionSize'
import type { OwnCharacter } from '@/types/intel'

export type IntelCompanionReaderStatus = 'live' | 'permission' | 'stopped'

const READER_TONE_CLASS: Record<IntelCompanionReaderStatus, string> = {
  live: 'text-emerald-400',
  permission: 'text-amber-400',
  stopped: 'text-slate-400',
}

defineProps<{
  size: IntelCompanionSizeKey
  systemName: string | null
  security: number | null
  regionName: string | null
  characters: OwnCharacter[]
  activeCharacter: OwnCharacter | null
  readerStatus: IntelCompanionReaderStatus
}>()

const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey]; 'select-character': [eveCharacterId: number] }>()

const { t } = useI18n()

function onCharacterChange(event: Event): void {
  emit('select-character', Number((event.target as HTMLSelectElement).value))
}
</script>

<template>
  <header class="flex flex-shrink-0 items-center gap-2.5 border-b border-slate-800 bg-gradient-to-b from-slate-900 to-slate-950 px-3 py-2.5" data-testid="intel-companion-header">
    <div class="min-w-0 flex-1">
      <h2 class="flex items-baseline gap-2 text-base font-bold leading-tight text-slate-100">
        <span class="truncate" :title="systemName ?? undefined">{{ systemName === null ? t('intelCompanion.header.positionUnknown') : systemName }}</span>
        <IntelCompanionSecurity v-if="security !== null" :security="security" />
      </h2>
      <p class="mt-0.5 truncate text-xs text-slate-400" :title="regionName ?? undefined">
        <template v-if="regionName !== null">{{ regionName }} · </template>
        <template v-if="characters.length === 1 && activeCharacter !== null">{{ activeCharacter.name }}</template>
      </p>
      <label v-if="characters.length > 1" class="mt-1 flex items-center gap-1.5">
        <span :class="LABEL_CLASS">{{ t('intelCompanion.header.character') }}</span>
        <select
          class="h-6 min-w-0 max-w-44 flex-1 truncate rounded border border-slate-600 bg-slate-900 px-1.5 text-xs text-slate-200"
          :value="activeCharacter === null ? '' : activeCharacter.eveCharacterId"
          data-testid="intel-companion-character"
          @change="onCharacterChange"
        >
          <option v-for="character in characters" :key="character.eveCharacterId" :value="character.eveCharacterId">{{ character.name }}</option>
        </select>
      </label>
    </div>
    <span class="flex flex-shrink-0 items-center gap-1 text-[11px] font-semibold uppercase tracking-wider" :class="READER_TONE_CLASS[readerStatus]" data-testid="intel-companion-reader">
      <span v-if="readerStatus === 'live'" class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_rgb(52_211_153)]" />
      {{ t(`intelCompanion.reader.${readerStatus}`) }}
    </span>
    <IntelCompanionSizes :size="size" @set-size="emit('set-size', $event)" />
  </header>
</template>
