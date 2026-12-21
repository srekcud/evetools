<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { SupplyCharacterOption } from '@/utils/planetarySupply'

export type SupplyCharacterSelection = 'all' | number

defineProps<{ characters: readonly SupplyCharacterOption[] }>()
const selected = defineModel<SupplyCharacterSelection>({ required: true })
const { t } = useI18n()

function chipClass(isSelected: boolean): string[] {
  return [
    'max-w-48 truncate rounded-md border px-3 py-1 text-xs transition-colors',
    isSelected ? 'border-cyan-500 bg-cyan-500/10 text-cyan-300' : 'border-slate-700 bg-slate-800 text-slate-300 hover:border-slate-500',
  ]
}
</script>

<template>
  <div class="flex flex-wrap gap-2" role="group" :aria-label="t('pi.supply.character')" data-testid="pi-supply-character-filter">
    <button
      type="button"
      data-character-id="all"
      :aria-pressed="selected === 'all'"
      :class="chipClass(selected === 'all')"
      @click="selected = 'all'"
    >{{ t('pi.supply.characterAll') }}</button>
    <button
      v-for="character in characters"
      :key="character.characterId"
      type="button"
      :data-character-id="character.characterId"
      :aria-pressed="selected === character.characterId"
      :title="character.characterName"
      :class="chipClass(selected === character.characterId)"
      @click="selected = character.characterId"
    >{{ character.characterName }}</button>
  </div>
</template>
