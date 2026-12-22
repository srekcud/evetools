<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PiCompanionCard from '@/components/planetary/PiCompanionCard.vue'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import type { LoadingCard, LoadingCharacter } from '@/utils/planetaryCompanion'

const props = defineProps<{ characters: readonly LoadingCharacter[] }>()

const { t } = useI18n()
const companion = usePiCompanionStore()
const checks = usePiCompanionChecksStore()

const selectedCharacter = computed(() => props.characters.find(character => character.characterId === companion.selectedCharacterId) ?? props.characters[0])

function cardsOf(character: LoadingCharacter): LoadingCard[] {
  return character.planets.flatMap(planet => planet.cards)
}

function loadedCount(cards: readonly LoadingCard[]): number {
  return cards.filter(card => checks.isChecked(card.checkKey)).length
}

function isComplete(cards: readonly LoadingCard[]): boolean {
  return cards.length > 0 && loadedCount(cards) === cards.length
}
</script>

<template>
  <div v-if="selectedCharacter !== undefined" class="space-y-1" data-testid="pi-companion-loading">
    <div class="flex gap-1 pb-1" role="group" :aria-label="t('pi.supply.character')">
      <button
        v-for="character in characters"
        :key="character.characterId"
        type="button"
        class="flex min-w-0 flex-1 flex-col items-center border px-1 py-0.5 transition-colors"
        :class="character.characterId === selectedCharacter.characterId
          ? 'border-cyan-400 bg-cyan-400/10 text-cyan-300'
          : 'border-slate-700 text-slate-200 hover:border-slate-500'"
        :title="character.characterName"
        data-testid="pi-companion-character"
        @click="companion.selectedCharacterId = character.characterId"
      >
        <b class="max-w-full truncate text-[11.5px] font-bold uppercase tracking-wide">{{ character.characterName }}</b>
        <span class="font-mono text-[10.5px]" :class="isComplete(cardsOf(character)) ? 'text-emerald-400' : 'text-slate-400'">
          {{ loadedCount(cardsOf(character)) }} / {{ cardsOf(character).length }}<template v-if="isComplete(cardsOf(character))"> ✓</template>
        </span>
      </button>
    </div>

    <details
      v-for="planet in selectedCharacter.planets"
      :key="planet.planetId"
      open
      class="group"
      data-testid="pi-companion-planet"
    >
      <summary class="mb-1 mt-2 flex cursor-pointer list-none items-center gap-1.5 text-[10.5px] font-bold uppercase tracking-[0.14em] text-slate-400">
        <span class="text-[9px] text-slate-500 group-open:rotate-90">▸</span>
        <span class="min-w-0 truncate" :title="planet.planetName ?? t('common.unknownName')">{{ planet.planetName ?? t('common.unknownName') }}</span>
        <span class="font-mono font-normal normal-case tracking-normal text-slate-400">{{ planet.cards.length }}</span>
        <span v-if="isComplete(planet.cards)" class="font-semibold normal-case tracking-normal text-emerald-400">{{ t('piCompanion.loadingTab.loaded') }}</span>
        <span class="h-px flex-1 bg-gradient-to-r from-slate-500/50 to-transparent" />
      </summary>
      <PiCompanionCard v-for="card in planet.cards" :key="card.pinId" :card="card" :planet-name="planet.planetName" />
    </details>
  </div>
</template>
